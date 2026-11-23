<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCleanupIndexesToCheckCapturesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('check_captures', function (Blueprint $table) {
            // Index komposit untuk query cleanup: WHERE image_purged_at IS NULL AND created_at <= cutoff
            $table->index(['image_purged_at', 'created_at'], 'check_captures_purged_created_idx');

            // Index komposit untuk query cleanup pending stale: WHERE status = 'pending' AND created_at <= cutoff
            $table->index(['status', 'created_at'], 'check_captures_status_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('check_captures', function (Blueprint $table) {
            $table->dropIndex('check_captures_purged_created_idx');
            $table->dropIndex('check_captures_status_created_idx');
        });
    }
}
