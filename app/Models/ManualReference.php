<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ManualReference extends Model
{
    use HasFactory;

    public const MAX_SHEETS = 4;

    protected $table = 'manual_references';

    protected $fillable = [
        'user_id',
        'name',
        'description',
        'sheet_count',
        'is_preset',
    ];

    protected $casts = [
        'user_id'     => 'integer',
        'sheet_count' => 'integer',
        'is_preset'   => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function sheets()
    {
        return $this->hasMany(ManualReferenceSheet::class, 'manual_reference_id')
            ->orderBy('sheet_no');
    }

    public function checkingSessions()
    {
        return $this->hasMany(CheckingSession::class, 'manual_reference_id');
    }
}
