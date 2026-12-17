<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTimingAndOcrConfidenceToCheckTables extends Migration
{
    /**
     * Tambahkan metrik waktu eksekusi (processing time) dan OCR confidence
     * pada tabel checking_sessions, check_captures, dan check_ocr_results.
     * Semua kolom nullable agar 100% kompatibel dengan baris & payload lama.
     */
    public function up()
    {
        Schema::table('checking_sessions', function (Blueprint $table) {
            if (!Schema::hasColumn('checking_sessions', 'processing_time_total_seconds')) {
                $col = $table->decimal('processing_time_total_seconds', 8, 3)->nullable();
                if (Schema::hasColumn('checking_sessions', 'compared_at')) {
                    $col->after('compared_at');
                }
            }
            if (!Schema::hasColumn('checking_sessions', 'split_preview_time_seconds')) {
                $table->decimal('split_preview_time_seconds', 8, 3)->nullable()->after('processing_time_total_seconds');
            }
            if (!Schema::hasColumn('checking_sessions', 'client_elapsed_seconds')) {
                $table->decimal('client_elapsed_seconds', 8, 3)->nullable()->after('split_preview_time_seconds');
            }
        });

        Schema::table('check_captures', function (Blueprint $table) {
            if (!Schema::hasColumn('check_captures', 'processing_time_seconds')) {
                $col = $table->decimal('processing_time_seconds', 8, 3)->nullable();
                if (Schema::hasColumn('check_captures', 'ocr_rec_model')) {
                    $col->after('ocr_rec_model');
                }
            }
            if (!Schema::hasColumn('check_captures', 'ocr_confidence')) {
                $table->decimal('ocr_confidence', 5, 4)->nullable()->after('processing_time_seconds');
            }
            if (!Schema::hasColumn('check_captures', 'ocr_timings_json')) {
                $table->json('ocr_timings_json')->nullable()->after('ocr_confidence');
            }
        });

        Schema::table('check_ocr_results', function (Blueprint $table) {
            if (!Schema::hasColumn('check_ocr_results', 'processing_time_seconds')) {
                $col = $table->decimal('processing_time_seconds', 8, 3)->nullable();
                if (Schema::hasColumn('check_ocr_results', 'engine')) {
                    $col->after('engine');
                }
            }
            if (!Schema::hasColumn('check_ocr_results', 'ocr_confidence')) {
                $table->decimal('ocr_confidence', 5, 4)->nullable()->after('processing_time_seconds');
            }
        });
    }

    public function down()
    {
        Schema::table('checking_sessions', function (Blueprint $table) {
            foreach (['client_elapsed_seconds', 'split_preview_time_seconds', 'processing_time_total_seconds'] as $col) {
                if (Schema::hasColumn('checking_sessions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('check_captures', function (Blueprint $table) {
            foreach (['ocr_timings_json', 'ocr_confidence', 'processing_time_seconds'] as $col) {
                if (Schema::hasColumn('check_captures', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('check_ocr_results', function (Blueprint $table) {
            foreach (['ocr_confidence', 'processing_time_seconds'] as $col) {
                if (Schema::hasColumn('check_ocr_results', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
}
