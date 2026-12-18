<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIconAndVisualFieldsToCheckTables extends Migration
{
    /**
     * Simpan hasil pembacaan simbol perawatan ISO 3758 dan visual_checks
     * (bold & icon compare) secara permanen ke tabel check_captures & check_ocr_results.
     * Semua kolom nullable agar 100% kompatibel dengan baris & payload lama.
     */
    public function up()
    {
        Schema::table('check_captures', function (Blueprint $table) {
            if (!Schema::hasColumn('check_captures', 'icon_labels_text')) {
                $col = $table->text('icon_labels_text')->nullable();
                if (Schema::hasColumn('check_captures', 'ocr_timings_json')) {
                    $col->after('ocr_timings_json');
                }
            }
            if (!Schema::hasColumn('check_captures', 'icon_count')) {
                $table->unsignedSmallInteger('icon_count')->nullable()->after('icon_labels_text');
            }
            if (!Schema::hasColumn('check_captures', 'icon_match')) {
                $table->boolean('icon_match')->nullable()->after('icon_count');
            }
            if (!Schema::hasColumn('check_captures', 'icon_score')) {
                $table->decimal('icon_score', 5, 4)->nullable()->after('icon_match');
            }
            if (!Schema::hasColumn('check_captures', 'icon_summary_json')) {
                $table->json('icon_summary_json')->nullable()->after('icon_score');
            }
            if (!Schema::hasColumn('check_captures', 'visual_checks_json')) {
                $table->json('visual_checks_json')->nullable()->after('icon_summary_json');
            }
        });

        Schema::table('check_ocr_results', function (Blueprint $table) {
            if (!Schema::hasColumn('check_ocr_results', 'icon_labels_text')) {
                $col = $table->text('icon_labels_text')->nullable();
                if (Schema::hasColumn('check_ocr_results', 'ocr_confidence')) {
                    $col->after('ocr_confidence');
                }
            }
            if (!Schema::hasColumn('check_ocr_results', 'icon_count')) {
                $table->unsignedSmallInteger('icon_count')->nullable()->after('icon_labels_text');
            }
            if (!Schema::hasColumn('check_ocr_results', 'icon_summary_json')) {
                $table->json('icon_summary_json')->nullable()->after('icon_count');
            }
            if (!Schema::hasColumn('check_ocr_results', 'bold_lines_json')) {
                $table->json('bold_lines_json')->nullable()->after('icon_summary_json');
            }
        });
    }

    public function down()
    {
        Schema::table('check_captures', function (Blueprint $table) {
            foreach ([
                'visual_checks_json',
                'icon_summary_json',
                'icon_score',
                'icon_match',
                'icon_count',
                'icon_labels_text',
            ] as $col) {
                if (Schema::hasColumn('check_captures', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('check_ocr_results', function (Blueprint $table) {
            foreach ([
                'bold_lines_json',
                'icon_summary_json',
                'icon_count',
                'icon_labels_text',
            ] as $col) {
                if (Schema::hasColumn('check_ocr_results', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
}
