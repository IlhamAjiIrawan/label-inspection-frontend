<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\CheckCaptureController;
use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\CheckOcrResult;
use App\Models\Reference;
use App\Models\ReferenceOcrResult;
use App\Models\User;
use App\Services\CheckOcrClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MultiSheetApiTest extends TestCase
{
    use DatabaseTransactions;

    private function createOperator(): User
    {
        return User::create([
            'name'      => 'Operator M2',
            'username'  => 'opm2_' . uniqid(),
            'email'     => 'opm2_' . uniqid() . '@example.com',
            'nik'       => str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
            'role'      => 'operator',
            'is_active' => true,
            'password'  => bcrypt('secret'),
        ]);
    }

    private function createRefPiece(User $user, string $setKey, int $sheetNo, int $sheetCount, string $side, int $idx, string $ocrText, bool $active = false): Reference
    {
        $sessionKey = $setKey . '-s' . $sheetNo;
        $fn = $sessionKey . '-' . $side . '-' . $idx . '.png';
        $ref = Reference::create([
            'user_id'          => $user->id,
            'template_id'      => 'M',
            'template_name'    => 'Template M',
            'name'             => 'MultiSheet Sample',
            'template_width'   => 160,
            'template_height'  => 35,
            'image_path'       => 'reference/test/' . $fn,
            'filename'         => $fn,
            'session_key'      => $sessionKey,
            'template_set_key' => $setKey,
            'side'             => $side,
            'sheet_no'         => $sheetNo,
            'sheet_count'      => $sheetCount,
            'active'           => $active,
            'resolution_w'     => 1920,
            'resolution_h'     => 1080,
            'filesize'         => 1024,
        ]);

        ReferenceOcrResult::create([
            'reference_id'      => $ref->id,
            'user_id'           => $user->id,
            'original_filename' => $fn,
            'cleaned_text'      => $ocrText,
            'status'            => 'success',
            'engine'            => 'rapidocr',
        ]);

        return $ref;
    }

    public function test_activate_and_latest_group_all_sheets_in_template_set()
    {
        $user = $this->createOperator();
        $setKey = 'TSET-' . uniqid();

        $s1f1 = $this->createRefPiece($user, $setKey, 1, 2, 'front', 1, 'SHEET 1 FRONT 1');
        $s1f2 = $this->createRefPiece($user, $setKey, 1, 2, 'front', 2, 'SHEET 1 FRONT 2');
        $s1b1 = $this->createRefPiece($user, $setKey, 1, 2, 'back', 1, 'SHEET 1 BACK 1');
        $s1b2 = $this->createRefPiece($user, $setKey, 1, 2, 'back', 2, 'SHEET 1 BACK 2');

        $s2f1 = $this->createRefPiece($user, $setKey, 2, 2, 'front', 1, 'SHEET 2 FRONT 1');
        $s2f2 = $this->createRefPiece($user, $setKey, 2, 2, 'front', 2, 'SHEET 2 FRONT 2');
        $s2b1 = $this->createRefPiece($user, $setKey, 2, 2, 'back', 1, 'SHEET 2 BACK 1');
        $s2b2 = $this->createRefPiece($user, $setKey, 2, 2, 'back', 2, 'SHEET 2 BACK 2');

        // Aktivasi via template_set_key mengaktifkan kedelapan baris (2 lembar × 4 label)
        $res = $this->actingAs($user, 'sanctum')->postJson('/api/references/activate', [
            'template_set_key' => $setKey,
        ]);
        $res->assertStatus(200)
            ->assertJsonPath('success', true);

        $activeIds = $res->json('data.active_ids');
        $this->assertCount(8, $activeIds);

        // GET /api/references/latest menyertakan sheets[1, 2] terstruktur
        $latestRes = $this->actingAs($user, 'sanctum')->getJson('/api/references/latest');
        $latestRes->assertStatus(200)
            ->assertJsonPath('data.template_set_key', $setKey)
            ->assertJsonPath('data.sheet_count', 2);

        $sheets = $latestRes->json('data.sheets');
        $this->assertCount(2, $sheets);
        $this->assertEquals(1, $sheets[0]['sheet_no']);
        $this->assertEquals(2, $sheets[1]['sheet_no']);

        // CheckOcrClient::buildReferenceTextsMap memetakan tiap lembar ke teks acuannya sendiri
        $session1 = CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $s1f1->id,
            'batch_code'      => 'CHK-S1-' . uniqid(),
            'set_code'        => 'CHKSET-' . uniqid(),
            'sheet_no'        => 1,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 4,
            'status'          => 'pending',
        ])->load('reference');

        $session2 = CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $s2f1->id,
            'batch_code'      => 'CHK-S2-' . uniqid(),
            'set_code'        => $session1->set_code,
            'sheet_no'        => 2,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 4,
            'status'          => 'pending',
        ])->load('reference');

        $map1 = CheckOcrClient::buildReferenceTextsMap($session1, 4);
        $map2 = CheckOcrClient::buildReferenceTextsMap($session2, 4);

        $this->assertEquals([
            1 => 'SHEET 1 FRONT 1',
            2 => 'SHEET 1 FRONT 2',
            3 => 'SHEET 1 BACK 1',
            4 => 'SHEET 1 BACK 2',
        ], $map1);

        $this->assertEquals([
            1 => 'SHEET 2 FRONT 1',
            2 => 'SHEET 2 FRONT 2',
            3 => 'SHEET 2 BACK 1',
            4 => 'SHEET 2 BACK 2',
        ], $map2);
    }

    public function test_check_split_callback_matches_exact_sheet_no()
    {
        $user = $this->createOperator();
        $code = 'CHK-' . uniqid();

        $row1 = CheckOcrResult::create([
            'user_id'            => $user->id,
            'check_session_code' => $code,
            'sheet_no'           => 1,
            'side'               => 'front',
            'label_slot'         => 1,
            'client_filename'    => 's1-front-1.png',
            'status'             => 'pending',
        ]);
        $row2 = CheckOcrResult::create([
            'user_id'            => $user->id,
            'check_session_code' => $code,
            'sheet_no'           => 2,
            'side'               => 'front',
            'label_slot'         => 1,
            'client_filename'    => 's2-front-1.png',
            'status'             => 'pending',
        ]);

        // Callback untuk sheet_no=2 tidak boleh menimpa sheet_no=1
        $cb = $this->postJson('/api/ocr/callback', [
            'filename'         => 'label-20261125-s2f1.png',
            'check_session_id' => $code,
            'sheet_no'         => 2,
            'label_slot'       => 1,
            'cleaned_text'     => 'TEKS LEMBAR 2',
            'lines'            => ['TEKS LEMBAR 2'],
            'status'           => 'success',
        ], [
            'X-API-Key' => 'dev-local-key',
        ]);

        $cb->assertStatus(200)->assertJsonPath('id', $row2->id);
        $this->assertNull($row1->fresh()->cleaned_text);
        $this->assertEquals('TEKS LEMBAR 2', $row2->fresh()->cleaned_text);
    }

    public function test_show_set_aggregates_verdicts_and_handles_fail_and_retake()
    {
        $user = $this->createOperator();
        $setKey = 'TSET-' . uniqid();
        $ref1 = $this->createRefPiece($user, $setKey, 1, 2, 'front', 1, 'REF 1', true);
        $ref2 = $this->createRefPiece($user, $setKey, 2, 2, 'front', 1, 'REF 2', true);

        $setCode = 'CHKSET-' . uniqid();

        // 1. Lembar 1 FAIL (operator tetap lanjut ke Lembar 2)
        $sess1 = CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $ref1->id,
            'batch_code'      => 'B1-' . uniqid(),
            'set_code'        => $setCode,
            'sheet_no'        => 1,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 4,
            'status'          => 'pending',
        ]);
        for ($slot = 1; $slot <= 4; $slot++) {
            CheckCapture::create([
                'checking_session_id' => $sess1->id,
                'user_id'             => $user->id,
                'reference_id'        => $ref1->id,
                'slot_number'         => $slot,
                'image_path'          => "check/s1-$slot.png",
                'filename_original'   => "s1-$slot.png",
                'filename_stored'     => "s1-$slot.png",
                'resolution_w'        => 640,
                'resolution_h'        => 480,
                'filesize'            => 1000,
                'mime_type'           => 'image/png',
                'status'              => 'processed',
                'compare_match'       => $slot !== 2,
                'compare_verdict'     => $slot === 2 ? 'FAIL' : 'PASS',
            ]);
        }

        // Saat baru Lembar 1 selesai: set in_progress, has_any_fail=true
        $resMid = $this->actingAs($user, 'sanctum')->getJson('/api/check/sets/' . $setCode);
        $resMid->assertStatus(200)
            ->assertJsonPath('data.set_status', 'in_progress')
            ->assertJsonPath('data.set_verdict', 'PENDING')
            ->assertJsonPath('data.has_any_fail', true);

        // 2. Lembar 2 PASS -> set selesai dengan set_verdict FAIL (karena Lembar 1 FAIL)
        $sess2 = CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $ref2->id,
            'batch_code'      => 'B2-' . uniqid(),
            'set_code'        => $setCode,
            'sheet_no'        => 2,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 4,
            'status'          => 'pending',
        ]);
        for ($slot = 1; $slot <= 4; $slot++) {
            CheckCapture::create([
                'checking_session_id' => $sess2->id,
                'user_id'             => $user->id,
                'reference_id'        => $ref2->id,
                'slot_number'         => $slot,
                'image_path'          => "check/s2-$slot.png",
                'filename_original'   => "s2-$slot.png",
                'filename_stored'     => "s2-$slot.png",
                'resolution_w'        => 640,
                'resolution_h'        => 480,
                'filesize'            => 1000,
                'mime_type'           => 'image/png',
                'status'              => 'processed',
                'compare_match'       => true,
                'compare_verdict'     => 'PASS',
            ]);
        }

        $resDoneFail = $this->actingAs($user, 'sanctum')->getJson('/api/check/sets/' . $setCode);
        $resDoneFail->assertStatus(200)
            ->assertJsonPath('data.set_status', 'completed')
            ->assertJsonPath('data.set_verdict', 'FAIL')
            ->assertJsonPath('data.passed_sheets', 1)
            ->assertJsonPath('data.failed_sheets', 1);

        // 3. Operator retake Lembar 1 (sesi baru sheet_no=1 yang semua slot PASS)
        $sess1Retake = CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $ref1->id,
            'batch_code'      => 'B1R-' . uniqid(),
            'set_code'        => $setCode,
            'sheet_no'        => 1,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 4,
            'status'          => 'pending',
        ]);
        for ($slot = 1; $slot <= 4; $slot++) {
            CheckCapture::create([
                'checking_session_id' => $sess1Retake->id,
                'user_id'             => $user->id,
                'reference_id'        => $ref1->id,
                'slot_number'         => $slot,
                'image_path'          => "check/s1r-$slot.png",
                'filename_original'   => "s1r-$slot.png",
                'filename_stored'     => "s1r-$slot.png",
                'resolution_w'        => 640,
                'resolution_h'        => 480,
                'filesize'            => 1000,
                'mime_type'           => 'image/png',
                'status'              => 'processed',
                'compare_match'       => true,
                'compare_verdict'     => 'PASS',
            ]);
        }

        $resRetakePass = $this->actingAs($user, 'sanctum')->getJson('/api/check/sets/' . $setCode);
        $resRetakePass->assertStatus(200)
            ->assertJsonPath('data.set_status', 'completed')
            ->assertJsonPath('data.set_verdict', 'PASS')
            ->assertJsonPath('data.has_any_fail', false)
            ->assertJsonPath('data.passed_sheets', 2)
            ->assertJsonPath('data.failed_sheets', 0);
    }

    public function test_store_batch_rejects_sheet_no_greater_than_sheet_count()
    {
        $user = $this->createOperator();
        $ref = $this->createRefPiece($user, 'TSET-' . uniqid(), 1, 2, 'front', 1, 'REF', true);

        $file = UploadedFile::fake()->image('slot1.png', 100, 100);
        $res = $this->actingAs($user, 'sanctum')->postJson('/api/check/captures', [
            'images'       => [$file],
            'reference_id' => $ref->id,
            'sheet_no'     => 3,
            'sheet_count'  => 2,
        ]);

        $res->assertStatus(422);
    }

    public function test_cleanup_guards_active_multi_sheet_set_from_partial_purge()
    {
        $user = $this->createOperator();
        $setKey = 'TSET-' . uniqid();
        $ref1 = $this->createRefPiece($user, $setKey, 1, 2, 'front', 1, 'REF 1', true);
        $ref2 = $this->createRefPiece($user, $setKey, 2, 2, 'front', 1, 'REF 2', true);

        $activeSetCode = 'CHKSET-ACT-' . uniqid();
        $staleSetCode = 'CHKSET-OLD-' . uniqid();
        $oldDate = now()->subDays(3)->format('Ymd');

        // Set aktif: Lembar 1 sudah 3 hari lalu (pending), tapi Lembar 2 baru aktif 5 menit lalu
        $sActive1 = CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $ref1->id,
            'batch_code'      => 'B-ACT-1-' . uniqid(),
            'set_code'        => $activeSetCode,
            'sheet_no'        => 1,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 1,
            'status'          => 'pending',
        ]);
        \Illuminate\Support\Facades\DB::table('checking_sessions')
            ->where('id', $sActive1->id)
            ->update(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);

        $activePath = "check-captures/check-pending/{$oldDate}/{$user->id}/act-s1.png";
        $capActive1 = CheckCapture::create([
            'checking_session_id' => $sActive1->id,
            'user_id'             => $user->id,
            'reference_id'        => $ref1->id,
            'slot_number'         => 1,
            'image_path'          => $activePath,
            'filename_original'   => 'act-s1.png',
            'filename_stored'     => 'act-s1.png',
            'resolution_w'        => 640,
            'resolution_h'        => 480,
            'filesize'            => 17,
            'status'              => 'pending',
        ]);
        \Illuminate\Support\Facades\DB::table('check_captures')
            ->where('id', $capActive1->id)
            ->update(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);

        CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $ref2->id,
            'batch_code'      => 'B-ACT-2-' . uniqid(),
            'set_code'        => $activeSetCode,
            'sheet_no'        => 2,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 1,
            'status'          => 'pending',
        ]);

        // Set lama yang benar-benar ditinggalkan (semua lembar > 3 hari lalu) -> boleh dipurge
        $sStale = CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $ref1->id,
            'batch_code'      => 'B-OLD-' . uniqid(),
            'set_code'        => $staleSetCode,
            'sheet_no'        => 1,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 1,
            'status'          => 'pending',
        ]);
        \Illuminate\Support\Facades\DB::table('checking_sessions')
            ->where('id', $sStale->id)
            ->update(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);

        $stalePath = "check-captures/check-pending/{$oldDate}/{$user->id}/old-s1.png";
        $capStale = CheckCapture::create([
            'checking_session_id' => $sStale->id,
            'user_id'             => $user->id,
            'reference_id'        => $ref1->id,
            'slot_number'         => 1,
            'image_path'          => $stalePath,
            'filename_original'   => 'old-s1.png',
            'filename_stored'     => 'old-s1.png',
            'resolution_w'        => 640,
            'resolution_h'        => 480,
            'filesize'            => 16,
            'status'              => 'pending',
        ]);
        \Illuminate\Support\Facades\DB::table('check_captures')
            ->where('id', $capStale->id)
            ->update(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);

        $fakeDisk = new class($activePath, $stalePath) {
            public $files = [];
            public function __construct($p1, $p2) {
                $this->files[$p1] = 'active-set-sheet1';
                $this->files[$p2] = 'stale-set-sheet1';
            }
            public function exists($p) { return isset($this->files[$p]); }
            public function size($p) { return strlen($this->files[$p] ?? ''); }
            public function delete($p) { unset($this->files[$p]); return true; }
            public function allFiles($d) { return []; }
            public function directories($d) { return []; }
            public function deleteDirectory($d) { return true; }
        };

        $service = new class($fakeDisk) extends \App\Services\CheckImageCleanupService {
            public function __construct($customDisk) {
                $this->disk = $customDisk;
            }
        };
        $service->cleanupPendingCaptures(1, false);

        $capActive1->refresh();
        $this->assertNull($capActive1->image_purged_at, 'Lembar 1 pada set yang masih aktif tidak boleh terhapus sebagian.');
        $this->assertEquals($activePath, $capActive1->image_path);
        $this->assertTrue($fakeDisk->exists($activePath));

        $capStale->refresh();
        $this->assertNotNull($capStale->image_purged_at, 'Set lama yang seluruhnya melewati batas retensi tetap harus dipurge.');
        $this->assertNull($capStale->image_path);
        $this->assertFalse($fakeDisk->exists($stalePath));
    }

    public function test_index_completes_multi_sheet_set_across_pagination_boundary()
    {
        $user = $this->createOperator();
        $setKey = 'TSET-PAGE-' . uniqid();

        // 2 lembar x 4 slot = 8 baris dalam 1 set
        for ($sheet = 1; $sheet <= 2; $sheet++) {
            $this->createRefPiece($user, $setKey, $sheet, 2, 'front', 1, "F1 S$sheet", true);
            $this->createRefPiece($user, $setKey, $sheet, 2, 'front', 2, "F2 S$sheet", true);
            $this->createRefPiece($user, $setKey, $sheet, 2, 'back', 1, "B1 S$sheet", true);
            $this->createRefPiece($user, $setKey, $sheet, 2, 'back', 2, "B2 S$sheet", true);
        }

        // 3 baris lain dengan created_at lebih baru agar set 8 baris terpotong batas per_page=5
        \Illuminate\Support\Facades\DB::table('references')
            ->where('template_set_key', $setKey)
            ->update(['created_at' => now()->subMinutes(5)]);

        for ($i = 1; $i <= 3; $i++) {
            $this->createRefPiece($user, 'TSET-OTHER-' . uniqid(), 1, 1, 'front', 1, "SINGLE $i", false);
        }

        $res = $this->actingAs($user, 'sanctum')->getJson('/api/references?per_page=5&page=1');
        $res->assertStatus(200);

        $rows = collect($res->json('data'));
        $setRows = $rows->where('template_set_key', $setKey);

        // Walaupun per_page=5 hanya memuat 2 baris dari setKey, server melengkapi ke-8 barisnya
        $this->assertCount(8, $setRows, 'Seluruh 8 baris set multi-lembar harus dilengkapi di halaman agar kartu Choose tidak terkunci.');
    }
}
