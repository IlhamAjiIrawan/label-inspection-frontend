<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CheckCapture extends Model
{
    use HasFactory;

    protected $table = 'check_captures';

    protected $fillable = [
        'checking_session_id',
        'user_id',
        'reference_id',
        'manual_reference_id',
        'is_manual_test',
        'input_source',
        'slot_number',
        'image_path',
        'image_purged_at',
        'filename_original',
        'filename_stored',
        'resolution_w',
        'resolution_h',
        'filesize',
        'mime_type',
        'status',
        'ocr_status',
        'cleaned_text',
        'raw_text',
        'ocr_engine',
        // Tuning RapidOCR (2026-09-12): nama model det/rec dari callback FastAPI.
        'ocr_det_model',
        'ocr_rec_model',
        'processing_time_seconds',
        'ocr_confidence',
        'ocr_timings_json',
        'icon_labels_text',
        'icon_count',
        'icon_match',
        'icon_score',
        'icon_summary_json',
        'visual_checks_json',
        'cleaned_text_original',
        'compare_score_original',
        'text_edited_by',
        'text_edited_by_name',
        'text_edited_at',
        'text_edit_note',
        'manual_corrected',
        'error_message',
        // Visual Compare Mode (PLAN_VISUAL_COMPARE_MODE §7)
        'compare_match',
        'compare_confidence',
        'compare_notes',
        'compare_model',
        'compared_at',
        // Gemini Text Compare (PLAN_GEMINI_API_TEXT_COMPARE 2026-10-07):
        // audit aditif hasil similarity FastAPI (v1 difflib / v2-gemini).
        // Semua nullable — baris lama + payload lama aman.
        'compare_engine',
        'compare_version',
        'compare_verdict',
        'compare_score',
        'critical_diff_count',
        'minor_diff_count',
        'total_diffs',
        'gemini_diffs_json',
        'external_status',
        'external_path',
        'external_response',
        'external_dispatched_at',
        'external_error',
    ];

    protected $casts = [
        'manual_reference_id'    => 'integer',
        'is_manual_test'         => 'boolean',
        'slot_number'            => 'integer',
        'resolution_w'           => 'integer',
        'resolution_h'           => 'integer',
        'filesize'               => 'integer',
        'compare_match'          => 'boolean',
        'compare_confidence'     => 'float',
        'compared_at'            => 'datetime',
        'image_purged_at'        => 'datetime',
        'processing_time_seconds' => 'float',
        'ocr_confidence'         => 'float',
        'ocr_timings_json'       => 'array',
        'icon_count'             => 'integer',
        'icon_match'             => 'boolean',
        'icon_score'             => 'float',
        'icon_summary_json'      => 'array',
        'visual_checks_json'     => 'array',
        'compare_score_original' => 'float',
        'text_edited_at'         => 'datetime',
        'manual_corrected'       => 'boolean',
        // Gemini Text Compare (2026-10-07): audit aditif.
        'compare_score'          => 'float',
        'critical_diff_count'    => 'integer',
        'minor_diff_count'       => 'integer',
        'total_diffs'            => 'integer',
        'gemini_diffs_json'      => 'array',
        'external_response'      => 'array',
        'external_dispatched_at' => 'datetime',
    ];

    public function session()
    {
        return $this->belongsTo(CheckingSession::class, 'checking_session_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reference()
    {
        return $this->belongsTo(Reference::class);
    }

    public function manualReference()
    {
        return $this->belongsTo(ManualReference::class, 'manual_reference_id');
    }

    public function scopeProduction($query)
    {
        return $query->where('is_manual_test', false);
    }

    public function scopeManualTests($query)
    {
        return $query->where('is_manual_test', true);
    }

    public function textEditor()
    {
        return $this->belongsTo(User::class, 'text_edited_by');
    }

    /**
     * Bersihkan patch_b64 dari icon_summary agar ukuran MySQL tetap ringan,
     * sambil mempertahankan code, label, score, bbox, dan formatted_text.
     */
    public static function sanitizeIconSummary(?array $iconSummary): ?array
    {
        if (!is_array($iconSummary) || empty($iconSummary)) {
            return null;
        }

        $clean = $iconSummary;
        $labels = [];
        if (isset($clean['icons']) && is_array($clean['icons'])) {
            $cleanIcons = [];
            foreach ($clean['icons'] as $ic) {
                if (!is_array($ic)) {
                    continue;
                }
                unset($ic['patch_b64'], $ic['patch']);
                if (!empty($ic['label'])) {
                    $labels[] = (string) $ic['label'];
                }
                $cleanIcons[] = $ic;
            }
            $clean['icons'] = $cleanIcons;
        }

        if (empty($clean['labels']) && !empty($labels)) {
            $clean['labels'] = $labels;
        }
        $finalLabels = is_array($clean['labels'] ?? null) ? array_values($clean['labels']) : $labels;
        if (empty($clean['formatted_text'])) {
            $clean['formatted_text'] = !empty($finalLabels) ? ('[' . implode(', ', $finalLabels) . ']') : '[]';
        }
        if (!isset($clean['icon_count']) || $clean['icon_count'] === null) {
            $clean['icon_count'] = count($clean['icons'] ?? $finalLabels);
        }

        return $clean;
    }

    /**
     * Ekstrak kolom siap-simpan SQL dari icon_summary, visual_checks, dan blok similarity.
     */
    public static function extractIconDbFields(?array $iconSummary, ?array $visualChecks = null, ?array $sim = null): array
    {
        $sanitized = self::sanitizeIconSummary($iconSummary);
        $fields = [
            'icon_labels_text'   => $sanitized['formatted_text'] ?? null,
            'icon_count'         => isset($sanitized['icon_count']) ? (int) $sanitized['icon_count'] : null,
            'icon_summary_json'  => $sanitized,
            'icon_match'         => null,
            'icon_score'         => null,
            'visual_checks_json' => is_array($visualChecks) && !empty($visualChecks) ? $visualChecks : null,
        ];

        $vc = $fields['visual_checks_json'];
        if (is_array($vc)) {
            if (array_key_exists('icon_match', $vc) && $vc['icon_match'] !== null) {
                $fields['icon_match'] = (bool) $vc['icon_match'];
            }
            if (isset($vc['icon_score']) && is_numeric($vc['icon_score'])) {
                $fields['icon_score'] = round((float) $vc['icon_score'], 4);
            }
            if ($fields['icon_count'] === null && isset($vc['icon_count_check']) && is_numeric($vc['icon_count_check'])) {
                $fields['icon_count'] = (int) $vc['icon_count_check'];
            }
            if ($fields['icon_labels_text'] === null && !empty($vc['icon_labels_check'])) {
                $fields['icon_labels_text'] = (string) $vc['icon_labels_check'];
            }
        }

        if (is_array($sim)) {
            if ($fields['icon_match'] === null && array_key_exists('icon_match', $sim) && $sim['icon_match'] !== null) {
                $fields['icon_match'] = (bool) $sim['icon_match'];
            }
            if ($fields['icon_score'] === null && isset($sim['icon_score']) && is_numeric($sim['icon_score'])) {
                $fields['icon_score'] = round((float) $sim['icon_score'], 4);
            }
            if ($fields['icon_count'] === null && isset($sim['icon_count_check']) && is_numeric($sim['icon_count_check'])) {
                $fields['icon_count'] = (int) $sim['icon_count_check'];
            }
            if ($fields['icon_labels_text'] === null && !empty($sim['icon_labels_check'])) {
                $fields['icon_labels_text'] = (string) $sim['icon_labels_check'];
            }
        }

        return $fields;
    }
}
