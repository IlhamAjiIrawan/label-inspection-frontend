<?php

namespace App\Services;

use App\Models\Reference;
use App\Models\User;
use App\Models\UserActiveReference;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ActiveReferenceService
{
    public const MAX_ACTIVE_POOL = 10;

    /**
     * Hitung kunci set kanonik untuk satu baris Reference.
     */
    public static function effectiveKeyForRow(Reference $ref): string
    {
        $key = trim((string) $ref->effectiveSetKey());
        if ($key !== '') {
            return substr($key, 0, 64);
        }
        return substr('single-' . $ref->id, 0, 64);
    }

    /**
     * Ambil seluruh baris Reference yang cocok dengan sebuah set/session key
     * (termasuk fallback pola single-{id} untuk data lama tanpa session_key).
     */
    public static function findRowsForKey(string $setKey, array $columns = ['*']): Collection
    {
        $sk = substr(trim($setKey), 0, 64);
        if ($sk === '') {
            return collect();
        }

        $rows = Reference::forSet($sk)
            ->orderBy('sheet_no')
            ->orderBy('id')
            ->get($columns);

        if ($rows->isEmpty() && preg_match('/^single-(\d+)$/', $sk, $m)) {
            $rows = Reference::where('id', (int) $m[1])->get($columns);
        }

        return $rows;
    }

    /**
     * Ambil set Reference terbaru di katalog global sebagai default awal user baru.
     *
     * @return array{set_key: string, reference_id: int}|null
     */
    public static function getLatestGlobalSet(): ?array
    {
        $latest = Reference::orderByDesc('id')->first(['id', 'session_key', 'template_set_key']);
        if (!$latest) {
            return null;
        }

        return [
            'set_key'      => self::effectiveKeyForRow($latest),
            'reference_id' => (int) $latest->id,
        ];
    }

    /**
     * Ambil seluruh entri pool aktif milik user (terurut: is_primary dulu, lalu sort_order).
     * Otomatis membersihkan entri yatim dan mengisi default global bila pool kosong & $persistAutoDefault=true.
     */
    public static function getActivePoolRows(int $uid, bool $persistAutoDefault = true): Collection
    {
        $rows = UserActiveReference::where('user_id', $uid)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $valid = collect();
        $staleIds = [];
        foreach ($rows as $row) {
            $key = substr(trim((string) $row->active_set_key), 0, 64);
            $refId = $row->reference_id ? (int) $row->reference_id : null;
            if ($key !== '' && self::setExists($key, $refId)) {
                $valid->push($row);
            } else {
                $staleIds[] = $row->id;
            }
        }

        if (!empty($staleIds)) {
            try {
                UserActiveReference::whereIn('id', $staleIds)->delete();
            } catch (\Exception $e) {
            }
        }

        if ($valid->isNotEmpty()) {
            $hasPrimary = $valid->contains(function ($r) {
                return (bool) $r->is_primary;
            });
            if (!$hasPrimary) {
                $first = $valid->first();
                $first->is_primary = true;
                try {
                    UserActiveReference::where('id', $first->id)->update(['is_primary' => true]);
                } catch (\Exception $e) {
                }
            }
            return $valid;
        }

        $fallback = self::getLatestGlobalSet();
        if (!$fallback) {
            return collect();
        }

        if (!$persistAutoDefault) {
            return collect();
        }

        try {
            $created = UserActiveReference::updateOrCreate(
                [
                    'user_id'        => $uid,
                    'active_set_key' => $fallback['set_key'],
                ],
                [
                    'reference_id' => $fallback['reference_id'],
                    'is_primary'   => true,
                    'sort_order'   => 0,
                ]
            );
            self::forgetUserCache($uid);
            return collect([$created]);
        } catch (\Exception $e) {
            Log::warning('[REF-ACTIVE] gagal simpan auto-default', [
                'user_id' => $uid,
                'error'   => $e->getMessage(),
            ]);
            return collect();
        }
    }

    /**
     * Daftar active_set_key di pool milik user.
     *
     * @return string[]
     */
    public static function getActivePoolSetKeys(int $uid, bool $persistAutoDefault = false): array
    {
        return self::getActivePoolRows($uid, $persistAutoDefault)
            ->pluck('active_set_key')
            ->map(function ($k) {
                return substr(trim((string) $k), 0, 64);
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Struktur lengkap Pool Aktif user beserta ringkasan metadata & kesiapan OCR tiap set.
     */
    public static function getActivePoolForUser(int $uid, bool $persistAutoDefault = true): array
    {
        $poolRows = self::getActivePoolRows($uid, $persistAutoDefault);
        $items = [];
        $primarySetKey = null;

        foreach ($poolRows as $entry) {
            $setKey = substr(trim((string) $entry->active_set_key), 0, 64);
            $refRows = self::findRowsForKey($setKey);
            if ($refRows->isEmpty() && $entry->reference_id) {
                $single = Reference::with(['ocrResult', 'user:id,name,nik'])->find((int) $entry->reference_id);
                if ($single) {
                    $refRows = collect([$single]);
                }
            } else {
                $refRows->loadMissing(['ocrResult', 'user:id,name,nik']);
            }

            if ($refRows->isEmpty()) {
                continue;
            }

            $repr = $refRows->sortBy(function ($r) {
                $sideRank = $r->side === 'front' ? 0 : ($r->side === 'single' ? 1 : 2);
                return sprintf('%02d-%d-%010d', (int) ($r->sheet_no ?? 1), $sideRank, (int) $r->id);
            })->first();

            $isPrimary = (bool) $entry->is_primary;
            if ($isPrimary && $primarySetKey === null) {
                $primarySetKey = $setKey;
            }

            $sheetCount = max(1, (int) $refRows->max('sheet_count'), (int) $refRows->max('sheet_no'));
            $ocrReady = $refRows->every(function ($r) {
                return $r->ocrResult && $r->ocrResult->status === 'success';
            });
            $matchKeywords = $refRows->pluck('match_keywords')
                ->map(function ($v) { return trim((string) $v); })
                ->filter()
                ->first();

            $items[] = [
                'set_key'         => $setKey,
                'reference_id'    => (int) ($entry->reference_id ?: $repr->id),
                'is_primary'      => $isPrimary,
                'sort_order'      => (int) $entry->sort_order,
                'name'            => $repr->name ?: ($repr->template_name ?: ('Reference #' . $repr->id)),
                'match_keywords'  => $matchKeywords ?: null,
                'template_id'     => $repr->template_id ?: '-',
                'template_name'   => $repr->template_name ?: '-',
                'sheet_count'     => $sheetCount,
                'row_count'       => $refRows->count(),
                'ocr_ready'       => $ocrReady,
                'created_by_name' => $repr->user ? $repr->user->name : null,
                'created_at'      => $repr->created_at ? $repr->created_at->toIso8601String() : null,
            ];
        }

        if ($primarySetKey === null && !empty($items)) {
            $primarySetKey = $items[0]['set_key'];
        }

        return [
            'primary_set_key' => $primarySetKey,
            'count'           => count($items),
            'max_pool'        => self::MAX_ACTIVE_POOL,
            'items'           => $items,
        ];
    }

    /**
     * Dapatkan active_set_key utama (primary) milik user. Bila user belum punya entri
     * atau set lamanya sudah terhapus, otomatis memakai Reference terbaru di katalog global.
     */
    public static function getActiveSetKey(int $uid, bool $persistAutoDefault = true): ?string
    {
        $rows = self::getActivePoolRows($uid, $persistAutoDefault);
        if ($rows->isEmpty()) {
            return null;
        }

        $primary = $rows->firstWhere('is_primary', true) ?? $rows->first();
        return substr(trim((string) $primary->active_set_key), 0, 64);
    }

    /**
     * Cek apakah user memiliki Reference aktif yang siap dipakai Check.
     */
    public static function hasActiveReference(int $uid): bool
    {
        return self::getActiveSetKey($uid) !== null;
    }

    /**
     * Resolusi 1 baris Reference perwakilan yang sedang aktif utama bagi user.
     */
    public static function resolveActiveRowForUser(int $uid): ?Reference
    {
        $setKey = self::getActiveSetKey($uid);
        if ($setKey === null) {
            return null;
        }

        $query = Reference::with(['ocrResult', 'user:id,name,nik'])
            ->forSet($setKey)
            ->orderBy('sheet_no')
            ->orderByRaw("CASE side WHEN 'front' THEN 0 WHEN 'single' THEN 1 ELSE 2 END")
            ->orderByDesc('id');

        $row = $query->first();
        if (!$row && preg_match('/^single-(\d+)$/', $setKey, $m)) {
            $row = Reference::with(['ocrResult', 'user:id,name,nik'])->find((int) $m[1]);
        }

        return $row;
    }

    /**
     * Aktifkan 1 set Reference penuh untuk user ini.
     * - mode 'replace' (default): ganti isi pool dengan 1 set ini saja (perilaku lama).
     * - mode 'add': tambahkan set ini ke pool aktif user dan jadikan primary.
     *
     * @return int[]
     */
    public static function activateSetForUser(int $uid, string $setKey, ?int $reprId = null, string $mode = 'replace'): array
    {
        if ($mode === 'add') {
            $res = self::addToPool($uid, $setKey, true, $reprId);
            return $res['active_ids'] ?? [];
        }

        $rows = self::findRowsForKey($setKey, ['id', 'session_key', 'template_set_key', 'sheet_no', 'side']);
        if ($rows->isEmpty() && $reprId !== null) {
            $single = Reference::find($reprId, ['id', 'session_key', 'template_set_key', 'sheet_no', 'side']);
            if ($single) {
                $rows = collect([$single]);
            }
        }

        if ($rows->isEmpty()) {
            return [];
        }

        $firstRow = $rows->first();
        $canonicalKey = self::effectiveKeyForRow($firstRow);
        $pickedReprId = $reprId ?? (int) $firstRow->id;

        DB::transaction(function () use ($uid, $canonicalKey, $pickedReprId) {
            UserActiveReference::where('user_id', $uid)->delete();
            UserActiveReference::create([
                'user_id'        => $uid,
                'active_set_key' => $canonicalKey,
                'reference_id'   => $pickedReprId,
                'is_primary'     => true,
                'sort_order'     => 0,
            ]);
        });

        self::forgetUserCache($uid);

        return array_values(array_map('intval', $rows->pluck('id')->all()));
    }

    /**
     * Tambahkan 1 set Reference ke Pool Aktif user (maks MAX_ACTIVE_POOL).
     *
     * @return array{ok: bool, error?: string, message: string, active_ids?: int[], set_key?: string, pool?: array}
     */
    public static function addToPool(int $uid, string $setKey, bool $makePrimary = false, ?int $reprId = null): array
    {
        $rows = self::findRowsForKey($setKey, ['id', 'session_key', 'template_set_key', 'sheet_no', 'side']);
        if ($rows->isEmpty() && $reprId !== null) {
            $single = Reference::find($reprId, ['id', 'session_key', 'template_set_key', 'sheet_no', 'side']);
            if ($single) {
                $rows = collect([$single]);
            }
        }

        if ($rows->isEmpty()) {
            return [
                'ok'      => false,
                'error'   => 'not_found',
                'message' => 'Reference tidak ditemukan.',
            ];
        }

        $firstRow = $rows->first();
        $canonicalKey = self::effectiveKeyForRow($firstRow);
        $pickedReprId = $reprId ?? (int) $firstRow->id;
        $activeIds = array_values(array_map('intval', $rows->pluck('id')->all()));

        $limitExceeded = false;
        DB::transaction(function () use ($uid, $canonicalKey, $pickedReprId, $makePrimary, &$limitExceeded) {
            $existingRows = UserActiveReference::where('user_id', $uid)->lockForUpdate()->get();
            $existing = $existingRows->firstWhere('active_set_key', $canonicalKey);

            if ($existing) {
                if ($makePrimary) {
                    UserActiveReference::where('user_id', $uid)->update(['is_primary' => false]);
                    $existing->update([
                        'is_primary'   => true,
                        'reference_id' => $pickedReprId,
                    ]);
                }
                return;
            }

            if ($existingRows->count() >= self::MAX_ACTIVE_POOL) {
                $limitExceeded = true;
                return;
            }

            $shouldBePrimary = $makePrimary || $existingRows->isEmpty();
            if ($shouldBePrimary && $existingRows->isNotEmpty()) {
                UserActiveReference::where('user_id', $uid)->update(['is_primary' => false]);
            }

            $maxSort = (int) ($existingRows->max('sort_order') ?? -1);
            UserActiveReference::create([
                'user_id'        => $uid,
                'active_set_key' => $canonicalKey,
                'reference_id'   => $pickedReprId,
                'is_primary'     => $shouldBePrimary,
                'sort_order'     => $maxSort + 1,
            ]);
        });

        if ($limitExceeded) {
            return [
                'ok'      => false,
                'error'   => 'pool_limit_reached',
                'message' => 'Pool maksimal ' . self::MAX_ACTIVE_POOL . ' set acuan aktif. Hapus salah satu set terlebih dahulu.',
            ];
        }

        self::forgetUserCache($uid);

        return [
            'ok'         => true,
            'message'    => 'Reference ditambahkan ke Pool Aktif.',
            'set_key'    => $canonicalKey,
            'active_ids' => $activeIds,
            'pool'       => self::getActivePoolForUser($uid, false),
        ];
    }

    /**
     * Hapus 1 set Reference dari Pool Aktif user. Jika yang dihapus adalah primary,
     * otomatis mempromosikan anggota pool berikutnya menjadi primary.
     */
    public static function removeFromPool(int $uid, string $setKey): array
    {
        $clean = substr(trim($setKey), 0, 64);
        $rows = self::findRowsForKey($clean, ['id', 'session_key', 'template_set_key']);
        $canonicalKey = $rows->isNotEmpty() ? self::effectiveKeyForRow($rows->first()) : $clean;

        $removed = false;
        DB::transaction(function () use ($uid, $canonicalKey, $clean, &$removed) {
            $entry = UserActiveReference::where('user_id', $uid)
                ->where(function ($q) use ($canonicalKey, $clean) {
                    $q->where('active_set_key', $canonicalKey)
                      ->orWhere('active_set_key', $clean);
                })
                ->lockForUpdate()
                ->first();

            if (!$entry) {
                return;
            }

            $wasPrimary = (bool) $entry->is_primary;
            $entry->delete();
            $removed = true;

            if ($wasPrimary) {
                $next = UserActiveReference::where('user_id', $uid)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->first();
                if ($next) {
                    $next->update(['is_primary' => true]);
                }
            }
        });

        if (!$removed) {
            return [
                'ok'      => false,
                'error'   => 'not_in_pool',
                'message' => 'Set reference tidak berada di Pool Aktif Anda.',
            ];
        }

        self::forgetUserCache($uid);

        return [
            'ok'              => true,
            'message'         => 'Reference dihapus dari Pool Aktif.',
            'removed_set_key' => $canonicalKey,
            'pool'            => self::getActivePoolForUser($uid, false),
        ];
    }

    /**
     * Jadikan 1 set sebagai acuan utama (primary) di Pool Aktif user.
     */
    public static function setPrimaryInPool(int $uid, string $setKey): array
    {
        $res = self::addToPool($uid, $setKey, true);
        if (!$res['ok']) {
            return $res;
        }
        $res['message'] = 'Acuan utama pada Pool Aktif diperbarui.';
        return $res;
    }

    /**
     * Sinkronisasi daftar lengkap Pool Aktif user (1..MAX_ACTIVE_POOL set sekaligus).
     */
    public static function syncPool(int $uid, array $setKeys, ?string $primarySetKey = null): array
    {
        $cleanInputs = [];
        foreach ($setKeys as $k) {
            $sk = substr(trim((string) $k), 0, 64);
            if ($sk !== '' && !in_array($sk, $cleanInputs, true)) {
                $cleanInputs[] = $sk;
            }
        }

        if (count($cleanInputs) > self::MAX_ACTIVE_POOL) {
            return [
                'ok'      => false,
                'error'   => 'pool_limit_reached',
                'message' => 'Pool maksimal ' . self::MAX_ACTIVE_POOL . ' set acuan aktif.',
            ];
        }

        $resolved = [];
        foreach ($cleanInputs as $sk) {
            $rows = self::findRowsForKey($sk, ['id', 'session_key', 'template_set_key']);
            if ($rows->isEmpty()) {
                return [
                    'ok'      => false,
                    'error'   => 'not_found',
                    'message' => "Reference '{$sk}' tidak ditemukan.",
                ];
            }
            $first = $rows->first();
            $canon = self::effectiveKeyForRow($first);
            if (!isset($resolved[$canon])) {
                $resolved[$canon] = (int) $first->id;
            }
        }

        $cleanPrimary = $primarySetKey !== null ? substr(trim($primarySetKey), 0, 64) : null;
        if ($cleanPrimary !== null && $cleanPrimary !== '' && !isset($resolved[$cleanPrimary])) {
            $pRows = self::findRowsForKey($cleanPrimary, ['id', 'session_key', 'template_set_key']);
            if ($pRows->isNotEmpty()) {
                $pCanon = self::effectiveKeyForRow($pRows->first());
                if (isset($resolved[$pCanon])) {
                    $cleanPrimary = $pCanon;
                } else {
                    $cleanPrimary = null;
                }
            } else {
                $cleanPrimary = null;
            }
        }

        $keys = array_keys($resolved);
        if (($cleanPrimary === null || $cleanPrimary === '') && !empty($keys)) {
            $cleanPrimary = $keys[0];
        }

        DB::transaction(function () use ($uid, $resolved, $cleanPrimary) {
            UserActiveReference::where('user_id', $uid)->delete();
            $idx = 0;
            foreach ($resolved as $canon => $reprId) {
                UserActiveReference::create([
                    'user_id'        => $uid,
                    'active_set_key' => $canon,
                    'reference_id'   => $reprId,
                    'is_primary'     => ($canon === $cleanPrimary),
                    'sort_order'     => $idx++,
                ]);
            }
        });

        self::forgetUserCache($uid);

        return [
            'ok'      => true,
            'message' => 'Pool Reference Aktif diperbarui.',
            'pool'    => self::getActivePoolForUser($uid, false),
        ];
    }

    /**
     * Cek apakah suatu baris / set Reference sedang menjadi acuan utama (primary) milik user.
     */
    public static function isSetActiveForUser(int $uid, string $setKey, ?string $activeKeyCache = null): bool
    {
        $activeKey = $activeKeyCache ?? self::getActiveSetKey($uid, false);
        if ($activeKey === null || $activeKey === '') {
            return false;
        }

        return substr(trim($setKey), 0, 64) === $activeKey;
    }

    /**
     * Cek apakah sebuah Reference row sedang menjadi acuan utama (primary) untuk user.
     */
    public static function isRowActiveForUser(Reference $ref, ?string $activeSetKey): bool
    {
        if ($activeSetKey === null || $activeSetKey === '') {
            return false;
        }

        if (self::effectiveKeyForRow($ref) === $activeSetKey) {
            return true;
        }

        $sk = trim((string) ($ref->session_key ?? ''));
        return $sk !== '' && substr($sk, 0, 64) === $activeSetKey;
    }

    /**
     * Cek apakah sebuah Reference row termasuk dalam daftar key Pool Aktif user.
     *
     * @param string[] $poolKeys
     */
    public static function isRowInPool(Reference $ref, array $poolKeys): bool
    {
        if (empty($poolKeys)) {
            return false;
        }

        $eff = self::effectiveKeyForRow($ref);
        if ($eff !== '' && in_array($eff, $poolKeys, true)) {
            return true;
        }

        $sk = trim((string) ($ref->session_key ?? ''));
        return $sk !== '' && in_array(substr($sk, 0, 64), $poolKeys, true);
    }

    /**
     * Cek apakah daftar kunci/ID set ini sedang ada di Pool Aktif milik user tertentu
     * (melindungi seluruh anggota pool dari penghapusan tidak sengaja).
     */
    public static function matchesUserActive(int $uid, array $candidateKeys, array $rowIds = []): bool
    {
        $cleanCandidates = [];
        foreach ($candidateKeys as $k) {
            $c = substr(trim((string) $k), 0, 64);
            if ($c !== '') {
                $cleanCandidates[] = $c;
            }
        }

        $poolRows = UserActiveReference::where('user_id', $uid)->get(['active_set_key', 'reference_id']);
        if ($poolRows->isEmpty()) {
            return false;
        }

        foreach ($poolRows as $entry) {
            $ak = substr(trim((string) $entry->active_set_key), 0, 64);
            if ($ak !== '' && in_array($ak, $cleanCandidates, true)) {
                return true;
            }
            if (!empty($rowIds) && $entry->reference_id && in_array((int) $entry->reference_id, array_map('intval', $rowIds), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bersihkan / promosikan state acuan aktif semua user yang terdampak setelah
     * sebuah Reference atau set Reference dihapus dari katalog global.
     */
    public static function cleanupDeletedSet(array $candidateKeys, array $deletedIds = []): void
    {
        $cleanKeys = array_values(array_unique(array_filter(array_map(function ($k) {
            return substr(trim((string) $k), 0, 64);
        }, $candidateKeys))));

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $deletedIds))));
        if (empty($cleanKeys) && empty($cleanIds)) {
            return;
        }

        $affectedUserIds = UserActiveReference::query()
            ->where(function ($q) use ($cleanKeys, $cleanIds) {
                if (!empty($cleanKeys)) {
                    $q->whereIn('active_set_key', $cleanKeys);
                }
                if (!empty($cleanIds)) {
                    $method = !empty($cleanKeys) ? 'orWhereIn' : 'whereIn';
                    $q->{$method}('reference_id', $cleanIds);
                }
            })
            ->pluck('user_id')
            ->unique()
            ->values();

        if ($affectedUserIds->isEmpty()) {
            return;
        }

        UserActiveReference::query()
            ->where(function ($q) use ($cleanKeys, $cleanIds) {
                if (!empty($cleanKeys)) {
                    $q->whereIn('active_set_key', $cleanKeys);
                }
                if (!empty($cleanIds)) {
                    $method = !empty($cleanKeys) ? 'orWhereIn' : 'whereIn';
                    $q->{$method}('reference_id', $cleanIds);
                }
            })
            ->delete();

        $fallback = self::getLatestGlobalSet();
        foreach ($affectedUserIds as $uid) {
            $remaining = UserActiveReference::where('user_id', (int) $uid)
                ->orderByDesc('is_primary')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            if ($remaining->isNotEmpty()) {
                $hasPrimary = $remaining->contains(function ($r) {
                    return (bool) $r->is_primary;
                });
                if (!$hasPrimary) {
                    $remaining->first()->update(['is_primary' => true]);
                }
            } elseif ($fallback) {
                UserActiveReference::create([
                    'user_id'        => (int) $uid,
                    'active_set_key' => $fallback['set_key'],
                    'reference_id'   => $fallback['reference_id'],
                    'is_primary'     => true,
                    'sort_order'     => 0,
                ]);
            }
        }

        self::forgetAllUsersCache();
    }

    /**
     * Hapus cache latest reference milik 1 user.
     */
    public static function forgetUserCache(int $uid): void
    {
        try {
            Cache::forget("ref:latest:{$uid}");
        } catch (\Exception $e) {
        }
    }

    /**
     * Hapus cache latest reference seluruh user (dipanggil setelah mutasi global
     * seperti rename/hapus agar seluruh user langsung melihat perubahan).
     */
    public static function forgetAllUsersCache(): void
    {
        try {
            $uids = User::pluck('id')->all();
            foreach ($uids as $uid) {
                Cache::forget("ref:latest:{$uid}");
            }
        } catch (\Exception $e) {
        }
    }

    private static function setExists(string $setKey, ?int $referenceId = null): bool
    {
        if (Reference::forSet($setKey)->exists()) {
            return true;
        }
        if (preg_match('/^single-(\d+)$/', $setKey, $m) && Reference::where('id', (int) $m[1])->exists()) {
            return true;
        }
        if ($referenceId !== null && Reference::where('id', $referenceId)->exists()) {
            return true;
        }
        return false;
    }

    /**
     * Bangun representasi kandidat Lembar 1 untuk FastAPI POST /api/check/match-reference.
     */
    public static function buildSheetOneMatchCandidate(string $setKey): ?array
    {
        $allRows = self::findRowsForKey($setKey);
        if ($allRows->isEmpty()) {
            return null;
        }
        $allRows->loadMissing(['ocrResult']);

        $minSheet = (int) ($allRows->min('sheet_no') ?? 1);
        $sheetRows = $allRows->filter(function ($r) use ($minSheet) {
            return (int) ($r->sheet_no ?? 1) === $minSheet;
        })->values();

        $slots = ['front1' => '', 'front2' => '', 'back1' => '', 'back2' => ''];
        $icons = ['front1' => null, 'front2' => null, 'back1' => null, 'back2' => null];
        $repr = null;

        foreach ($sheetRows as $row) {
            if ($repr === null) {
                $repr = $row;
            }
            $cls = CheckOcrClient::classifyReferencePiece((string) ($row->filename ?? ''), $row->side ?? null);
            $side = $cls ? $cls['side'] : 'front';
            $idx = $cls ? (int) $cls['idx'] : 1;
            $slotKey = $side . $idx;
            if (!array_key_exists($slotKey, $slots)) {
                $slotKey = 'front1';
            } elseif ($slots[$slotKey] !== '') {
                $altKey = $side . ($idx === 1 ? 2 : 1);
                if (array_key_exists($altKey, $slots) && $slots[$altKey] === '') {
                    $slotKey = $altKey;
                }
            }

            if ($slotKey === 'front1') {
                $repr = $row;
            }

            $ocr = $row->ocrResult;
            $slots[$slotKey] = $ocr ? trim((string) ($ocr->cleaned_text ?? '')) : '';
            if ($ocr && is_array($ocr->external_response) && isset($ocr->external_response['icon_summary'])) {
                $icons[$slotKey] = $ocr->external_response['icon_summary'];
            }
        }

        if (!$repr) {
            $repr = $allRows->first();
        }

        $sheetCount = max(1, (int) $allRows->max('sheet_count'), (int) $allRows->max('sheet_no'));
        $matchKeywords = $allRows->pluck('match_keywords')
            ->map(function ($v) { return trim((string) $v); })
            ->filter()
            ->first();

        return [
            'set_key'        => self::effectiveKeyForRow($repr),
            'reference_id'   => (int) $repr->id,
            'name'           => $repr->name ?: ($repr->template_name ?: ('Reference #' . $repr->id)),
            'template_id'    => $repr->template_id ?: '-',
            'template_name'  => $repr->template_name ?: '-',
            'sheet_count'    => $sheetCount,
            'match_keywords' => $matchKeywords ?: null,
            'slots'          => $slots,
            'icons'          => $icons,
        ];
    }

    /**
     * Bangun payload penuh set Reference (setara GET /api/references/latest) untuk check.js.
     */
    public static function buildFullSetPayloadForSetKey(string $setKey, ?int $viewerUid = null): ?array
    {
        $rows = self::findRowsForKey($setKey);
        if ($rows->isEmpty()) {
            return null;
        }
        $rows->loadMissing(['ocrResult', 'user:id,name,nik']);

        $activeSetKey = $viewerUid ? self::getActiveSetKey($viewerUid, false) : null;
        $poolKeys = $viewerUid ? self::getActivePoolSetKeys($viewerUid, false) : [];

        $repr = $rows->sortBy(function ($r) {
            $sideRank = $r->side === 'front' ? 0 : ($r->side === 'single' ? 1 : 2);
            return sprintf('%02d-%d-%010d', (int) ($r->sheet_no ?? 1), $sideRank, (int) $r->id);
        })->first();

        $formatItem = function (Reference $r) use ($activeSetKey, $poolKeys): array {
            $arr = $r->toArray();
            $isPrimary = self::isRowActiveForUser($r, $activeSetKey);
            $arr['active'] = $isPrimary;
            $arr['is_primary'] = $isPrimary;
            $arr['in_pool'] = !empty($poolKeys) ? self::isRowInPool($r, $poolKeys) : $isPrimary;
            $arr['ocr_result'] = $r->ocrResult ? $r->ocrResult->toArray() : null;
            $arr['image_url'] = '/api/references/' . $r->id . '/image';
            $arr['created_by_name'] = $r->user ? $r->user->name : null;
            $arr['created_by_nik'] = $r->user ? $r->user->nik : null;
            return $arr;
        };

        $data = $formatItem($repr);
        $sk = trim((string) ($repr->session_key ?? ''));
        $reprSheetNo = (int) ($repr->sheet_no ?? 1);

        $pairRows = $rows->filter(function ($r) use ($repr, $sk, $reprSheetNo) {
            return $r->id !== $repr->id
                && (int) ($r->sheet_no ?? 1) === $reprSheetNo
                && ($sk === '' || trim((string) ($r->session_key ?? '')) === $sk);
        });
        $data['pair'] = $pairRows->map($formatItem)->values()->all();
        $data['session_key'] = $sk;

        $grouped = [];
        foreach ($rows as $r) {
            $sNo = max(1, (int) ($r->sheet_no ?? 1));
            $grouped[$sNo][] = $formatItem($r);
        }
        ksort($grouped);

        $sheets = [];
        foreach ($grouped as $sNo => $items) {
            usort($items, function ($a, $b) {
                $order = ['front' => 0, 'single' => 1, 'back' => 2];
                return ($order[$a['side'] ?? 'single'] ?? 1) <=> ($order[$b['side'] ?? 'single'] ?? 1);
            });
            $frontItem = collect($items)->firstWhere('side', 'front') ?? $items[0];
            $backItem = collect($items)->firstWhere('side', 'back');
            $sheets[] = [
                'sheet_no'     => $sNo,
                'session_key'  => $frontItem['session_key'] ?? ($items[0]['session_key'] ?? ''),
                'reference_id' => $frontItem['id'],
                'front'        => $frontItem,
                'back'         => $backItem,
                'items'        => $items,
            ];
        }

        $data['sheets'] = $sheets;
        $data['sheet_count'] = max((int) ($repr->sheet_count ?? 1), count($sheets));
        $data['template_set_key'] = $repr->template_set_key;

        return $data;
    }

    /**
     * Kumpulkan gabungan (union) aksara dari seluruh Reference di Pool Aktif user
     * untuk dikirim sebagai soft-hint ke FastAPI saat split-preview.
     */
    public static function resolveUnionScriptHints(int $uid): ?string
    {
        $poolKeys = self::getActivePoolSetKeys($uid, false);
        if (empty($poolKeys)) {
            return null;
        }

        $scripts = ['latin' => true];
        $allTexts = [];

        foreach ($poolKeys as $sk) {
            $rows = self::findRowsForKey($sk, ['id']);
            if ($rows->isEmpty()) {
                continue;
            }
            $rows->loadMissing('ocrResult:id,reference_id,cleaned_text');
            foreach ($rows as $r) {
                if ($r->ocrResult && !empty($r->ocrResult->cleaned_text)) {
                    $txt = trim((string) $r->ocrResult->cleaned_text);
                    if ($txt !== '' && strtolower($txt) !== 'none') {
                        $allTexts[] = $txt;
                    }
                }
            }
        }

        $combined = implode("\n", $allTexts);
        if ($combined !== '') {
            if (@preg_match('/\p{Cyrillic}/u', $combined)) {
                $scripts['cyrillic'] = true;
            }
            if (@preg_match('/\p{Greek}/u', $combined)) {
                $scripts['el'] = true;
            }
            if (@preg_match('/\p{Arabic}/u', $combined)) {
                $scripts['arabic'] = true;
            }
        }

        return implode(',', array_keys($scripts));
    }
}
