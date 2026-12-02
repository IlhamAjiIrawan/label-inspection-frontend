<?php

namespace Tests\Feature;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\Reference;
use App\Models\User;
use App\Services\CheckStoragePath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CheckStorageFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;
    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name'      => 'Operator Flow Test',
            'username'  => 'op_flow_' . uniqid(),
            'email'     => 'op_flow_' . uniqid() . '@example.com',
            'nik'       => '888888001',
            'role'      => 'operator',
            'is_active' => true,
            'password'  => bcrypt('secret'),
        ]);

        $this->admin = User::create([
            'name'      => 'Admin Flow Test',
            'username'  => 'adm_flow_' . uniqid(),
            'email'     => 'adm_flow_' . uniqid() . '@example.com',
            'nik'       => '888888002',
            'role'      => 'admin',
            'is_active' => true,
            'password'  => bcrypt('secret'),
        ]);
    }

    public function test_reference_store_batch_saves_to_new_structure()
    {
        // 1x1 png dummy
        $pngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $frontFile = UploadedFile::fake()->createWithContent('ref_front.png', base64_decode($pngBase64));
        $backFile  = UploadedFile::fake()->createWithContent('ref_back.png', base64_decode($pngBase64));

        $response = $this->actingAs($this->user)->postJson('/api/references/batch', [
            'template_id'         => 'TL',
            'template_name'       => 'Template TL Batch',
            'template_width'      => 100,
            'template_height'     => 100,
            'name'                => 'Label Acuan Batch Test',
            'filename_front'      => 'label-ref-tl-front.png',
            'filename_back'       => 'label-ref-tl-back.png',
            'resolution_w_front'  => 1920,
            'resolution_h_front'  => 1080,
            'filesize_front'      => 100,
            'resolution_w_back'   => 1920,
            'resolution_h_back'   => 1080,
            'filesize_back'       => 100,
            'image_front'         => $frontFile,
            'image_back'          => $backFile,
        ]);

        $response->assertStatus(201);
        $ids = $response->json('data.ids');
        $this->assertCount(2, $ids);

        $frontRef = Reference::find($ids[0]);
        $backRef  = Reference::find($ids[1]);

        $date = now()->format('Ymd');
        $this->assertStringStartsWith("reference/{$date}/{$frontRef->id}/", $frontRef->image_path);
        $this->assertStringStartsWith("reference/{$date}/{$backRef->id}/", $backRef->image_path);

        $this->assertTrue(Storage::disk('local')->exists($frontRef->image_path));
        $this->assertTrue(Storage::disk('local')->exists($backRef->image_path));

        // Cleanup
        Storage::disk('local')->delete($frontRef->image_path);
        Storage::disk('local')->delete($backRef->image_path);
    }

    public function test_check_batch_stores_as_pending_then_moves_to_pass_on_compare_callback()
    {
        $date = now()->format('Ymd');

        // Create reference
        $ref = Reference::create([
            'user_id'         => $this->user->id,
            'template_id'     => 'TL',
            'template_name'   => 'Template TL Check',
            'name'            => 'Acuan TL Check',
            'template_width'  => 100,
            'template_height' => 100,
            'resolution_w'    => 1920,
            'resolution_h'    => 1080,
            'filesize'        => 1024,
            'image_path'      => "reference/{$date}/1/test.jpg",
            'filename'        => 'test.jpg',
            'active'          => true,
        ]);

        $pngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $img1 = UploadedFile::fake()->createWithContent('slot1.png', base64_decode($pngBase64));

        $batchCode = 'BATCH-' . uniqid();

        // 1. Operator uploads check capture batch
        $response = $this->actingAs($this->user)->postJson('/api/check/captures', [
            'reference_id' => $ref->id,
            'batch_code'   => $batchCode,
            'images'       => [$img1],
            'filenames'    => ['slot1.png'],
            'slot_numbers' => [1],
        ]);

        $response->assertStatus(201);
        $sessionData = $response->json('data.session');
        $sessionId = $sessionData['id'];

        $session = CheckingSession::find($sessionId);
        $capture = CheckCapture::where('checking_session_id', $sessionId)->first();

        // Verify stored in check-pending/
        $this->assertNotNull($capture);
        $this->assertStringStartsWith("check-captures/check-pending/{$date}/{$this->user->id}/", $capture->image_path);
        $this->assertTrue(Storage::disk('local')->exists($capture->image_path));
        $pendingPath = $capture->image_path;

        // 2. FastAPI sends compare callback with match
        $callbackResponse = $this->postJson('/api/check/compare/callback', [
            'reference_image' => 'ref-dummy.jpg',
            'batch_code'      => $batchCode,
            'total_checked'   => 1,
            'status'          => 'success',
            'results'         => [
                [
                    'slot'             => 1,
                    'file_name'        => 'slot1.png',
                    'is_match'         => true,
                    'confidence_score' => 0.98,
                    'notes'            => 'All matched',
                ]
            ],
        ], [
            'X-API-Key' => 'dev-local-key',
        ]);

        $callbackResponse->assertStatus(200);

        // Verify moved to check-pass/
        $capture->refresh();
        $this->assertStringStartsWith("check-captures/check-pass/{$date}/{$this->user->id}/", $capture->image_path);
        $this->assertFalse(Storage::disk('local')->exists($pendingPath));
        $this->assertTrue(Storage::disk('local')->exists($capture->image_path));

        // Cleanup
        Storage::disk('local')->delete($capture->image_path);
    }

    public function test_check_batch_moves_to_failed_on_mismatch_compare_callback()
    {
        $date = now()->format('Ymd');

        $ref = Reference::create([
            'user_id'         => $this->user->id,
            'template_id'     => 'TL',
            'template_name'   => 'Template TL Check',
            'name'            => 'Acuan TL Check',
            'template_width'  => 100,
            'template_height' => 100,
            'resolution_w'    => 1920,
            'resolution_h'    => 1080,
            'filesize'        => 1024,
            'image_path'      => "reference/{$date}/1/test.jpg",
            'filename'        => 'test.jpg',
            'active'          => true,
        ]);

        $pngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $img1 = UploadedFile::fake()->createWithContent('slot1.png', base64_decode($pngBase64));

        $batchCode = 'BATCH-' . uniqid();

        $response = $this->actingAs($this->user)->postJson('/api/check/captures', [
            'reference_id' => $ref->id,
            'batch_code'   => $batchCode,
            'images'       => [$img1],
            'filenames'    => ['slot1.png'],
            'slot_numbers' => [1],
        ]);

        $response->assertStatus(201);
        $sessionId = $response->json('data.session.id');

        $capture = CheckCapture::where('checking_session_id', $sessionId)->first();
        $pendingPath = $capture->image_path;

        // FastAPI callback reporting mismatch
        $callbackResponse = $this->postJson('/api/check/compare/callback', [
            'reference_image' => 'ref-dummy.jpg',
            'batch_code'      => $batchCode,
            'total_checked'   => 1,
            'status'          => 'success',
            'results'         => [
                [
                    'slot'             => 1,
                    'file_name'        => 'slot1.png',
                    'is_match'         => false,
                    'confidence_score' => 0.45,
                    'notes'            => 'Mismatch detected',
                ]
            ],
        ], [
            'X-API-Key' => 'dev-local-key',
        ]);

        $callbackResponse->assertStatus(200);

        // Verify moved to check-failed/
        $capture->refresh();
        $this->assertStringStartsWith("check-captures/check-failed/{$date}/{$this->user->id}/", $capture->image_path);
        $this->assertFalse(Storage::disk('local')->exists($pendingPath));
        $this->assertTrue(Storage::disk('local')->exists($capture->image_path));

        // Cleanup
        Storage::disk('local')->delete($capture->image_path);
    }

    public function test_ocr_slot_callback_accepts_long_single_line_diff_details()
    {
        $date = now()->format('Ymd');

        $ref = Reference::create([
            'user_id'         => $this->user->id,
            'template_id'     => 'TL',
            'template_name'   => 'Template Long Multilang',
            'name'            => 'Acuan Long',
            'template_width'  => 100,
            'template_height' => 100,
            'resolution_w'    => 1920,
            'resolution_h'    => 1080,
            'filesize'        => 1024,
            'image_path'      => "reference/{$date}/1/test.jpg",
            'filename'        => 'test.jpg',
            'active'          => true,
        ]);

        $pngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $img1 = UploadedFile::fake()->createWithContent('slot2.png', base64_decode($pngBase64));
        $batchCode = 'BATCH-LONG-' . uniqid();

        $res = $this->actingAs($this->user)->postJson('/api/check/captures', [
            'reference_id' => $ref->id,
            'batch_code'   => $batchCode,
            'images'       => [$img1],
            'filenames'    => ['slot2.png'],
            'slot_numbers' => [2],
        ]);
        $res->assertStatus(201);
        $sessionId = $res->json('data.session.id');
        $capture = CheckCapture::where('checking_session_id', $sessionId)->first();

        $longRef = str_repeat('LONG_CARE_TEXT_87_POLYAMID_ ', 40);   // > 1000 chars
        $longChk = str_repeat('LONG_CARE_TEXT_87_POLIAMID_ ', 40);   // > 1000 chars

        // Kirim WITHOUT Accept: application/json (seperti FastAPI) -> wajib 200, bukan 302 redirect!
        $cbRes = $this->post('/api/check/ocr/callback', [
            'event'        => 'slot_completed',
            'progress'     => '2/4',
            'batch_code'   => $batchCode,
            'slot'         => 2,
            'filename'     => 'slot2.png',
            'cleaned_text' => $longChk,
            'raw_text'     => $longChk,
            'lines'        => [$longChk],
            'is_empty'     => false,
            'status'       => 'success',
            'similarity'   => [
                'verdict'      => 'PASS',
                'score'        => 0.969,
                'threshold'    => 0.85,
                'diff_details' => [
                    [
                        'type'           => 'changed',
                        'ref_line_num'   => 1,
                        'check_line_num' => 1,
                        'ref_text'       => $longRef,
                        'check_text'     => $longChk,
                    ],
                ],
            ],
            'perbandingan' => [
                'ringkasan_perbandingan' => ['total_perbedaan' => 1, 'status' => 'Selesai'],
                'detail_perbedaan'       => [
                    ['id' => 1, 'teks_acuan' => $longRef, 'teks_check' => $longChk],
                ],
            ],
        ], [
            'X-API-Key' => 'dev-local-key',
        ]);

        $cbRes->assertStatus(200);
        $capture->refresh();
        $this->assertSame('success', $capture->ocr_status);
        $this->assertSame('PASS', $capture->compare_verdict);

        // Cleanup
        Storage::disk('local')->delete($capture->image_path);
    }
}
