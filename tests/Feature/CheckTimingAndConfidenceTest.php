<?php

namespace Tests\Feature;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\CheckOcrResult;
use App\Models\Reference;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CheckTimingAndConfidenceTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;
    protected $reference;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::firstOrCreate(
            ['nik' => '000000305'],
            [
                'name'      => 'Timing Operator',
                'username'  => 'timing_operator',
                'email'     => 'timing_op@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );

        $this->reference = Reference::create([
            'user_id'          => $this->user->id,
            'template_id'      => 'AUTO',
            'template_name'    => 'Timing Ref',
            'name'             => 'Timing Ref',
            'template_width'   => 10,
            'template_height'  => 20,
            'image_path'       => 'reference/20261217/1/timing-ref.jpg',
            'filename'         => 'timing-ref.png',
            'session_key'      => 'TSET-TIMING-01',
            'template_set_key' => 'TSET-TIMING-01',
            'side'             => 'front',
            'sheet_no'         => 1,
            'sheet_count'      => 1,
            'resolution_w'     => 800,
            'resolution_h'     => 600,
            'filesize'         => 12000,
        ]);
    }

    private function callbackKey(): string
    {
        return config('services.ocr.callback_api_key')
            ?: env('OCR_CALLBACK_API_KEY')
            ?: env('LARAVEL_API_KEY')
            ?: 'tekbHauFbqlRql4wT06Y2GLxr87m1ybu';
    }

    public function test_check_callbacks_persist_slot_and_batch_timing_and_ocr_confidence()
    {
        $batchCode = 'CHK-TIMING-TEST-01';
        $session = CheckingSession::create([
            'user_id'                    => $this->user->id,
            'reference_id'               => $this->reference->id,
            'batch_code'                 => $batchCode,
            'sheet_no'                   => 1,
            'sheet_count'                => 1,
            'template_id'                => 'AUTO',
            'template_name'              => 'Timing Ref',
            'template_width'             => 10,
            'template_height'            => 20,
            'total_slots'                => 2,
            'status'                     => 'pending',
            'split_preview_time_seconds' => 1.85,
            'client_elapsed_seconds'     => 4.92,
            'external_dispatched_at'     => now()->subSeconds(3),
        ]);

        $cap1 = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->user->id,
            'reference_id'        => $this->reference->id,
            'slot_number'         => 1,
            'image_path'          => 'check-captures/check-pending/20261217/1/slot1.png',
            'filename_original'   => 'slot1.png',
            'filename_stored'     => 'slot1.png',
            'resolution_w'        => 800,
            'resolution_h'        => 600,
            'filesize'            => 10000,
            'mime_type'           => 'image/png',
            'status'              => 'pending',
        ]);

        $cap2 = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->user->id,
            'reference_id'        => $this->reference->id,
            'slot_number'         => 2,
            'image_path'          => 'check-captures/check-pending/20261217/1/slot2.png',
            'filename_original'   => 'slot2.png',
            'filename_stored'     => 'slot2.png',
            'resolution_w'        => 800,
            'resolution_h'        => 600,
            'filesize'            => 10000,
            'mime_type'           => 'image/png',
            'status'              => 'pending',
        ]);

        $headers = ['X-API-Key' => $this->callbackKey()];

        $this->withHeaders($headers)->postJson('/api/check/ocr/callback', [
            'event'                   => 'slot_completed',
            'batch_code'              => $batchCode,
            'slot'                    => 1,
            'filename'                => 'slot1.png',
            'cleaned_text'            => '100% COTTON',
            'lines'                   => ['100% COTTON'],
            'is_empty'                => false,
            'status'                  => 'success',
            'engine'                  => 'rapidocr',
            'det_model'               => 'PP-OCRv6_det_medium',
            'rec_model'               => 'PP-OCRv5_rec_latin',
            'processing_time_seconds' => 1.234,
            'ocr_confidence'          => 0.9625,
            'timings'                 => ['decode_s' => 0.02, 'det_s' => 0.35, 'rec_s' => 0.72, 'total_s' => 1.234],
            'bold_lines'              => [['text' => '100% COTTON', 'is_bold' => true]],
            'icon_summary'            => [
                'icon_count'     => 2,
                'labels'         => ['Machine Wash Cold', 'Do Not Bleach'],
                'formatted_text' => '[Machine Wash Cold, Do Not Bleach]',
                'icons'          => [
                    ['code' => 'wash_30', 'label' => 'Machine Wash Cold', 'score' => 0.94, 'patch_b64' => 'BASE64_HUGE_BLOB'],
                    ['code' => 'no_bleach', 'label' => 'Do Not Bleach', 'score' => 0.91, 'patch_b64' => 'BASE64_HUGE_BLOB_2'],
                ],
            ],
            'visual_checks'           => [
                'bold_match'        => true,
                'bold_diffs'        => [],
                'icon_match'        => true,
                'icon_score'        => 0.925,
                'icon_count_ref'    => 2,
                'icon_count_check'  => 2,
                'icon_labels_ref'   => '[Machine Wash Cold, Do Not Bleach]',
                'icon_labels_check' => '[Machine Wash Cold, Do Not Bleach]',
            ],
            'similarity'              => [
                'verdict'        => 'PASS',
                'score'          => 0.98,
                'compare_engine' => 'rapidfuzz',
            ],
        ])->assertStatus(200);

        $this->withHeaders($headers)->postJson('/api/check/ocr/callback', [
            'event'                   => 'slot_completed',
            'batch_code'              => $batchCode,
            'slot'                    => 2,
            'filename'                => 'slot2.png',
            'cleaned_text'            => 'MADE IN INDONESIA',
            'lines'                   => ['MADE IN INDONESIA'],
            'is_empty'                => false,
            'status'                  => 'success',
            'engine'                  => 'rapidocr',
            'processing_time_seconds' => 0.876,
            'ocr_confidence'          => 0.9225,
            'similarity'              => [
                'verdict'        => 'PASS',
                'score'          => 0.96,
                'compare_engine' => 'rapidfuzz',
            ],
        ])->assertStatus(200);

        $this->withHeaders($headers)->postJson('/api/check/ocr/callback', [
            'event'                         => 'batch_completed',
            'batch_code'                    => $batchCode,
            'overall_status'                => 'completed',
            'processing_time_total_seconds' => 2.115,
            'compare_summary'               => [
                'combined_pass_count' => 2,
                'combined_fail_count' => 0,
                'combined_skip_count' => 0,
                'combined_overall'    => 'PASS_ALL',
            ],
        ])->assertStatus(200);

        $cap1->refresh();
        $cap2->refresh();
        $session->refresh();

        $this->assertEqualsWithDelta(1.234, $cap1->processing_time_seconds, 0.001);
        $this->assertEqualsWithDelta(0.9625, $cap1->ocr_confidence, 0.0001);
        $this->assertSame(0.35, $cap1->ocr_timings_json['det_s']);
        $this->assertSame('[Machine Wash Cold, Do Not Bleach]', $cap1->icon_labels_text);
        $this->assertSame(2, $cap1->icon_count);
        $this->assertTrue($cap1->icon_match);
        $this->assertEqualsWithDelta(0.925, $cap1->icon_score, 0.0001);
        $this->assertArrayNotHasKey('patch_b64', $cap1->icon_summary_json['icons'][0]);
        $this->assertEqualsWithDelta(2.115, $session->processing_time_total_seconds, 0.001);

        // Clear cache to verify DB persistence is exposed by /sessions endpoints.
        Cache::forget('check:ocr:result:' . $batchCode . ':1');
        Cache::forget('check:ocr:result:' . $batchCode . ':2');
        Cache::forget('check:ocr:batch_summary:' . $batchCode);

        $showResp = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/check/sessions/' . $session->id)
            ->assertStatus(200);

        $showResp->assertJsonPath('data.session.processing_time_total_seconds', 2.115);
        $showResp->assertJsonPath('data.session.split_preview_time_seconds', 1.85);
        $showResp->assertJsonPath('data.session.client_elapsed_seconds', 4.92);
        $showResp->assertJsonPath('data.session.avg_ocr_confidence', 0.9425);
        $showResp->assertJsonPath('data.captures.0.processing_time_seconds', 1.234);
        $showResp->assertJsonPath('data.captures.0.ocr_confidence', 0.9625);
        $showResp->assertJsonPath('data.captures.0.icon_summary.formatted_text', '[Machine Wash Cold, Do Not Bleach]');
        $showResp->assertJsonPath('data.captures.0.visual_checks.icon_match', true);
        $showResp->assertJsonPath('data.captures.0.similarity.icon_match', true);

        $indexResp = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/check/sessions?q=' . $batchCode)
            ->assertStatus(200);

        $indexResp->assertJsonPath('data.0.processing_time_total_seconds', 2.115);
        $indexResp->assertJsonPath('data.0.slot_summary.avg_ocr_confidence', 0.9425);
    }

    public function test_split_preview_callback_persists_timing_and_ocr_confidence()
    {
        $row = CheckOcrResult::create([
            'user_id'            => $this->user->id,
            'check_session_code' => 'CHK-SPLIT-TIME-01',
            'sheet_no'           => 1,
            'side'               => 'front',
            'label_slot'         => 1,
            'client_filename'    => 'crop1.png',
            'saved_filename'     => 'saved_crop1_time.png',
            'status'             => 'pending',
        ]);

        $this->withHeaders(['X-API-Key' => $this->callbackKey()])
            ->postJson('/api/ocr/callback', [
                'filename'                => 'saved_crop1_time.png',
                'check_session_code'      => 'CHK-SPLIT-TIME-01',
                'sheet_no'                => 1,
                'label_slot'              => 1,
                'cleaned_text'            => '100% POLYESTER',
                'lines'                   => ['100% POLYESTER'],
                'status'                  => 'success',
                'is_empty'                => false,
                'engine'                  => 'rapidocr',
                'processing_time_seconds' => 0.945,
                'ocr_confidence'          => 0.9511,
                'bold_lines'              => [['text' => '100% POLYESTER', 'is_bold' => true]],
                'icon_summary'            => [
                    'icon_count'     => 1,
                    'labels'         => ['Cool Iron'],
                    'formatted_text' => '[Cool Iron]',
                    'icons'          => [['code' => 'cool_iron', 'label' => 'Cool Iron', 'patch_b64' => 'REMOVE_ME']],
                ],
            ])
            ->assertStatus(200);

        $row->refresh();
        $this->assertEqualsWithDelta(0.945, $row->processing_time_seconds, 0.001);
        $this->assertEqualsWithDelta(0.9511, $row->ocr_confidence, 0.0001);
        $this->assertSame('[Cool Iron]', $row->icon_labels_text);
        $this->assertSame(1, $row->icon_count);
        $this->assertArrayNotHasKey('patch_b64', $row->icon_summary_json['icons'][0]);

        Cache::forget('ocr:bold:saved_crop1_time.png');
        Cache::forget('ocr:icon:saved_crop1_time.png');

        $statusResp = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/check/split-ocr-status?filename=saved_crop1_time.png&wait=0')
            ->assertStatus(200);

        $statusResp->assertJsonPath('data.processing_time_seconds', 0.945);
        $statusResp->assertJsonPath('data.ocr_confidence', 0.9511);
        $statusResp->assertJsonPath('data.icon_summary.formatted_text', '[Cool Iron]');
        $statusResp->assertJsonPath('data.bold_lines.0.text', '100% POLYESTER');
    }
}
