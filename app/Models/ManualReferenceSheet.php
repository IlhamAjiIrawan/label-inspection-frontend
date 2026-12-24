<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ManualReferenceSheet extends Model
{
    use HasFactory;

    protected $table = 'manual_reference_sheets';

    protected $fillable = [
        'manual_reference_id',
        'sheet_no',
        'front1_text',
        'front2_text',
        'back1_text',
        'back2_text',
    ];

    protected $casts = [
        'manual_reference_id' => 'integer',
        'sheet_no'            => 'integer',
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
        return [
            '1' => $this->front1_text,
            '2' => $this->front2_text,
            '3' => $this->back1_text,
            '4' => $this->back2_text,
        ];
    }
}
