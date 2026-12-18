<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OcrTextEditLog extends Model
{
    use HasFactory;

    protected $table = 'ocr_text_edit_logs';

    protected $fillable = [
        'target_type',
        'target_id',
        'slot_key',
        'user_id',
        'editor_name',
        'action',
        'old_text',
        'new_text',
        'note',
        'suggestions_accepted',
        'verdict_before',
        'verdict_after',
        'score_before',
        'score_after',
    ];

    protected $casts = [
        'target_id'            => 'integer',
        'suggestions_accepted' => 'array',
        'score_before'         => 'float',
        'score_after'          => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
