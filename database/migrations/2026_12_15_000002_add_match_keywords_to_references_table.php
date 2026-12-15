<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddMatchKeywordsToReferencesTable extends Migration
{
    public function up()
    {
        Schema::table('references', function (Blueprint $table) {
            $table->string('match_keywords', 255)->nullable()->after('name');
        });
    }

    public function down()
    {
        Schema::table('references', function (Blueprint $table) {
            $table->dropColumn('match_keywords');
        });
    }
}
