<?php

namespace Tests\Feature;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\OcrTextEditLog;
use App\Models\Reference;
use App\Models\ReferenceOcrResult;
use App\Models\User;
use App\Services\ActiveReferenceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class OcrTextEditTest extends TestCase
{
    use DatabaseTransactions;

    protected $operator;
    protected $otherOperator;
    protected $admin;
    protected $reference;
    protected $refOcr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operator = User::firstOrCreate(
            ['nik' => '000000401'],
            [
                'name'      => 'Operator Budi',
                'username'  => 'op_budi_401',
                'email'     => 'op_budi_401@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );

        $this->otherOperator = User::firstOrCreate(
            ['nik' => '000000402'],
            [
                'name'      => 'Operator Sari',
                'username'  => 'op_sari_402',
                'email'     => 'op_sari_402@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );

        $this->admin = User::firstOrCreate(
            ['nik' => '000000409'],
            [
                'name'      => 'Admin Andi',
                'username'  => 'admin_andi_409',
                'email'     => 'admin_andi_409@example.com',
                'role'      => 'admin',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );

        $this->reference = Reference::create([
            'user_id'          => $this->admin->id,
            'template_id'      => 'AUTO',
            'template_name'    => 'Edit Ref Test',
            'name'             => 'Edit Ref Test',
            'template_width'   => 10,
            'template_height'  => 20,
            'image_path'       => 'reference/20261218/1/edit-ref.jpg',
            'filename'         => 'edit-ref-front-1.png',
            'session_key'      => 'TSET-EDIT-01',
            'template_set_key' => 'TSET-EDIT-01',
            'side'             => 'front',
            'sheet_no'         => 1,
            'sheet_count'      => 1,
            'resolution_w'     => 800,
            'resolution_h'     => 600,
            'filesize'         => 10000,
        ]);

        $this->refOcr = ReferenceOcrResult::create([
            'reference_id'       => $this->reference->id,
            'user_id'            => $this->admin->id,
            'original_filename'  => 'edit-ref-front-1.png',
            'engine'             => 'rapidocr',
            'cleaned_text'       => "100% COTON\nMADE IN INDONES1A",
            'cleaned_text_front' => "100% COTON\nMADE IN INDONES1A",
            'lines'              => ['100% COTON', 'MADE IN INDONES1A'],
            'lines_front'        => ['100% COTON', 'MADE IN INDONES1A'],
            'status'             => 'success',
        ]);
    }

    public function test_operator_and_admin_can_edit_and_revert_reference_ocr_with_original_snapshot_and_editor_name()
    {
        // Operator melakukan edit pertama
        $resp1 = $this->actingAs($this->operator, 'sanctum')
            ->patchJson('/api/references/' . $this->reference->id . '/ocr-text', [
                'side'                 => 'front',
                'slot'                 => 1,
                'text'                 => "100% COTTON\nMADE IN INDONES1A",
                'note'                 => 'Perbaiki typo COTON',
                'suggestions_accepted' => [['original' => 'COTON', 'accepted' => 'COTTON']],
            ])
            ->assertStatus(200);

        $resp1->assertJsonPath('data.cleaned_text', "100% COTTON\nMADE IN INDONES1A");
        $resp1->assertJsonPath('data.cleaned_text_original', "100% COTON\nMADE IN INDONES1A");
        $resp1->assertJsonPath('data.edited_by_name', 'Operator Budi');
        $resp1->assertJsonPath('data.edit_count', 1);

        // Edit kedua oleh Admin — *_original TIDAK boleh tertimpa oleh hasil edit pertama
        $resp2 = $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/references/' . $this->reference->id . '/ocr-text', [
                'side' => 'front',
                'slot' => 1,
                'text' => "100% COTTON\nMADE IN INDONESIA",
                'note' => 'Rapikan INDONESIA',
            ])
            ->assertStatus(200);

        $resp2->assertJsonPath('data.cleaned_text', "100% COTTON\nMADE IN INDONESIA");
        $resp2->assertJsonPath('data.cleaned_text_original', "100% COTON\nMADE IN INDONES1A");
        $resp2->assertJsonPath('data.edited_by_name', 'Admin Andi');
        $resp2->assertJsonPath('data.edit_count', 2);

        // Cek riwayat log memuat nama & NIK kedua pengedit
        $logsResp = $this->actingAs($this->operator, 'sanctum')
            ->getJson('/api/ocr-text-edits?target_type=reference_ocr_result&target_id=' . $this->refOcr->id)
            ->assertStatus(200);

        $this->assertCount(2, $logsResp->json('data'));
        $logsResp->assertJsonPath('data.0.editor_name', 'Admin Andi');
        $logsResp->assertJsonPath('data.0.editor_nik', '000000409');
        $logsResp->assertJsonPath('data.1.editor_name', 'Operator Budi');

        // Revert kembali ke teks asli model
        $revResp = $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/references/' . $this->reference->id . '/ocr-text/revert')
            ->assertStatus(200);

        $revResp->assertJsonPath('data.cleaned_text', "100% COTON\nMADE IN INDONES1A");
        $revResp->assertJsonPath('data.edited_by_name', 'Operator Budi');
        $this->assertDatabaseHas('ocr_text_edit_logs', [
            'target_type' => 'reference_ocr_result',
            'target_id'   => $this->refOcr->id,
            'action'      => 'revert',
            'editor_name' => 'Operator Budi',
        ]);
    }

    public function test_reference_edit_respects_recently_used_guard_unless_forced()
    {
        CheckingSession::create([
            'user_id'         => $this->operator->id,
            'reference_id'    => $this->reference->id,
            'batch_code'      => 'CHK-RECENT-GUARD',
            'sheet_no'        => 1,
            'sheet_count'     => 1,
            'template_id'     => 'AUTO',
            'template_name'   => 'Edit Ref Test',
            'template_width'  => 10,
            'template_height' => 20,
            'total_slots'     => 1,
            'status'          => 'completed',
        ]);

        $this->actingAs($this->operator, 'sanctum')
            ->patchJson('/api/references/' . $this->reference->id . '/ocr-text', [
                'text' => '100% COTTON',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'recently_used');

        $this->actingAs($this->operator, 'sanctum')
            ->patchJson('/api/references/' . $this->reference->id . '/ocr-text?force=1', [
                'text' => '100% COTTON',
            ])
            ->assertStatus(200);
    }

    public function test_check_edit_allowed_only_on_pass_records_editor_name_and_blocks_fail_or_foreign_operator()
    {
        $session = CheckingSession::create([
            'user_id'         => $this->operator->id,
            'reference_id'    => $this->reference->id,
            'batch_code'      => 'CHK-EDIT-CHECK-01',
            'sheet_no'        => 1,
            'sheet_count'     => 1,
            'template_id'     => 'AUTO',
            'template_name'   => 'Edit Ref Test',
            'template_width'  => 10,
            'template_height' => 20,
            'total_slots'     => 2,
            'status'          => 'completed',
            'compare_status'  => 'partial',
        ]);

        $passCap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->operator->id,
            'reference_id'        => $this->reference->id,
            'slot_number'         => 1,
            'image_path'          => 'check-captures/check-failed/20261218/1/slot1.png',
            'filename_original'   => 'slot1.png',
            'filename_stored'     => 'slot1.png',
            'resolution_w'        => 800,
            'resolution_h'        => 600,
            'filesize'            => 10000,
            'mime_type'           => 'image/png',
            'status'              => 'processed',
            'cleaned_text'        => '100% COTTON MADE IN INDONES1A',
            'compare_verdict'     => 'PASS',
            'compare_score'       => 0.94,
        ]);

        $failCap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->operator->id,
            'reference_id'        => $this->reference->id,
            'slot_number'         => 2,
            'image_path'          => 'check-captures/check-failed/20261218/1/slot2.png',
            'filename_original'   => 'slot2.png',
            'filename_stored'     => 'slot2.png',
            'resolution_w'        => 800,
            'resolution_h'        => 600,
            'filesize'            => 10000,
            'mime_type'           => 'image/png',
            'status'              => 'processed',
            'cleaned_text'        => 'WRONG LABEL TEXT',
            'compare_verdict'     => 'FAIL',
            'compare_score'       => 0.41,
        ]);

        Cache::put('check:ocr:result:CHK-EDIT-CHECK-01:1', [
            'cleaned_text' => '100% COTTON MADE IN INDONES1A',
            'similarity'   => ['verdict' => 'PASS', 'score' => 0.94],
        ], 300);

        // Slot FAIL tidak boleh dikoreksi!
        $this->actingAs($this->operator, 'sanctum')
            ->patchJson('/api/check/captures/' . $failCap->id . '/text', [
                'text' => '100% COTTON',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'edit_only_allowed_on_pass');

        // Operator lain tidak boleh mengedit sesi milik Operator Budi
        $this->actingAs($this->otherOperator, 'sanctum')
            ->patchJson('/api/check/captures/' . $passCap->id . '/text', [
                'text' => '100% COTTON MADE IN INDONESIA',
            ])
            ->assertStatus(403);

        // Operator pemilik mengoreksi slot PASS
        $editResp = $this->actingAs($this->operator, 'sanctum')
            ->patchJson('/api/check/captures/' . $passCap->id . '/text', [
                'text' => '100% COTTON MADE IN INDONESIA',
                'note' => 'Rapikan INDONES1A ke INDONESIA',
            ])
            ->assertStatus(200);

        $editResp->assertJsonPath('data.cleaned_text', '100% COTTON MADE IN INDONESIA');
        $editResp->assertJsonPath('data.cleaned_text_original', '100% COTTON MADE IN INDONES1A');
        $editResp->assertJsonPath('data.manual_corrected', true);
        $editResp->assertJsonPath('data.text_edited_by_name', 'Operator Budi');

        // Master Reference tidak boleh ikut berubah (Rule #4)
        $this->refOcr->refresh();
        $this->assertSame("100% COTON\nMADE IN INDONES1A", $this->refOcr->cleaned_text);

        // Filter manual_corrected=1 di daftar sesi
        $listResp = $this->actingAs($this->operator, 'sanctum')
            ->getJson('/api/check/sessions?manual_corrected=1&q=CHK-EDIT-CHECK-01')
            ->assertStatus(200);

        $this->assertCount(1, $listResp->json('data'));
        $listResp->assertJsonPath('data.0.slot_summary.manual_corrected_count', 1);

        // Admin dapat revert koreksi pada sesi tersebut
        $revertResp = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/check/captures/' . $passCap->id . '/text/revert')
            ->assertStatus(200);

        $revertResp->assertJsonPath('data.cleaned_text', '100% COTTON MADE IN INDONES1A');
        $revertResp->assertJsonPath('data.manual_corrected', false);
        $revertResp->assertJsonPath('data.text_edited_by_name', 'Admin Andi');

        $this->assertSame(2, OcrTextEditLog::where('target_type', 'check_capture')->where('target_id', $passCap->id)->count());
    }

    public function test_suggest_corrections_forwards_vocab_only_in_reference_mode_and_handles_offline(): void
    {
        $mock = $this->createMock(\App\Services\TypoSuggestClient::class);
        $calls = [];
        $mock->expects($this->exactly(2))
            ->method('suggest')
            ->willReturnCallback(function (string $text, string $mode, ?array $lineScores, ?array $scripts, ?array $extraVocab) use (&$calls) {
                $calls[] = compact('text', 'mode', 'lineScores', 'scripts', 'extraVocab');
                return [
                    'unavailable' => false,
                    'data'        => [
                        'suggestions' => [
                            [
                                'line_index' => 0,
                                'original'   => 'COTON',
                                'span'       => [5, 10],
                                'candidates' => ['COTTON'],
                                'reason'     => 'edit_distance',
                            ],
                        ],
                        'flags'       => [],
                        'mode'        => $mode,
                    ],
                ];
            });
        $this->app->instance(\App\Services\TypoSuggestClient::class, $mock);

        // Mode reference boleh meneruskan extra_vocab dari katalog Reference
        $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/ocr/suggest-corrections', [
                'text'        => '100% COTON',
                'mode'        => 'reference',
                'line_scores' => [0.85],
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('unavailable', false)
            ->assertJsonPath('data.suggestions.0.candidates.0', 'COTTON');

        // Mode check WAJIB mengirim extra_vocab kosong agar Reference tidak bocor ke Check
        $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/ocr/suggest-corrections', [
                'text' => '100% COTON',
                'mode' => 'check',
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.mode', 'check');

        $this->assertSame('reference', $calls[0]['mode']);
        $this->assertNotEmpty($calls[0]['extraVocab']);
        $this->assertSame('check', $calls[1]['mode']);
        $this->assertSame([], $calls[1]['extraVocab']);

        // Fallback aman saat FastAPI offline (unavailable: true, tetap HTTP 200)
        $offlineMock = $this->createMock(\App\Services\TypoSuggestClient::class);
        $offlineMock->expects($this->once())
            ->method('suggest')
            ->willReturn([
                'unavailable' => true,
                'data'        => [
                    'suggestions' => [],
                    'flags'       => [],
                    'mode'        => 'reference',
                ],
            ]);
        $this->app->instance(\App\Services\TypoSuggestClient::class, $offlineMock);

        $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/ocr/suggest-corrections', [
                'text' => '100% COTON',
                'mode' => 'reference',
            ])
            ->assertStatus(200)
            ->assertJsonPath('unavailable', true)
            ->assertJsonPath('data.suggestions', []);
    }

    public function test_check_recompare_preview_updates_score_and_blocks_drop_to_fail(): void
    {
        $session = CheckingSession::create([
            'user_id'        => $this->operator->id,
            'reference_id'   => $this->reference->id,
            'batch_code'      => 'CHK-RECOMPARE-01',
            'template_id'     => 'AUTO',
            'template_name'   => 'Edit Ref Test',
            'template_width'  => 10,
            'template_height' => 20,
            'total_slots'     => 1,
            'status'          => 'completed',
            'compare_status' => 'match',
        ]);

        $passCap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->operator->id,
            'reference_id'        => $this->reference->id,
            'slot_number'         => 1,
            'image_path'          => 'check-pass/20261218/1/slot1.png',
            'filename_original'   => 'slot1.png',
            'filename_stored'     => 'slot1.png',
            'resolution_w'        => 800,
            'resolution_h'        => 600,
            'filesize'            => 10000,
            'mime_type'           => 'image/png',
            'status'              => 'processed',
            'cleaned_text'        => "100% COTON\nMADE IN INDONES1A",
            'compare_verdict'     => 'PASS',
            'compare_score'       => 0.91,
        ]);

        $mock = $this->createMock(\App\Services\CheckOcrClient::class);
        $mock->method('recompareText')
            ->willReturnCallback(function (string $refText, string $correctedText) {
                if (str_contains($correctedText, 'TOTALLY WRONG')) {
                    return [
                        'success'     => true,
                        'unavailable' => false,
                        'similarity'  => [
                            'verdict'      => 'FAIL',
                            'score'        => 0.42,
                            'diff_details' => [],
                        ],
                    ];
                }
                return [
                    'success'     => true,
                    'unavailable' => false,
                    'similarity'  => [
                        'verdict'      => 'PASS',
                        'score'        => 0.98,
                        'diff_details' => [],
                    ],
                ];
            });
        $this->app->instance(\App\Services\CheckOcrClient::class, $mock);

        // 1. Pratinjau Hitung ulang yang turun ke FAIL memberi would_fail=true
        $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/check/captures/' . $passCap->id . '/recompare-preview', [
                'text' => 'TOTALLY WRONG LABEL',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.would_fail', true)
            ->assertJsonPath('data.verdict', 'FAIL');

        // 2. Menyimpan koreksi yang menjatuhkan skor ke FAIL ditolak 422!
        $this->actingAs($this->operator, 'sanctum')
            ->patchJson('/api/check/captures/' . $passCap->id . '/text', [
                'text' => 'TOTALLY WRONG LABEL',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'recompare_would_fail');

        $passCap->refresh();
        $this->assertFalse((bool) $passCap->manual_corrected);
        $this->assertSame(0.91, $passCap->compare_score);

        // 3. Menyimpan koreksi valid (PASS) memperbarui skor ke 0.98 dan mencatat skor asli 0.91
        $okResp = $this->actingAs($this->operator, 'sanctum')
            ->patchJson('/api/check/captures/' . $passCap->id . '/text', [
                'text' => "100% COTTON\nMADE IN INDONESIA",
                'note' => 'Perbaiki COTON dan INDONES1A',
            ])
            ->assertStatus(200);

        $okResp->assertJsonPath('data.compare_score', 0.98);
        $okResp->assertJsonPath('data.compare_score_original', 0.91);
        $okResp->assertJsonPath('data.text_edited_by_name', 'Operator Budi');

        $log = OcrTextEditLog::where('target_type', 'check_capture')
            ->where('target_id', $passCap->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame(0.91, (float) $log->score_before);
        $this->assertSame(0.98, (float) $log->score_after);
    }
}
