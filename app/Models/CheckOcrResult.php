<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CheckOcrResult extends Model
{
    use HasFactory;

    protected $table = 'check_ocr_results';

    protected $fillable = [
        'user_id',
        'manual_reference_id',
        'is_manual_test',
        'check_session_code',
        'sheet_no',
        'side',
        'label_slot',
        'client_filename',
        'saved_filename',
        'request_id',
        'cleaned_text',
        'lines',
        'status',
        'is_empty',
        'engine',
        'processing_time_seconds',
        'ocr_confidence',
        'icon_labels_text',
        'icon_count',
        'icon_summary_json',
        'bold_lines_json',
        'processed_at',
    ];

    protected $casts = [
        'manual_reference_id'     => 'integer',
        'is_manual_test'          => 'boolean',
        'sheet_no'     => 'integer',
        'label_slot'   => 'integer',
        'lines'                   => 'array',
        'is_empty'                => 'boolean',
        'processing_time_seconds' => 'float',
        'ocr_confidence'          => 'float',
        'icon_count'              => 'integer',
        'icon_summary_json'       => 'array',
        'bold_lines_json'         => 'array',
        'processed_at'            => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function manualReference()
    {
        return $this->belongsTo(ManualReference::class, 'manual_reference_id');
    }

    /**
     * Slot global 1..4 (front1=1, front2=2, back1=3, back2=4).
     */
    public function globalSlot(): int
    {
        return $this->side === 'back' ? ((int) $this->label_slot) + 2 : (int) $this->label_slot;
    }
}
