<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ManualReferenceSheet extends Model
{
    use HasFactory;

    public const SLOT_PREFIXES = [
        '1' => 'front1',
        '2' => 'front2',
        '3' => 'back1',
        '4' => 'back2',
    ];

    protected $table = 'manual_reference_sheets';

    protected $fillable = [
        'manual_reference_id',
        'sheet_no',
        'front1_text',
        'front2_text',
        'back1_text',
        'back2_text',
        'front1_bold',
        'front2_bold',
        'back1_bold',
        'back2_bold',
        'front1_icons',
        'front2_icons',
        'back1_icons',
        'back2_icons',
    ];

    protected $casts = [
        'manual_reference_id' => 'integer',
        'sheet_no'            => 'integer',
        'front1_bold'         => 'array',
        'front2_bold'         => 'array',
        'back1_bold'          => 'array',
        'back2_bold'          => 'array',
        'front1_icons'        => 'array',
        'front2_icons'        => 'array',
        'back1_icons'         => 'array',
        'back2_icons'         => 'array',
    ];

    public function manualReference()
    {
        return $this->belongsTo(ManualReference::class, 'manual_reference_id');
    }

    /**
     * Kembalikan peta teks acuan per slot (1..4) sesuai konvensi check_captures.
     *
     * @return array<string, string|null>
     */
    public function toSlotMap(): array
    {
        $map = [];
        foreach (self::SLOT_PREFIXES as $slotKey => $prefix) {
            $map[$slotKey] = $this->{$prefix . '_text'};
        }
        return $map;
    }

    /**
     * Kembalikan peta daftar teks/awalan bold per slot (1..4).
     *
     * @return array<string, array<int, string>|null>
     */
    public function toBoldSlotMap(): array
    {
        $map = [];
        foreach (self::SLOT_PREFIXES as $slotKey => $prefix) {
            $val = $this->{$prefix . '_bold'};
            $map[$slotKey] = is_array($val) ? array_values($val) : null;
        }
        return $map;
    }

    /**
     * Kembalikan peta daftar label simbol ISO 3758 per slot (1..4).
     * null = belum diatur (lewati compare ikon), [] = eksplisit 0 simbol.
     *
     * @return array<string, array<int, string>|null>
     */
    public function toIconSlotMap(): array
    {
        $map = [];
        foreach (self::SLOT_PREFIXES as $slotKey => $prefix) {
            $val = $this->{$prefix . '_icons'};
            $map[$slotKey] = is_array($val) ? array_values($val) : null;
        }
        return $map;
    }

    /**
     * Konversi daftar token/baris bold menjadi format bold_lines FastAPI.
     *
     * @param  array<int, string>  $tokens
     * @return array<int, array<string, mixed>>
     */
    public static function buildBoldLinesPayload(array $tokens): array
    {
        $rows = [];
        foreach ($tokens as $token) {
            $clean = trim((string) $token);
            if ($clean !== '') {
                $rows[] = [
                    'text'        => $clean,
                    'is_bold'     => true,
                    'bold_prefix' => null,
                ];
            }
        }
        return $rows;
    }

    /**
     * Konversi daftar label ikon ISO 3758 menjadi format icon_summary FastAPI.
     *
     * @param  array<int, string>  $labels
     * @return array<string, mixed>
     */
    public static function buildIconSummaryPayload(array $labels): array
    {
        $cleanLabels = [];
        $icons = [];
        foreach ($labels as $lbl) {
            $clean = trim((string) $lbl);
            if ($clean !== '') {
                $cleanLabels[] = $clean;
                $icons[] = [
                    'label'         => $clean,
                    'manual_symbol' => true,
                ];
            }
        }

        return [
            'icon_count'     => count($cleanLabels),
            'labels'         => $cleanLabels,
            'formatted_text' => empty($cleanLabels) ? '[]' : ('[' . implode(', ', $cleanLabels) . ']'),
            'is_manual'      => true,
            'icons'          => $icons,
        ];
    }
}
