<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EnableMultiActiveReferencesPool extends Migration
{
    /**
     * Perluas user_active_references agar 1 user dapat menandai beberapa
     * set Reference sekaligus (Pool Aktif) dengan 1 acuan utama (is_primary).
     */
    public function up()
    {
        Schema::table('user_active_references', function (Blueprint $table) {
            $table->index('user_id', 'user_active_references_user_id_idx');
            $table->dropUnique('user_active_references_user_unique');
        });

        Schema::table('user_active_references', function (Blueprint $table) {
            $table->boolean('is_primary')->default(true)->after('reference_id');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('is_primary');
            $table->unique(['user_id', 'active_set_key'], 'user_active_ref_user_set_unique');
        });

        DB::table('user_active_references')->update([
            'is_primary' => true,
            'sort_order' => 0,
        ]);
    }

    public function down()
    {
        // Pertahankan hanya 1 baris per user (prioritas is_primary, lalu id terkecil) sebelum pasang unique(user_id).
        $rows = DB::table('user_active_references')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'user_id']);

        $keepIds = [];
        foreach ($rows as $r) {
            if (!isset($keepIds[$r->user_id])) {
                $keepIds[$r->user_id] = $r->id;
            }
        }
        if (!empty($keepIds)) {
            DB::table('user_active_references')
                ->whereNotIn('id', array_values($keepIds))
                ->delete();
        }

        Schema::table('user_active_references', function (Blueprint $table) {
            $table->dropUnique('user_active_ref_user_set_unique');
            $table->dropColumn(['is_primary', 'sort_order']);
            $table->unique('user_id', 'user_active_references_user_unique');
            $table->dropIndex('user_active_references_user_id_idx');
        });
    }
}
