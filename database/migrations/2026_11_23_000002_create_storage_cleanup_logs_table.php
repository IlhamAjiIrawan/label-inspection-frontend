<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateStorageCleanupLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('storage_cleanup_logs', function (Blueprint $table) {
            $table->id();
            $table->string('triggered_by', 60)->default('system_cron')->index();
            $table->string('category', 50)->default('all');
            $table->unsignedInteger('pass_deleted')->default(0);
            $table->unsignedInteger('failed_deleted')->default(0);
            $table->unsignedInteger('pending_deleted')->default(0);
            $table->unsignedInteger('total_deleted')->default(0);
            $table->unsignedBigInteger('freed_bytes')->default(0);
            $table->string('freed_formatted', 50)->default('0 B');
            $table->boolean('dry_run')->default(false)->index();
            $table->string('status', 20)->default('success')->index();
            $table->text('message')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('storage_cleanup_logs');
    }
}
