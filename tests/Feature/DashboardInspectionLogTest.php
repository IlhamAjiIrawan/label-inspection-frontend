<?php

namespace Tests\Feature;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\Reference;
use App\Models\ReferenceOcrResult;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardInspectionLogTest extends TestCase
{
    use DatabaseTransactions;

    protected $operator;
    protected $otherOperator;
    protected $admin;
    protected $reference;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operator = User::firstOrCreate(
            ['nik' => '000000102'],
            [
                'name'      => 'Operator Log Test',
                'username'  => 'op_log_test',
                'email'     => 'op_log_test@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );

        $this->otherOperator = User::firstOrCreate(
            ['nik' => '000000103'],
            [
                'name'      => 'Other Operator Test',
                'username'  => 'op_other_test',
                'email'     => 'op_other_test@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );

        $this->admin = User::firstOrCreate(
            ['nik' => '000000101'],
            [
                'name'      => 'Admin Log Test',
                'username'  => 'admin_log_test',
                'email'     => 'admin_log_test@example.com',
                'role'      => 'admin',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );
        $this->admin->role = 'admin';
        $this->admin->is_active = true;
        $this->admin->save();

        $this->reference = Reference::create([
            'user_id'         => $this->operator->id,
            'template_id'     => 'AUTO',
            'template_name'   => 'Test Style Polo',
            'name'            => 'PO-TEST-9001',
            'template_width'  => 10,
            'template_height' => 20,
            'image_path'      => 'reference/20261215/1/test.jpg',
            'filename'        => 'ref-test-front-1.png',
            'session_key'     => 'sess-log-test-1',
            'side'            => 'front',
            'sheet_no'        => 1,
            'sheet_count'     => 1,
            'resolution_w'    => 800,
            'resolution_h'    => 600,
            'filesize'        => 12345,
        ]);

        ReferenceOcrResult::create([
            'reference_id'      => $this->reference->id,
            'user_id'           => $this->operator->id,
            'original_filename' => 'ref-test-front-1.png',
            'engine'            => 'paddle',
            'rec_model'         => 'PP-OCRv5_rec_mobile',
            'cleaned_text'      => "100% COTTON\nMADE IN INDONESIA",
            'status'            => 'success',
            'external_response' => [
                'bold_lines'   => [['text' => '100% COTTON', 'is_bold' => true]],
                'icon_summary' => ['icon_count' => 1, 'formatted_text' => '[Machine Wash Cold]'],
            ],
        ]);
    }

    public function test_sessions_index_supports_filters_and_role_scoping()
    {
        $passSess = CheckingSession::create([
            'user_id'         => $this->operator->id,
            'reference_id'    => $this->reference->id,
            'batch_code'      => 'CHK-TEST-PASS-01',
            'template_id'     => 'AUTO',
            'template_name'   => 'Test Style Polo',
            'template_width'  => 10,
            'template_height' => 20,
            'total_slots'     => 2,
            'status'          => 'completed',
            'compare_status'  => 'match',
        ]);

        CheckCapture::create([
            'checking_session_id' => $passSess->id,
            'user_id'             => $this->operator->id,
            'reference_id'        => $this->reference->id,
            'slot_number'         => 1,
            'image_path'          => 'check-captures/check-pass/20261215/1/s1.jpg',
            'filename_original'   => 's1.jpg',
            'filename_stored'     => 's1.jpg',
            'resolution_w'        => 100,
            'resolution_h'        => 100,
            'filesize'            => 1000,
            'mime_type'           => 'image/jpeg',
            'status'              => 'processed',
            'compare_verdict'     => 'PASS',
            'compare_score'       => 0.98,
        ]);

        $otherFailSess = CheckingSession::create([
            'user_id'         => $this->otherOperator->id,
            'reference_id'    => $this->reference->id,
            'batch_code'      => 'CHK-TEST-FAIL-99',
            'template_id'     => 'AUTO',
            'template_name'   => 'Test Style Polo',
            'template_width'  => 10,
            'template_height' => 20,
            'total_slots'     => 1,
            'status'          => 'completed',
            'compare_status'  => 'mismatch',
        ]);

        // Operator only sees their own sessions
        $opRes = $this->actingAs($this->operator, 'sanctum')
            ->getJson('/api/check/sessions?q=CHK-TEST');
        $opRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.batch_code', 'CHK-TEST-PASS-01')
            ->assertJsonPath('data.0.verdict', 'PASS')
            ->assertJsonPath('data.0.slot_summary.passed', 1);

        // Admin sees all users' sessions and can filter by verdict=FAIL
        $admRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/check/sessions?q=CHK-TEST&verdict=FAIL');
        $admRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $otherFailSess->id)
            ->assertJsonPath('data.0.verdict', 'FAIL')
            ->assertJsonPath('data.0.operator_name', 'Other Operator Test');
    }

    public function test_session_show_and_capture_image_access_and_db_similarity_fallback()
    {
        $imgPath = 'check-captures/check-failed/20261215/1/cap1.jpg';
        $sampleFile = public_path('images/logo1.png');

        $mockDisk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $mockDisk->shouldReceive('exists')->with($imgPath)->andReturn(true);
        $mockDisk->shouldReceive('path')->with($imgPath)->andReturn($sampleFile);
        $mockDisk->shouldReceive('get')->with($imgPath)->andReturn('fake-jpeg-bytes');

        Storage::shouldReceive('disk')->with(config('filesystems.captures_disk', 'captures'))->andReturn($mockDisk);

        $session = CheckingSession::create([
            'user_id'         => $this->operator->id,
            'reference_id'    => $this->reference->id,
            'batch_code'      => 'CHK-DETAIL-01',
            'template_id'     => 'AUTO',
            'template_name'   => 'Test Style Polo',
            'template_width'  => 10,
            'template_height' => 20,
            'total_slots'     => 2,
            'status'          => 'completed',
            'compare_status'  => 'mismatch',
        ]);

        $cap1 = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->operator->id,
            'reference_id'        => $this->reference->id,
            'slot_number'         => 1,
            'image_path'          => $imgPath,
            'filename_original'   => 'cap1.jpg',
            'filename_stored'     => 'cap1.jpg',
            'resolution_w'        => 100,
            'resolution_h'        => 100,
            'filesize'            => 1000,
            'mime_type'           => 'image/jpeg',
            'status'              => 'processed',
            'cleaned_text'        => '100% POLYESTER',
            'ocr_engine'          => 'paddle',
            'compare_engine'      => 'rapidfuzz',
            'compare_verdict'     => 'FAIL',
            'compare_score'       => 0.62,
            'compare_notes'       => 'Serat kain berbeda',
        ]);

        $capPurged = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->operator->id,
            'reference_id'        => $this->reference->id,
            'slot_number'         => 2,
            'image_path'          => null,
            'image_purged_at'     => now(),
            'filename_original'   => 'cap2.jpg',
            'filename_stored'     => 'cap2.jpg',
            'resolution_w'        => 100,
            'resolution_h'        => 100,
            'filesize'            => 1000,
            'mime_type'           => 'image/jpeg',
            'status'              => 'processed',
        ]);

        // Other operator cannot inspect this session or capture image
        $this->actingAs($this->otherOperator, 'sanctum')
            ->getJson('/api/check/sessions/' . $session->id)
            ->assertStatus(404);

        $this->actingAs($this->otherOperator, 'sanctum')
            ->get('/api/check/captures/' . $cap1->id . '/image')
            ->assertStatus(403);

        // Admin CAN inspect operator's session with DB similarity fallback & image_url
        $res = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/check/sessions/' . $session->id);
        $res->assertStatus(200)
            ->assertJsonPath('data.session.user.nik', '000000102')
            ->assertJsonPath('data.captures.0.image_url', '/api/check/captures/' . $cap1->id . '/image')
            ->assertJsonPath('data.captures.0.image_purged', false)
            ->assertJsonPath('data.captures.0.similarity.verdict', 'FAIL')
            ->assertJsonPath('data.captures.0.similarity.score', 0.62)
            ->assertJsonPath('data.captures.1.image_purged', true)
            ->assertJsonPath('data.captures.1.image_url', null);

        // Operator & Admin can fetch non-purged capture image, purged capture returns 404
        $this->actingAs($this->operator, 'sanctum')
            ->get('/api/check/captures/' . $cap1->id . '/image')
            ->assertStatus(200);

        $this->actingAs($this->operator, 'sanctum')
            ->get('/api/check/captures/' . $capPurged->id . '/image')
            ->assertStatus(404);
    }

    public function test_references_index_exposes_ocr_text_bold_and_icons_for_choose_inspector()
    {
        $res = $this->actingAs($this->operator, 'sanctum')
            ->getJson('/api/references?q=PO-TEST-9001');

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.ocr_result.cleaned_text', "100% COTTON\nMADE IN INDONESIA")
            ->assertJsonPath('data.0.ocr_result.engine', 'paddle')
            ->assertJsonPath('data.0.ocr_result.external_response.icon_summary.formatted_text', '[Machine Wash Cold]');
    }
}
