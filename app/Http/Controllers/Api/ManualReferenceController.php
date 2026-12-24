<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ManualReference;
use App\Models\ManualReferenceSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ManualReferenceController extends Controller
{
    /**
     * Normalisasi teks ground truth per slot: hapus karakter kontrol Bidi/zero-width,
     * samakan line ending, rapikan spasi horizontal, dan buang baris kosong.
     */
    private function normalizeSlotText(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $clean = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $raw) ?? $raw;
        $clean = str_replace(["\r\n", "\r"], "\n", $clean);

        $lines = [];
        foreach (explode("\n", $clean) as $line) {
            $trimmed = trim((string) preg_replace('/[ \t]+/u', ' ', $line));
            if ($trimmed !== '') {
                $lines[] = $trimmed;
            }
        }

        if (empty($lines)) {
            return null;
        }

        $joined = implode("\n", $lines);
        if (strtolower($joined) === 'none') {
            return 'none';
        }

        return $joined;
    }

    /**
     * Normalisasi array token (bold / simbol): null tetap null (dilewati),
     * array kosong [] dipertahankan (eksplisit 0 item), tiap item di-trim
     * dan baris kosong dibuang.
     *
     * @return array<int, string>|null
     */
    private function normalizeTokenArray($raw): ?array
    {
        if ($raw === null || !is_array($raw)) {
            return null;
        }

        $out = [];
        foreach ($raw as $item) {
            $clean = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', (string) $item) ?? (string) $item;
            $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));
            if ($clean !== '' && strtolower($clean) !== 'none') {
                $out[] = $clean;
            }
        }

        return array_values($out);
    }

    /**
     * Validasi aturan request store & update Reference Manual.
     *
     * @return array<string, string>
     */
    private function sheetValidationRules(): array
    {
        $rules = [
            'name'              => 'required|string|min:3|max:100',
            'description'       => 'nullable|string|max:255',
            'sheet_count'       => 'nullable|integer|min:1|max:' . ManualReference::MAX_SHEETS,
            'sheets'            => 'required|array|min:1|max:' . ManualReference::MAX_SHEETS,
            'sheets.*.sheet_no' => 'nullable|integer|min:1|max:' . ManualReference::MAX_SHEETS,
        ];

        foreach (ManualReferenceSheet::SLOT_PREFIXES as $prefix) {
            $rules["sheets.*.{$prefix}_text"] = 'nullable|string|max:20000';
            $rules["sheets.*.{$prefix}_bold"] = 'nullable|array|max:100';
            $rules["sheets.*.{$prefix}_bold.*"] = 'nullable|string|max:500';
            $rules["sheets.*.{$prefix}_icons"] = 'nullable|array|max:30';
            $rules["sheets.*.{$prefix}_icons.*"] = 'nullable|string|max:100';
        }

        return $rules;
    }

    /**
     * Validasi dan normalisasi payload sheets dari request.
     *
     * @return array{ok: bool, error?: string, sheet_count?: int, sheets?: array<int, array>}
     */
    private function prepareSheetsPayload(array $validated): array
    {
        $rawSheets = $validated['sheets'] ?? [];
        $sheetCount = (int) ($validated['sheet_count'] ?? count($rawSheets));
        $sheetCount = max(1, min(ManualReference::MAX_SHEETS, $sheetCount));

        if (count($rawSheets) !== $sheetCount) {
            return [
                'ok'    => false,
                'error' => "Jumlah data lembar (" . count($rawSheets) . ") harus sesuai dengan sheet_count ({$sheetCount}).",
            ];
        }

        $bySheetNo = [];
        foreach ($rawSheets as $idx => $s) {
            $sNo = isset($s['sheet_no']) ? (int) $s['sheet_no'] : ($idx + 1);
            if ($sNo < 1 || $sNo > $sheetCount) {
                return [
                    'ok'    => false,
                    'error' => "Nomor lembar ({$sNo}) harus berada di antara 1 sampai {$sheetCount}.",
                ];
            }
            if (isset($bySheetNo[$sNo])) {
                return [
                    'ok'    => false,
                    'error' => "Nomor lembar {$sNo} duplikat.",
                ];
            }

            $row = ['sheet_no' => $sNo];
            $hasAnyText = false;

            foreach (ManualReferenceSheet::SLOT_PREFIXES as $prefix) {
                $txt = $this->normalizeSlotText($s["{$prefix}_text"] ?? null);
                $row["{$prefix}_text"] = $txt;
                $row["{$prefix}_bold"] = $this->normalizeTokenArray($s["{$prefix}_bold"] ?? null);
                $row["{$prefix}_icons"] = $this->normalizeTokenArray($s["{$prefix}_icons"] ?? null);
                if ($txt !== null) {
                    $hasAnyText = true;
                }
            }

            if (!$hasAnyText) {
                return [
                    'ok'    => false,
                    'error' => "Lembar {$sNo} wajib memiliki minimal 1 slot teks yang terisi (atau isi 'none' bila label kosong).",
                ];
            }

            $bySheetNo[$sNo] = $row;
        }

        for ($i = 1; $i <= $sheetCount; $i++) {
            if (!isset($bySheetNo[$i])) {
                return [
                    'ok'    => false,
                    'error' => "Lembar {$i} belum lengkap.",
                ];
            }
        }

        ksort($bySheetNo);

        return [
            'ok'          => true,
            'sheet_count' => $sheetCount,
            'sheets'      => $bySheetNo,
        ];
    }

    private function formatManualReference(ManualReference $ref, bool $includeSheets = true): array
    {
        $arr = [
            'id'              => (int) $ref->id,
            'user_id'         => $ref->user_id ? (int) $ref->user_id : null,
            'name'            => $ref->name,
            'description'     => $ref->description,
            'sheet_count'     => (int) ($ref->sheet_count ?: 1),
            'is_preset'       => (bool) $ref->is_preset,
            'created_by_name' => $ref->user ? $ref->user->name : null,
            'created_by_nik'  => $ref->user ? $ref->user->nik : null,
            'created_at'      => $ref->created_at ? $ref->created_at->toIso8601String() : null,
            'updated_at'      => $ref->updated_at ? $ref->updated_at->toIso8601String() : null,
        ];

        if ($includeSheets) {
            $arr['sheets'] = $ref->sheets->sortBy('sheet_no')->values()->map(function (ManualReferenceSheet $s) {
                $item = [
                    'id'       => (int) $s->id,
                    'sheet_no' => (int) $s->sheet_no,
                ];
                foreach (ManualReferenceSheet::SLOT_PREFIXES as $prefix) {
                    $item["{$prefix}_text"] = $s->{"{$prefix}_text"};
                    $bold = $s->{"{$prefix}_bold"};
                    $icons = $s->{"{$prefix}_icons"};
                    $item["{$prefix}_bold"] = is_array($bold) ? array_values($bold) : null;
                    $item["{$prefix}_icons"] = is_array($icons) ? array_values($icons) : null;
                }
                return $item;
            })->all();
        }

        return $arr;
    }

    /**
     * Daftar Reference Manual (terbuka untuk Admin & Operator).
     * GET /api/manual-references
     */
    public function index(Request $request)
    {
        $perPage = (int) $request->query('per_page', 30);
        $perPage = max(1, min(100, $perPage));
        $q = trim((string) $request->query('q', ''));

        $query = ManualReference::with(['user:id,name,nik', 'sheets']);

        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $query->where(function ($w) use ($like) {
                $w->where('name', 'like', $like)
                  ->orWhere('description', 'like', $like)
                  ->orWhereHas('user', function ($uq) use ($like) {
                      $uq->where('name', 'like', $like);
                  });
            });
        }

        $rows = $query->orderByDesc('is_preset')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $items = collect($rows->items())->map(function (ManualReference $ref) {
            return $this->formatManualReference($ref, true);
        })->all();

        return response()->json([
            'success' => true,
            'data'    => $items,
            'meta'    => [
                'current_page' => $rows->currentPage(),
                'per_page'     => $rows->perPage(),
                'total'        => $rows->total(),
                'last_page'    => $rows->lastPage(),
            ],
        ], 200);
    }

    /**
     * Detail 1 Reference Manual beserta semua lembarnya.
     * GET /api/manual-references/{manualReference}
     */
    public function show($id)
    {
        $ref = ManualReference::with(['user:id,name,nik', 'sheets'])->find($id);
        if (!$ref) {
            return response()->json([
                'success' => false,
                'message' => 'Reference Manual tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $this->formatManualReference($ref, true),
        ], 200);
    }

    /**
     * Buat Reference Manual baru (Admin & Operator).
     * POST /api/manual-references
     */
    public function store(Request $request)
    {
        $validated = $request->validate($this->sheetValidationRules());

        $prep = $this->prepareSheetsPayload($validated);
        if (!$prep['ok']) {
            return response()->json([
                'success' => false,
                'message' => $prep['error'],
                'errors'  => ['sheets' => [$prep['error']]],
            ], 422);
        }

        $name = trim((string) $validated['name']);
        $desc = isset($validated['description']) ? (trim((string) $validated['description']) ?: null) : null;

        $ref = DB::transaction(function () use ($request, $name, $desc, $prep) {
            $created = ManualReference::create([
                'user_id'     => $request->user()->id,
                'name'        => $name,
                'description' => $desc,
                'sheet_count' => $prep['sheet_count'],
                'is_preset'   => false,
            ]);

            foreach ($prep['sheets'] as $sheetData) {
                ManualReferenceSheet::create(array_merge($sheetData, [
                    'manual_reference_id' => $created->id,
                ]));
            }

            return $created->fresh(['user:id,name,nik', 'sheets']);
        });

        Log::info('[MANUAL-REF] created', [
            'id'          => $ref->id,
            'user_id'     => $request->user()->id,
            'name'        => $ref->name,
            'sheet_count' => $ref->sheet_count,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Reference Manual berhasil disimpan.',
            'data'    => $this->formatManualReference($ref, true),
        ], 201);
    }

    /**
     * Perbarui Reference Manual (Admin & Operator).
     * PUT/PATCH /api/manual-references/{manualReference}
     */
    public function update(Request $request, $id)
    {
        $ref = ManualReference::find($id);
        if (!$ref) {
            return response()->json([
                'success' => false,
                'message' => 'Reference Manual tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate($this->sheetValidationRules());

        $prep = $this->prepareSheetsPayload($validated);
        if (!$prep['ok']) {
            return response()->json([
                'success' => false,
                'message' => $prep['error'],
                'errors'  => ['sheets' => [$prep['error']]],
            ], 422);
        }

        $name = trim((string) $validated['name']);
        $desc = isset($validated['description']) ? (trim((string) $validated['description']) ?: null) : null;

        $updated = DB::transaction(function () use ($ref, $name, $desc, $prep) {
            $ref->update([
                'name'        => $name,
                'description' => $desc,
                'sheet_count' => $prep['sheet_count'],
            ]);

            foreach ($prep['sheets'] as $sheetData) {
                $sheetFields = [];
                foreach (ManualReferenceSheet::SLOT_PREFIXES as $prefix) {
                    $sheetFields["{$prefix}_text"] = $sheetData["{$prefix}_text"];
                    $sheetFields["{$prefix}_bold"] = $sheetData["{$prefix}_bold"];
                    $sheetFields["{$prefix}_icons"] = $sheetData["{$prefix}_icons"];
                }

                ManualReferenceSheet::updateOrCreate(
                    [
                        'manual_reference_id' => $ref->id,
                        'sheet_no'            => $sheetData['sheet_no'],
                    ],
                    $sheetFields
                );
            }

            ManualReferenceSheet::where('manual_reference_id', $ref->id)
                ->where('sheet_no', '>', $prep['sheet_count'])
                ->delete();

            return $ref->fresh(['user:id,name,nik', 'sheets']);
        });

        Log::info('[MANUAL-REF] updated', [
            'id'          => $updated->id,
            'user_id'     => $request->user()->id,
            'name'        => $updated->name,
            'sheet_count' => $updated->sheet_count,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Reference Manual berhasil diperbarui.',
            'data'    => $this->formatManualReference($updated, true),
        ], 200);
    }

    /**
     * Hapus Reference Manual (riwayat sesi uji tetap tersimpan dengan manual_reference_id = NULL).
     * DELETE /api/manual-references/{manualReference}
     */
    public function destroy(Request $request, $id)
    {
        $ref = ManualReference::find($id);
        if (!$ref) {
            return response()->json([
                'success' => false,
                'message' => 'Reference Manual tidak ditemukan.',
            ], 404);
        }

        $name = $ref->name;
        $ref->delete();

        Log::info('[MANUAL-REF] deleted', [
            'id'      => $id,
            'user_id' => $request->user()->id,
            'name'    => $name,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Reference Manual berhasil dihapus.',
        ], 200);
    }
}
