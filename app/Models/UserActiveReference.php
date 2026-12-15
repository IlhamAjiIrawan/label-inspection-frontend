<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserActiveReference extends Model
{
    use HasFactory;

    protected $table = 'user_active_references';

    protected $fillable = [
        'user_id',
        'active_set_key',
        'reference_id',
        'is_primary',
        'sort_order',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * User pemilik status acuan aktif ini.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Baris acuan perwakilan dari set yang sedang aktif.
     */
    public function reference()
    {
        return $this->belongsTo(Reference::class);
    }
}
