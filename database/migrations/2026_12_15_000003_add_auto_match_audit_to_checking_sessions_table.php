<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddAutoMatchAuditToCheckingSessionsTable extends Migration
{
    public function up()
    {
        Schema::table('checking_sessions', function (Blueprint $table) {
            $table->string('match_mode', 32)->nullable()->after('compare_status');
            $table->decimal('auto_match_score', 5, 4)->nullable()->after('match_mode');
        });
    }

    public function down()
    {
        Schema::table('checking_sessions', function (Blueprint $table) {
            $table->dropColumn(['match_mode', 'auto_match_score']);
        });
    }
}
