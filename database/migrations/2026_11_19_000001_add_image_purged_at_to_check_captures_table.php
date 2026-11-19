<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddImagePurgedAtToCheckCapturesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 1. Tambah kolom image_purged_at
        Schema::table('check_captures', function (Blueprint $table) {
            if (!Schema::hasColumn('check_captures', 'image_purged_at')) {
                $table->timestamp('image_purged_at')->nullable()->after('image_path')->index();
            }
        });

        // 2. Buat image_path NULLABLE (agar saat file fisik dihapus/dibersihkan, bisa di-null-kan atau tetap histori)
        try {
            DB::statement('ALTER TABLE `check_captures` MODIFY `image_path` VARCHAR(255) NULL');
        } catch (\Exception $e) {
            // Fallback SQLite/testing (tidak support MODIFY COLUMN secara direct)
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('check_captures', function (Blueprint $table) {
            if (Schema::hasColumn('check_captures', 'image_purged_at')) {
                $table->dropIndex(['image_purged_at']);
                $table->dropColumn('image_purged_at');
            }
        });

        try {
            DB::statement('ALTER TABLE `check_captures` MODIFY `image_path` VARCHAR(255) NOT NULL');
        } catch (\Exception $e) {
        }
    }
}
