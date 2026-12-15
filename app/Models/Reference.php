<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Reference extends Model
{
    use HasFactory;

    public const MAX_SHEETS = 4;

    protected $table = 'references';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'template_id',
        'template_name',
        'name',
        'match_keywords',
        'template_width',
        'template_height',
        'image_path',
        'filename',
        'session_key',
        'template_set_key',
        'side',
        'sheet_no',
        'sheet_count',
        'fastapi_ref_id',
        'fastapi_ocr_status',
        'fastapi_thumb_url',
        'active',
        'resolution_w',
        'resolution_h',
        'filesize',
    ];

    /**
     * Cast atribut ke tipe native.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'active'      => 'boolean',
        'sheet_no'    => 'integer',
        'sheet_count' => 'integer',
    ];

    /**
     * Key pengelompokan set multi-lembar; fallback ke session_key untuk template 1 lembar lama.
     */
    public function effectiveSetKey(): string
    {
        return (string) ($this->template_set_key ?: $this->session_key ?: '');
    }

    /**
     * Scope query untuk semua baris dalam satu set template (multi-lembar maupun 1 lembar lama).
     */
    public function scopeForSet($query, string $setKey)
    {
        return $query->where(function ($q) use ($setKey) {
            $q->where('template_set_key', $setKey)
              ->orWhere(function ($q2) use ($setKey) {
                  $q2->whereNull('template_set_key')
                     ->where('session_key', $setKey);
              });
        });
    }

    /**
     * Get the user that owns the reference.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function ocrResult()
    {
        return $this->hasOne(ReferenceOcrResult::class);
    }

    public function checkingSessions()
    {
        return $this->hasMany(CheckingSession::class);
    }

    public function checkCaptures()
    {
        return $this->hasMany(CheckCapture::class, 'reference_id');
    }
}
