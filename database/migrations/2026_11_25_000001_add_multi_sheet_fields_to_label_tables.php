<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddMultiSheetFieldsToLabelTables extends Migration
{
    /**
     * Dukungan template multi-lembar (Opsi B: 1 sesi per lembar, digabung oleh set).
     * Semua kolom baru memiliki default aman (sheet_no=1, sheet_count=1, nullable set key/code)
     * agar data dan alur 1-lembar lama tetap kompatibel 100%.
     *
     * @return void
     */
    public function up()
    {
        // 1. Tabel references: ikat kelompok lembar lewat template_set_key + nomor/jumlah lembar
        Schema::table('references', function (Blueprint $table) {
            $table->string('template_set_key', 64)->nullable()->after('session_key');
            $table->unsignedTinyInteger('sheet_no')->default(1)->after('side');
            $table->unsignedTinyInteger('sheet_count')->default(1)->after('sheet_no');

            $table->index(['user_id', 'template_set_key'], 'references_user_template_set');
        });

        // 2. Tabel checking_sessions: kelompokkan beberapa sesi (1 sesi/lembar) dalam 1 set pemeriksaan
        Schema::table('checking_sessions', function (Blueprint $table) {
            $table->string('set_code', 64)->nullable()->after('batch_code');
            $table->unsignedTinyInteger('sheet_no')->default(1)->after('set_code');
            $table->unsignedTinyInteger('sheet_count')->default(1)->after('sheet_no');

            $table->index(['user_id', 'set_code'], 'checking_sessions_user_set_code');
            $table->index(['set_code', 'sheet_no'], 'checking_sessions_set_sheet');
        });

        // 3. Tabel check_ocr_results: tambah sheet_no dan perluas unique index agar tiap lembar independen
        Schema::table('check_ocr_results', function (Blueprint $table) {
            $table->unsignedTinyInteger('sheet_no')->default(1)->after('check_session_code');
        });

        // Buat unique index baru lebih dulu sebelum menghapus index lama (aman untuk FK user_id di MySQL)
        Schema::table('check_ocr_results', function (Blueprint $table) {
            $table->unique(
                ['user_id', 'check_session_code', 'sheet_no', 'side', 'label_slot'],
                'uq_check_ocr_user_session_sheet_side_slot'
            );
            $table->dropUnique('uq_check_ocr_user_session_side_slot');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Pastikan index penopang FK user_id tetap ada di check_ocr_results sebelum lepas unique baru
        $ocrKeys = collect(DB::select('SHOW INDEX FROM `check_ocr_results`'))->pluck('Key_name')->all();
        if (!in_array('uq_check_ocr_user_session_side_slot', $ocrKeys, true)) {
            Schema::table('check_ocr_results', function (Blueprint $table) {
                $table->unique(
                    ['user_id', 'check_session_code', 'side', 'label_slot'],
                    'uq_check_ocr_user_session_side_slot'
                );
            });
        }

        Schema::table('check_ocr_results', function (Blueprint $table) {
            $table->dropUnique('uq_check_ocr_user_session_sheet_side_slot');
            $table->dropColumn('sheet_no');
        });

        Schema::table('checking_sessions', function (Blueprint $table) {
            $table->dropIndex('checking_sessions_set_sheet');
            $table->dropIndex('checking_sessions_user_set_code');
            $table->dropColumn(['set_code', 'sheet_no', 'sheet_count']);
        });

        Schema::table('references', function (Blueprint $table) {
            $table->dropIndex('references_user_template_set');
            $table->dropColumn(['template_set_key', 'sheet_no', 'sheet_count']);
        });
    }
}
