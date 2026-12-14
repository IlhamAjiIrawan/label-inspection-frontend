<?php

namespace App\Services;

use App\Models\Reference;
use App\Models\User;
use App\Models\UserActiveReference;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ActiveReferenceService
{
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
     * Dapatkan active_set_key milik user. Bila user belum punya entri (login
     * pertama kali) atau set lamanya sudah terhapus, otomatis memakai Reference
     * terbaru di katalog global sesuai aturan default awal.
     */
    public static function getActiveSetKey(int $uid, bool $persistAutoDefault = true): ?string
    {
        $state = UserActiveReference::where('user_id', $uid)->first();
        if ($state && trim((string) $state->active_set_key) !== '') {
            $currentKey = substr(trim((string) $state->active_set_key), 0, 64);
            if (self::setExists($currentKey, $state->reference_id ? (int) $state->reference_id : null)) {
                return $currentKey;
            }
        }

        $fallback = self::getLatestGlobalSet();
        if (!$fallback) {
            if ($state) {
                try {
                    $state->delete();
                } catch (\Exception $e) {
                }
            }
            return null;
        }

        if ($persistAutoDefault) {
            try {
                UserActiveReference::updateOrCreate(
                    ['user_id' => $uid],
                    [
                        'active_set_key' => $fallback['set_key'],
                        'reference_id'   => $fallback['reference_id'],
                    ]
                );
                self::forgetUserCache($uid);
            } catch (\Exception $e) {
                Log::warning('[REF-ACTIVE] gagal simpan auto-default', [
                    'user_id' => $uid,
                    'error'   => $e->getMessage(),
                ]);
            }
        }

        return $fallback['set_key'];
    }

    /**
     * Cek apakah user memiliki Reference aktif yang siap dipakai Check.
     */
    public static function hasActiveReference(int $uid): bool
    {
        return self::getActiveSetKey($uid) !== null;
    }

    /**
     * Resolusi 1 baris Reference perwakilan yang sedang aktif bagi user.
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
     * Aktifkan 1 set Reference penuh khusus untuk user ini saja (tidak mengganggu
     * pilihan aktif user lain). Mengembalikan daftar id baris dalam set tersebut.
     *
     * @return int[]
     */
    public static function activateSetForUser(int $uid, string $setKey, ?int $reprId = null): array
    {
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

        UserActiveReference::updateOrCreate(
            ['user_id' => $uid],
            [
                'active_set_key' => $canonicalKey,
                'reference_id'   => $pickedReprId,
            ]
        );

        self::forgetUserCache($uid);

        return array_values(array_map('intval', $rows->pluck('id')->all()));
    }

    /**
     * Cek apakah suatu baris / set Reference sedang menjadi acuan aktif milik user.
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
     * Cek apakah sebuah Reference row sedang aktif untuk user (berdasarkan template_set_key / session_key).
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
     * Cek apakah daftar kunci/ID set ini sedang menjadi acuan aktif milik user tertentu.
     */
    public static function matchesUserActive(int $uid, array $candidateKeys, array $rowIds = []): bool
    {
        $activeKey = self::getActiveSetKey($uid, false);
        if ($activeKey === null) {
            return false;
        }

        foreach ($candidateKeys as $k) {
            $clean = substr(trim((string) $k), 0, 64);
            if ($clean !== '' && $clean === $activeKey) {
                return true;
            }
        }

        if (!empty($rowIds)) {
            $state = UserActiveReference::where('user_id', $uid)->first(['reference_id']);
            if ($state && $state->reference_id && in_array((int) $state->reference_id, array_map('intval', $rowIds), true)) {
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

        $affectedUserIds = collect();
        if (!empty($cleanKeys) || !empty($cleanIds)) {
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
                ->pluck('user_id');
        }

        $fallback = self::getLatestGlobalSet();
        foreach ($affectedUserIds as $uid) {
            if ($fallback) {
                UserActiveReference::updateOrCreate(
                    ['user_id' => (int) $uid],
                    [
                        'active_set_key' => $fallback['set_key'],
                        'reference_id'   => $fallback['reference_id'],
                    ]
                );
            } else {
                UserActiveReference::where('user_id', (int) $uid)->delete();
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
}
