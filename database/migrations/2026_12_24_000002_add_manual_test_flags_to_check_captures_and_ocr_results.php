<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('check_captures')) {
            Schema::table('check_captures', function (Blueprint $table) {
                if (!Schema::hasColumn('check_captures', 'manual_reference_id')) {
                    $table->foreignId('manual_reference_id')
                        ->nullable()
                        ->after('reference_id')
                        ->constrained('manual_references')
                        ->nullOnDelete();
                }
                if (!Schema::hasColumn('check_captures', 'is_manual_test')) {
                    $table->boolean('is_manual_test')->default(false)->after('manual_reference_id');
                }
                if (!Schema::hasColumn('check_captures', 'input_source')) {
                    $table->string('input_source', 20)->default('camera')->after('is_manual_test');
                }
            });

            if (!$this->hasTableIndex('check_captures', 'check_captures_manual_test_idx')) {
                Schema::table('check_captures', function (Blueprint $table) {
                    $table->index(['is_manual_test', 'created_at'], 'check_captures_manual_test_idx');
                });
            }
        }

        if (Schema::hasTable('check_ocr_results')) {
            Schema::table('check_ocr_results', function (Blueprint $table) {
                if (!Schema::hasColumn('check_ocr_results', 'manual_reference_id')) {
                    $table->foreignId('manual_reference_id')
                        ->nullable()
                        ->after('user_id')
                        ->constrained('manual_references')
                        ->nullOnDelete();
                }
                if (!Schema::hasColumn('check_ocr_results', 'is_manual_test')) {
                    $table->boolean('is_manual_test')->default(false)->after('manual_reference_id');
                }
            });

            if (!$this->hasTableIndex('check_ocr_results', 'check_ocr_results_manual_test_idx')) {
                Schema::table('check_ocr_results', function (Blueprint $table) {
                    $table->index(['is_manual_test', 'created_at'], 'check_ocr_results_manual_test_idx');
                });
            }
        }

        $this->backfillManualDiscriminatorAndSummary();
    }

    public function down(): void
    {
        if (Schema::hasTable('check_ocr_results')) {
            if ($this->hasTableIndex('check_ocr_results', 'check_ocr_results_manual_test_idx')) {
                Schema::table('check_ocr_results', function (Blueprint $table) {
                    $table->dropIndex('check_ocr_results_manual_test_idx');
                });
            }
            Schema::table('check_ocr_results', function (Blueprint $table) {
                if (Schema::hasColumn('check_ocr_results', 'manual_reference_id')) {
                    $table->dropConstrainedForeignId('manual_reference_id');
                }
                if (Schema::hasColumn('check_ocr_results', 'is_manual_test')) {
                    $table->dropColumn('is_manual_test');
                }
            });
        }

        if (Schema::hasTable('check_captures')) {
            if ($this->hasTableIndex('check_captures', 'check_captures_manual_test_idx')) {
                Schema::table('check_captures', function (Blueprint $table) {
                    $table->dropIndex('check_captures_manual_test_idx');
                });
            }
            Schema::table('check_captures', function (Blueprint $table) {
                if (Schema::hasColumn('check_captures', 'manual_reference_id')) {
                    $table->dropConstrainedForeignId('manual_reference_id');
                }
                foreach (['input_source', 'is_manual_test'] as $col) {
                    if (Schema::hasColumn('check_captures', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }

    private function hasTableIndex(string $table, string $indexName): bool
    {
        $conn = DB::connection();
        $driver = $conn->getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $dbName = $conn->getDatabaseName();
            $rows = DB::select(
                'SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
                [$dbName, $table, $indexName]
            );
            return !empty($rows);
        }

        if ($driver === 'sqlite') {
            $rows = DB::select("PRAGMA index_list('{$table}')");
            foreach ($rows as $row) {
                if (($row->name ?? '') === $indexName) {
                    return true;
                }
            }
            return false;
        }

        return false;
    }

    private function backfillManualDiscriminatorAndSummary(): void
    {
        if (!Schema::hasTable('checking_sessions') || !Schema::hasColumn('checking_sessions', 'is_manual_test')) {
            return;
        }

        $manualSessions = DB::table('checking_sessions')
            ->where('is_manual_test', true)
            ->get([
                'id',
                'batch_code',
                'manual_reference_id',
                'input_source',
                'compare_status',
                'compare_summary',
            ]);

        foreach ($manualSessions as $session) {
            if (Schema::hasTable('check_captures')) {
                DB::table('check_captures')
                    ->where('checking_session_id', $session->id)
                    ->update([
                        'manual_reference_id' => $session->manual_reference_id,
                        'is_manual_test'      => true,
                        'input_source'        => $session->input_source ?: 'camera',
                    ]);
            }

            if (Schema::hasTable('check_ocr_results') && !empty($session->batch_code)) {
                DB::table('check_ocr_results')
                    ->where('check_session_code', $session->batch_code)
                    ->update([
                        'manual_reference_id' => $session->manual_reference_id,
                        'is_manual_test'      => true,
                    ]);
            }

            if (Schema::hasTable('check_captures')) {
                $existingSummary = is_string($session->compare_summary)
                    ? (json_decode($session->compare_summary, true) ?: [])
                    : ((array) ($session->compare_summary ?? []));
                $recordedTotal = (int) ($existingSummary['total'] ?? 0);

                if ($session->compare_status === 'mismatch' && $recordedTotal === 0) {
                    $captures = DB::table('check_captures')
                        ->where('checking_session_id', $session->id)
                        ->get(['compare_verdict']);

                    $pass = 0;
                    $fail = 0;
                    $skip = 0;
                    foreach ($captures as $cap) {
                        $verdict = strtoupper((string) ($cap->compare_verdict ?? ''));
                        if ($verdict === 'PASS') {
                            $pass++;
                        } elseif ($verdict === 'FAIL') {
                            $fail++;
                        } elseif ($verdict === 'SKIP') {
                            $skip++;
                        }
                    }

                    $countedTotal = $pass + $fail + $skip;
                    if ($countedTotal > 0) {
                        $allPass = ($fail === 0 && $pass > 0);
                        $newCompareStatus = $allPass ? 'match' : ($pass === 0 ? 'mismatch' : 'partial');

                        DB::table('checking_sessions')
                            ->where('id', $session->id)
                            ->update([
                                'compare_status'  => $newCompareStatus,
                                'compare_summary' => json_encode([
                                    'source'   => $existingSummary['source'] ?? 'ocr_similarity',
                                    'match'    => $pass,
                                    'mismatch' => $fail,
                                    'total'    => $countedTotal,
                                ]),
                            ]);
                    }
                }
            }
        }
    }
};
