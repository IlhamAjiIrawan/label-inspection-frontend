<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateManualReferencesAndTestColumns extends Migration
{
    /**
     * Buat tabel manual_references & manual_reference_sheets untuk ground truth manual,
     * serta tambahkan penanda uji manual pada tabel checking_sessions agar terisolasi
     * dari statistik shift produksi.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('manual_references')) {
            Schema::create('manual_references', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name', 100);
                $table->string('description', 255)->nullable();
                $table->unsignedTinyInteger('sheet_count')->default(1);
                $table->boolean('is_preset')->default(false);
                $table->timestamps();

                $table->index('name', 'manual_references_name_idx');
            });
        }

        if (!Schema::hasTable('manual_reference_sheets')) {
            Schema::create('manual_reference_sheets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('manual_reference_id')
                    ->constrained('manual_references')
                    ->cascadeOnDelete();
                $table->unsignedTinyInteger('sheet_no');
                $table->longText('front1_text')->nullable();
                $table->longText('front2_text')->nullable();
                $table->longText('back1_text')->nullable();
                $table->longText('back2_text')->nullable();
                $table->timestamps();

                $table->unique(['manual_reference_id', 'sheet_no'], 'uq_manual_ref_sheet_no');
            });
        }

        Schema::table('checking_sessions', function (Blueprint $table) {
            if (!Schema::hasColumn('checking_sessions', 'manual_reference_id')) {
                $table->foreignId('manual_reference_id')
                    ->nullable()
                    ->after('reference_id')
                    ->constrained('manual_references')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('checking_sessions', 'is_manual_test')) {
                $table->boolean('is_manual_test')
                    ->default(false)
                    ->after('manual_reference_id');
            }
            if (!Schema::hasColumn('checking_sessions', 'input_source')) {
                $table->string('input_source', 20)
                    ->default('camera')
                    ->after('is_manual_test');
            }
        });

        try {
            Schema::table('checking_sessions', function (Blueprint $table) {
                $table->index(['is_manual_test', 'created_at'], 'checking_sessions_manual_test_created_idx');
            });
        } catch (\Exception $e) {
            // Index mungkin sudah ada
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('checking_sessions', function (Blueprint $table) {
            try {
                $table->dropIndex('checking_sessions_manual_test_created_idx');
            } catch (\Exception $e) {
            }
            if (Schema::hasColumn('checking_sessions', 'manual_reference_id')) {
                try {
                    $table->dropForeign(['manual_reference_id']);
                } catch (\Exception $e) {
                }
            }
            $colsToDrop = [];
            foreach (['input_source', 'is_manual_test', 'manual_reference_id'] as $col) {
                if (Schema::hasColumn('checking_sessions', $col)) {
                    $colsToDrop[] = $col;
                }
            }
            if (!empty($colsToDrop)) {
                $table->dropColumn($colsToDrop);
            }
        });

        Schema::dropIfExists('manual_reference_sheets');
        Schema::dropIfExists('manual_references');
    }
}
