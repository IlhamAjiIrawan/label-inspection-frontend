<?php

namespace Tests\Feature;

use App\Jobs\ProcessCheckExternalForwardJob;
use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\ManualReference;
use App\Models\ManualReferenceSheet;
use App\Models\User;
use App\Services\CheckOcrClient;
use App\Services\CheckOcrSyncService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManualReferenceApiTest extends TestCase
{
    use DatabaseTransactions;

    private function createUser(string $role = 'operator'): User
    {
        return User::create([
            'name'      => ucfirst($role) . ' Manual Test',
            'username'  => 'mref_' . $role . '_' . uniqid(),
            'email'     => 'mref_' . $role . '_' . uniqid() . '@example.com',
            'nik'       => str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
            'role'      => $role,
            'is_active' => true,
            'password'  => bcrypt('secret123'),
        ]);
    }

    public function test_operator_and_admin_can_crud_manual_references_multi_sheet()
    {
        $operator = $this->createUser('operator');
        $admin = $this->createUser('admin');

        Sanctum::actingAs($operator);

        // 1. Create 2-sheet manual reference (with whitespace, bold, & ISO symbols)
        $createRes = $this->postJson('/api/manual-references', [
            'name'        => 'Style Manual Multi 2026',
            'description' => 'Ground truth 2 lembar',
            'sheet_count' => 2,
            'sheets'      => [
                [
                    'sheet_no'     => 1,
                    'front1_text'  => "  100%   COTTON \r\n\r\nMADE IN INDONESIA\u{200B} ",
                    'front2_text'  => 'SIZE L',
                    'back1_text'   => 'MACHINE WASH COLD',
                    'back2_text'   => 'NONE',
                    'front1_bold'  => ["  100%   COTTON\u{200B} ", ''],
                    'back1_icons'  => ['Machine Wash Cold Delicate', 'Do Not Bleach'],
                    'front1_icons' => [],
                ],
                [
                    'sheet_no'    => 2,
                    'front1_text' => 'SHEET 2 FRONT',
                    'front2_text' => '',
                    'back1_text'  => '',
                    'back2_text'  => '',
                ],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Style Manual Multi 2026')
            ->assertJsonPath('data.sheet_count', 2)
            ->assertJsonPath('data.sheets.0.front1_text', "100% COTTON\nMADE IN INDONESIA")
            ->assertJsonPath('data.sheets.0.back2_text', 'none')
            ->assertJsonPath('data.sheets.0.front1_bold', ['100% COTTON'])
            ->assertJsonPath('data.sheets.0.front1_icons', [])
            ->assertJsonPath('data.sheets.0.back1_icons', ['Machine Wash Cold Delicate', 'Do Not Bleach'])
            ->assertJsonPath('data.sheets.0.back2_icons', null);

        $id = $createRes->json('data.id');

        // 2. Index with search
        $indexRes = $this->getJson('/api/manual-references?q=Style+Manual+Multi');
        $indexRes->assertStatus(200)
            ->assertJsonPath('success', true);
        $ids = collect($indexRes->json('data'))->pluck('id')->all();
        $this->assertContains($id, $ids);

        // 3. Reject completely empty sheet
        $emptyRes = $this->postJson('/api/manual-references', [
            'name'        => 'Invalid Empty Sheet',
            'sheet_count' => 1,
            'sheets'      => [
                [
                    'sheet_no'    => 1,
                    'front1_text' => '   ',
                    'front2_text' => '',
                    'back1_text'  => null,
                    'back2_text'  => '',
                ],
            ],
        ]);
        $emptyRes->assertStatus(422);

        // 4. Admin can update and shrink sheet_count from 2 to 1
        Sanctum::actingAs($admin);
        $updateRes = $this->putJson('/api/manual-references/' . $id, [
            'name'        => 'Style Manual Edited',
            'description' => 'Updated to 1 sheet',
            'sheet_count' => 1,
            'sheets'      => [
                [
                    'sheet_no'    => 1,
                    'front1_text' => 'UPDATED FRONT 1',
                    'front2_text' => 'UPDATED FRONT 2',
                    'back1_text'  => 'UPDATED BACK 1',
                    'back2_text'  => 'UPDATED BACK 2',
                ],
            ],
        ]);
        $updateRes->assertStatus(200)
            ->assertJsonPath('data.name', 'Style Manual Edited')
            ->assertJsonPath('data.sheet_count', 1);
        $this->assertCount(1, $updateRes->json('data.sheets'));
        $this->assertSame(1, ManualReferenceSheet::where('manual_reference_id', $id)->count());

        // 5. Delete
        $delRes = $this->deleteJson('/api/manual-references/' . $id);
        $delRes->assertStatus(200)->assertJsonPath('success', true);
        $this->assertNull(ManualReference::find($id));
    }

    public function test_store_batch_with_manual_reference_and_upload_source()
    {
        Queue::fake();

        $operator = $this->createUser('operator');
        Sanctum::actingAs($operator);

        $manualRef = ManualReference::create([
            'user_id'     => $operator->id,
            'name'        => 'Adidas Test Upload Ground Truth',
            'sheet_count' => 1,
        ]);
        ManualReferenceSheet::create([
            'manual_reference_id' => $manualRef->id,
            'sheet_no'            => 1,
            'front1_text'         => "IMPORTADO POR:\nMX: Adidas",
            'front2_text'         => 'CAZADORA',
            'back1_text'          => 'MACHINE WASH COLD',
            'back2_text'          => 'SECADO EN SECADORA',
        ]);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        // Reject sending both reference_id and manual_reference_id
        $bothRes = $this->post('/api/check/captures', [
            'reference_id'        => 1,
            'manual_reference_id' => $manualRef->id,
            'images'              => [UploadedFile::fake()->createWithContent('f1.png', $pngBytes)],
        ], ['Accept' => 'application/json']);
        $bothRes->assertStatus(422);

        $storedPaths = [];
        try {
            // Store 4-slot manual upload batch
            $res = $this->post('/api/check/captures', [
                'manual_reference_id' => $manualRef->id,
                'input_source'        => 'upload',
                'sheet_no'            => 1,
                'sheet_count'         => 1,
                'slot_numbers'        => [1, 2, 3, 4],
                'filenames'           => ['front1.png', 'front2.png', 'back1.png', 'back2.png'],
                'images'              => [
                    UploadedFile::fake()->createWithContent('front1.png', $pngBytes),
                    UploadedFile::fake()->createWithContent('front2.png', $pngBytes),
                    UploadedFile::fake()->createWithContent('back1.png', $pngBytes),
                    UploadedFile::fake()->createWithContent('back2.png', $pngBytes),
                ],
            ], ['Accept' => 'application/json']);

            $res->assertStatus(201)
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.session.is_manual_test', true)
                ->assertJsonPath('data.session.input_source', 'upload')
                ->assertJsonPath('data.session.manual_reference_id', $manualRef->id)
                ->assertJsonPath('data.session.reference_id', null)
                ->assertJsonPath('data.session.template_id', 'MAN')
                ->assertJsonPath('data.session.match_mode', 'manual_reference')
                ->assertJsonPath('data.captures.0.is_manual_test', true)
                ->assertJsonPath('data.captures.0.manual_reference_id', $manualRef->id)
                ->assertJsonPath('data.captures.0.input_source', 'upload');

            foreach ((array) $res->json('data.captures') as $capArr) {
                if (!empty($capArr['image_path'])) {
                    $storedPaths[] = $capArr['image_path'];
                }
            }

            Queue::assertPushed(ProcessCheckExternalForwardJob::class);

            $sessionId = $res->json('data.session.id');
            $session = CheckingSession::find($sessionId);
            $dbCaptures = CheckCapture::where('checking_session_id', $sessionId)->get();
            $this->assertCount(4, $dbCaptures);
            foreach ($dbCaptures as $dbCap) {
                $this->assertTrue($dbCap->is_manual_test);
                $this->assertSame($manualRef->id, $dbCap->manual_reference_id);
                $this->assertSame('upload', $dbCap->input_source);
            }

            // Verify CheckOcrClient::resolveReferenceTextForSlot resolves each manual slot (normalized single-line for FastAPI diff parity)
            $this->assertSame('IMPORTADO POR: MX: Adidas', CheckOcrClient::resolveReferenceTextForSlot($session, 1));
            $this->assertSame('CAZADORA', CheckOcrClient::resolveReferenceTextForSlot($session, 2));
            $this->assertSame('MACHINE WASH COLD', CheckOcrClient::resolveReferenceTextForSlot($session, 3));
            $this->assertSame('SECADO EN SECADORA', CheckOcrClient::resolveReferenceTextForSlot($session, 4));

            // Verify show() returns manual_reference payload
            $showRes = $this->getJson('/api/check/sessions/' . $sessionId);
            $showRes->assertStatus(200)
                ->assertJsonPath('data.session.is_manual_test', true)
                ->assertJsonPath('data.manual_reference.id', $manualRef->id)
                ->assertJsonPath('data.manual_reference.sheets.0.front2_text', 'CAZADORA');
        } finally {
            foreach ($storedPaths as $p) {
                Storage::disk('local')->delete($p);
            }
        }
    }

    public function test_dashboard_stats_and_session_logs_isolate_manual_tests()
    {
        $operator = $this->createUser('operator');
        Sanctum::actingAs($operator);

        $manualRef = ManualReference::create([
            'user_id'     => $operator->id,
            'name'        => 'Preset Isolasi Dashboard',
            'sheet_count' => 1,
        ]);

        // 1 production session (PASS)
        $prodSession = CheckingSession::create([
            'user_id'         => $operator->id,
            'reference_id'    => null,
            'is_manual_test'  => false,
            'input_source'    => 'camera',
            'batch_code'      => 'CHK-PROD-' . uniqid(),
            'template_id'     => 'AUTO',
            'template_name'   => 'Prod Label',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 4,
            'status'          => 'completed',
            'compare_status'  => 'match',
        ]);

        // 2 manual test sessions (FAIL & PASS)
        $manualFail = CheckingSession::create([
            'user_id'             => $operator->id,
            'reference_id'        => null,
            'manual_reference_id' => $manualRef->id,
            'is_manual_test'      => true,
            'input_source'        => 'upload',
            'batch_code'          => 'CHK-MANF-' . uniqid(),
            'template_id'         => 'MAN',
            'template_name'       => 'Preset Isolasi Dashboard',
            'template_width'      => 160,
            'template_height'     => 35,
            'total_slots'         => 4,
            'status'              => 'completed',
            'compare_status'      => 'mismatch',
        ]);
        CheckCapture::create([
            'checking_session_id' => $manualFail->id,
            'user_id'             => $operator->id,
            'reference_id'        => null,
            'slot_number'         => 1,
            'image_path'          => 'check-captures/test.png',
            'filename_original'   => 'test.png',
            'filename_stored'     => 'test.png',
            'resolution_w'        => 100,
            'resolution_h'        => 100,
            'filesize'            => 1024,
            'mime_type'           => 'image/png',
            'status'              => 'failed',
            'compare_verdict'     => 'FAIL',
            'compare_score'       => 0.52,
        ]);

        // Dashboard stats must only count the 1 production session
        $dashRes = $this->getJson('/api/dashboard/stats');
        $dashRes->assertStatus(200)
            ->assertJsonPath('data.today_stats.total', 1)
            ->assertJsonPath('data.today_stats.pass', 1)
            ->assertJsonPath('data.today_stats.fail', 0);

        $recentIds = collect($dashRes->json('data.recent_sessions'))->pluck('id')->all();
        $this->assertContains($prodSession->id, $recentIds);
        $this->assertNotContains($manualFail->id, $recentIds);

        // /api/check/sessions default (production) excludes manualFail
        $prodList = $this->getJson('/api/check/sessions');
        $prodList->assertStatus(200);
        $prodIds = collect($prodList->json('data'))->pluck('id')->all();
        $this->assertContains($prodSession->id, $prodIds);
        $this->assertNotContains($manualFail->id, $prodIds);

        // /api/check/sessions?test_mode=manual returns only manual tests
        $manualList = $this->getJson('/api/check/sessions?test_mode=manual');
        $manualList->assertStatus(200);
        $manualIds = collect($manualList->json('data'))->pluck('id')->all();
        $this->assertContains($manualFail->id, $manualIds);
        $this->assertNotContains($prodSession->id, $manualIds);
        $this->assertSame('Preset Isolasi Dashboard', $manualList->json('data.0.manual_reference_name'));
        $this->assertSame('upload', $manualList->json('data.0.input_source'));
        $this->assertTrue($manualList->json('data.0.is_manual_test'));

        // /api/check/sessions?test_mode=all returns both
        $allList = $this->getJson('/api/check/sessions?test_mode=all');
        $allList->assertStatus(200);
        $allIds = collect($allList->json('data'))->pluck('id')->all();
        $this->assertContains($prodSession->id, $allIds);
        $this->assertContains($manualFail->id, $allIds);
    }

    public function test_persist_batch_summary_fallback_counts_pass_captures_when_summary_is_empty()
    {
        $operator = $this->createUser('operator');

        $manualRef = ManualReference::create([
            'user_id'     => $operator->id,
            'name'        => 'Preset Fallback Compare',
            'sheet_count' => 1,
        ]);

        $session = CheckingSession::create([
            'user_id'             => $operator->id,
            'reference_id'        => null,
            'manual_reference_id' => $manualRef->id,
            'is_manual_test'      => true,
            'input_source'        => 'camera',
            'batch_code'          => 'CHK-FALLBACK-' . uniqid(),
            'template_id'         => 'MAN',
            'template_name'       => 'Preset Fallback Compare',
            'template_width'      => 160,
            'template_height'     => 35,
            'total_slots'         => 4,
            'status'              => 'processing',
        ]);

        for ($slot = 1; $slot <= 4; $slot++) {
            CheckCapture::create([
                'checking_session_id' => $session->id,
                'user_id'             => $operator->id,
                'reference_id'        => null,
                'manual_reference_id' => $manualRef->id,
                'is_manual_test'      => true,
                'input_source'        => 'camera',
                'slot_number'         => $slot,
                'image_path'          => "check-captures/slot-{$slot}.png",
                'filename_original'   => "slot-{$slot}.png",
                'filename_stored'     => "slot-{$slot}.png",
                'resolution_w'        => 100,
                'resolution_h'        => 100,
                'filesize'            => 512,
                'mime_type'           => 'image/png',
                'status'              => 'completed',
                'compare_verdict'     => 'PASS',
                'compare_score'       => 0.99,
            ]);
        }

        CheckOcrSyncService::persistBatchSummary($session, [
            'completed_count' => 4,
            'failed_count'    => 0,
            'summary'         => [
                'combined_verdict' => 'NONE',
                'compare'          => [
                    'combined_pass_count' => 0,
                    'combined_fail_count' => 0,
                    'combined_skip_count' => 0,
                ],
            ],
        ]);

        $fresh = $session->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertSame('match', $fresh->compare_status);
        $this->assertSame(4, $fresh->compare_summary['match'] ?? null);
        $this->assertSame(0, $fresh->compare_summary['mismatch'] ?? null);
        $this->assertSame(4, $fresh->compare_summary['total'] ?? null);
    }

    public function test_split_preview_accepts_manual_reference_template_name_over_50_chars()
    {
        $operator = $this->createUser('operator');
        Sanctum::actingAs($operator);

        $manualRef = ManualReference::create([
            'user_id'     => $operator->id,
            'name'        => 'Adidas Cazadora Size XS (1/2) — Ground Truth Manual',
            'sheet_count' => 1,
        ]);

        // Pastikan request lolos validasi (tidak 422) meski FastAPI test URL dimock unreachable (502)
        config(['services.test_signal.base_url' => 'http://127.0.0.1:59999/api/test/status']);
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $res = $this->post('/api/check/split-preview', [
            'image'               => UploadedFile::fake()->createWithContent('front1.png', $pngBytes),
            'check_session_code'  => 'CHK-TESTXS-' . uniqid(),
            'sheet_no'            => 1,
            'side'                => 'front',
            'label_slot'          => 1,
            'template_id'         => 'MAN',
            'template_name'       => 'Adidas Cazadora Size XS (1/2) — Ground Truth Manual',
            'template_width'      => 160,
            'template_height'     => 35,
            'filename'            => 'check-man-xs-front-1.png',
            'resolution_w'        => 100,
            'resolution_h'        => 100,
            'filesize'            => strlen($pngBytes),
            'manual_reference_id' => $manualRef->id,
        ], ['Accept' => 'application/json']);

        $this->assertNotSame(422, $res->status());
        $res->assertStatus(502);
    }
}
