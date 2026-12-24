<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CheckingSession extends Model
{
    use HasFactory;

    public const MAX_SHEETS = 4;

    protected $table = 'checking_sessions';

    protected $fillable = [
        'user_id',
        'reference_id',
        'manual_reference_id',
        'is_manual_test',
        'input_source',
        'batch_code',
        'set_code',
        'sheet_no',
        'sheet_count',
        'template_id',
        'template_name',
        'template_width',
        'template_height',
        'total_slots',
        'status',
        'notes',
        // Visual Compare Mode (PLAN_VISUAL_COMPARE_MODE §7)
        'compare_status',
        'match_mode',
        'auto_match_score',
        'compare_summary',
        'compared_at',
        'processing_time_total_seconds',
        'split_preview_time_seconds',
        'client_elapsed_seconds',
        'external_status',
        'external_batch_id',
        'external_response',
        'external_dispatched_at',
        'external_error',
        'retry_count',
    ];

    protected $casts = [
        'manual_reference_id'    => 'integer',
        'is_manual_test'         => 'boolean',
        'sheet_no'               => 'integer',
        'sheet_count'            => 'integer',
        'template_width'         => 'integer',
        'template_height'        => 'integer',
        'total_slots'            => 'integer',
        'retry_count'            => 'integer',
        'compare_summary'        => 'array',
        'auto_match_score'              => 'float',
        'compared_at'                   => 'datetime',
        'processing_time_total_seconds' => 'float',
        'split_preview_time_seconds'    => 'float',
        'client_elapsed_seconds'        => 'float',
        'external_response'             => 'array',
        'external_dispatched_at' => 'datetime',
    ];

    public function scopeForSet($query, string $setCode)
    {
        return $query->where('set_code', $setCode)->orderBy('sheet_no');
    }

    public function scopeProduction($query)
    {
        return $query->where('is_manual_test', false);
    }

    public function scopeManualTests($query)
    {
        return $query->where('is_manual_test', true);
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

    public function captures()
    {
        return $this->hasMany(CheckCapture::class, 'checking_session_id');
    }
}
