<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ManualReference extends Model
{
    use HasFactory;

    public const MAX_SHEETS = 4;

    /**
     * Kamus simbol perawatan ISO 3758 (sinkron dengan label-inspection-backend/app/vision/icon_templates/catalog.json).
     */
    public const ICON_CATALOG = [
        ['code' => 'wash_30', 'label' => 'Machine Wash Cold', 'family' => 'wash'],
        ['code' => 'wash_30_delicate', 'label' => 'Machine Wash Cold Delicate', 'family' => 'wash'],
        ['code' => 'wash_30_very_delicate', 'label' => 'Machine Wash Cold Very Delicate', 'family' => 'wash'],
        ['code' => 'wash_40', 'label' => 'Machine Wash Warm', 'family' => 'wash'],
        ['code' => 'wash_40_delicate', 'label' => 'Machine Wash Warm Delicate', 'family' => 'wash'],
        ['code' => 'wash_60', 'label' => 'Machine Wash Hot', 'family' => 'wash'],
        ['code' => 'wash_normal', 'label' => 'Machine Wash', 'family' => 'wash'],
        ['code' => 'hand_wash', 'label' => 'Hand Wash', 'family' => 'wash'],
        ['code' => 'do_not_wash', 'label' => 'Do Not Wash', 'family' => 'wash'],
        ['code' => 'bleach_allowed', 'label' => 'Bleach Allowed', 'family' => 'bleach'],
        ['code' => 'non_chlorine_bleach', 'label' => 'Non-Chlorine Bleach Only', 'family' => 'bleach'],
        ['code' => 'no_bleach', 'label' => 'Do Not Bleach', 'family' => 'bleach'],
        ['code' => 'tumble_dry_normal', 'label' => 'Tumble Dry Normal', 'family' => 'tumble_dry'],
        ['code' => 'tumble_dry_low', 'label' => 'Tumble Dry Low', 'family' => 'tumble_dry'],
        ['code' => 'tumble_dry_medium', 'label' => 'Tumble Dry Medium', 'family' => 'tumble_dry'],
        ['code' => 'tumble_dry_high', 'label' => 'Tumble Dry High', 'family' => 'tumble_dry'],
        ['code' => 'do_not_tumble_dry', 'label' => 'Do Not Tumble Dry', 'family' => 'tumble_dry'],
        ['code' => 'line_dry', 'label' => 'Line Dry', 'family' => 'natural_dry'],
        ['code' => 'drip_dry', 'label' => 'Drip Dry', 'family' => 'natural_dry'],
        ['code' => 'dry_flat', 'label' => 'Dry Flat', 'family' => 'natural_dry'],
        ['code' => 'dry_in_shade', 'label' => 'Dry In Shade', 'family' => 'natural_dry'],
        ['code' => 'iron', 'label' => 'Iron', 'family' => 'iron'],
        ['code' => 'cool_iron', 'label' => 'Cool Iron', 'family' => 'iron'],
        ['code' => 'warm_iron', 'label' => 'Warm Iron', 'family' => 'iron'],
        ['code' => 'hot_iron', 'label' => 'Hot Iron', 'family' => 'iron'],
        ['code' => 'no_iron', 'label' => 'Do Not Iron', 'family' => 'iron'],
        ['code' => 'dry_clean', 'label' => 'Dry Clean', 'family' => 'dry_clean'],
        ['code' => 'dry_clean_p', 'label' => 'Dry Clean (PCE)', 'family' => 'dry_clean'],
        ['code' => 'dry_clean_f', 'label' => 'Dry Clean (Petroleum)', 'family' => 'dry_clean'],
        ['code' => 'no_dry_clean', 'label' => 'Do Not Dry Clean', 'family' => 'dry_clean'],
    ];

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
