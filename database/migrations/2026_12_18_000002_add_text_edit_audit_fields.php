<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTextEditAuditFields extends Migration
{
    /**
     * Tambahkan kolom jejak audit edit teks OCR pada reference_ocr_results
     * dan check_captures, serta tabel riwayat ocr_text_edit_logs.
     * Semua kolom nullable agar 100% kompatibel dengan baris lama.
     */
    public function up()
    {
        Schema::table('reference_ocr_results', function (Blueprint $table) {
            if (!Schema::hasColumn('reference_ocr_results', 'cleaned_text_original')) {
                $col = $table->longText('cleaned_text_original')->nullable();
                if (Schema::hasColumn('reference_ocr_results', 'has_back')) {
                    $col->after('has_back');
                }
            }
            if (!Schema::hasColumn('reference_ocr_results', 'lines_original')) {
                $table->json('lines_original')->nullable()->after('cleaned_text_original');
            }
            if (!Schema::hasColumn('reference_ocr_results', 'cleaned_text_front_original')) {
                $table->longText('cleaned_text_front_original')->nullable()->after('lines_original');
            }
            if (!Schema::hasColumn('reference_ocr_results', 'lines_front_original')) {
                $table->json('lines_front_original')->nullable()->after('cleaned_text_front_original');
            }
            if (!Schema::hasColumn('reference_ocr_results', 'cleaned_text_back_original')) {
                $table->longText('cleaned_text_back_original')->nullable()->after('lines_front_original');
            }
            if (!Schema::hasColumn('reference_ocr_results', 'lines_back_original')) {
                $table->json('lines_back_original')->nullable()->after('cleaned_text_back_original');
            }
            if (!Schema::hasColumn('reference_ocr_results', 'edited_by')) {
                $table->foreignId('edited_by')->nullable()->after('lines_back_original')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('reference_ocr_results', 'edited_by_name')) {
                $table->string('edited_by_name', 120)->nullable()->after('edited_by');
            }
            if (!Schema::hasColumn('reference_ocr_results', 'edited_at')) {
                $table->timestamp('edited_at')->nullable()->after('edited_by_name');
            }
            if (!Schema::hasColumn('reference_ocr_results', 'edit_note')) {
                $table->string('edit_note', 255)->nullable()->after('edited_at');
            }
            if (!Schema::hasColumn('reference_ocr_results', 'edit_count')) {
                $table->unsignedSmallInteger('edit_count')->default(0)->after('edit_note');
            }
        });

        Schema::table('check_captures', function (Blueprint $table) {
            if (!Schema::hasColumn('check_captures', 'cleaned_text_original')) {
                $col = $table->longText('cleaned_text_original')->nullable();
                if (Schema::hasColumn('check_captures', 'visual_checks_json')) {
                    $col->after('visual_checks_json');
                }
            }
            if (!Schema::hasColumn('check_captures', 'compare_score_original')) {
                $table->decimal('compare_score_original', 5, 4)->nullable()->after('cleaned_text_original');
            }
            if (!Schema::hasColumn('check_captures', 'text_edited_by')) {
                $table->foreignId('text_edited_by')->nullable()->after('compare_score_original')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('check_captures', 'text_edited_by_name')) {
                $table->string('text_edited_by_name', 120)->nullable()->after('text_edited_by');
            }
            if (!Schema::hasColumn('check_captures', 'text_edited_at')) {
                $table->timestamp('text_edited_at')->nullable()->after('text_edited_by_name');
            }
            if (!Schema::hasColumn('check_captures', 'text_edit_note')) {
                $table->string('text_edit_note', 255)->nullable()->after('text_edited_at');
            }
            if (!Schema::hasColumn('check_captures', 'manual_corrected')) {
                $table->boolean('manual_corrected')->default(false)->after('text_edit_note');
            }
        });

        if (!Schema::hasTable('ocr_text_edit_logs')) {
            Schema::create('ocr_text_edit_logs', function (Blueprint $table) {
                $table->id();
                $table->string('target_type', 40);
                $table->unsignedBigInteger('target_id');
                $table->string('slot_key', 32)->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('editor_name', 120);
                $table->string('action', 16)->default('edit');
                $table->longText('old_text')->nullable();
                $table->longText('new_text')->nullable();
                $table->string('note', 255)->nullable();
                $table->json('suggestions_accepted')->nullable();
                $table->string('verdict_before', 16)->nullable();
                $table->string('verdict_after', 16)->nullable();
                $table->decimal('score_before', 5, 4)->nullable();
                $table->decimal('score_after', 5, 4)->nullable();
                $table->timestamps();

                $table->index(['target_type', 'target_id'], 'ocr_text_edit_logs_target_idx');
                $table->index(['user_id', 'created_at'], 'ocr_text_edit_logs_user_created_idx');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('ocr_text_edit_logs');

        Schema::table('check_captures', function (Blueprint $table) {
            if (Schema::hasColumn('check_captures', 'text_edited_by')) {
                $table->dropForeign(['text_edited_by']);
            }
            foreach ([
                'manual_corrected',
                'text_edit_note',
                'text_edited_at',
                'text_edited_by_name',
                'text_edited_by',
                'compare_score_original',
                'cleaned_text_original',
            ] as $col) {
                if (Schema::hasColumn('check_captures', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('reference_ocr_results', function (Blueprint $table) {
            if (Schema::hasColumn('reference_ocr_results', 'edited_by')) {
                $table->dropForeign(['edited_by']);
            }
            foreach ([
                'edit_count',
                'edit_note',
                'edited_at',
                'edited_by_name',
                'edited_by',
                'lines_back_original',
                'cleaned_text_back_original',
                'lines_front_original',
                'cleaned_text_front_original',
                'lines_original',
                'cleaned_text_original',
            ] as $col) {
                if (Schema::hasColumn('reference_ocr_results', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
}
