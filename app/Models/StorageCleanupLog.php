<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StorageCleanupLog extends Model
{
    use HasFactory;

    protected $table = 'storage_cleanup_logs';

    protected $fillable = [
        'triggered_by',
        'category',
        'pass_deleted',
        'failed_deleted',
        'pending_deleted',
        'total_deleted',
        'freed_bytes',
        'freed_formatted',
        'dry_run',
        'status',
        'message',
        'details',
    ];

    protected $casts = [
        'dry_run'         => 'boolean',
        'pass_deleted'    => 'integer',
        'failed_deleted'  => 'integer',
        'pending_deleted' => 'integer',
        'total_deleted'   => 'integer',
        'freed_bytes'     => 'integer',
        'details'         => 'array',
    ];
}
