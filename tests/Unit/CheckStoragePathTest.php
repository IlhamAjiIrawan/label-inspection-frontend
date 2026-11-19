<?php

namespace Tests\Unit;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\Reference;
use App\Models\User;
use App\Services\CheckStoragePath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CheckStoragePathTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reference_path_formatting()
    {
        $path = CheckStoragePath::referenceRelativePath(15, '20261119', 'sess-abc', 'front', 1, 'jpg');
        $this->assertEquals('reference/20261119/15/20261119-15-sess-abc-front1.jpg', $path);

        $pathBack = CheckStoragePath::referenceRelativePath(16, '20261119', 'sess-abc', 'back', 2, 'png');
        $this->assertEquals('reference/20261119/16/20261119-16-sess-abc-back2.png', $pathBack);
    }

    public function test_check_pending_path_formatting()
    {
        $path = CheckStoragePath::checkPendingRelativePath(2, 15, 88, 1, 'jpg', '20261119');
        $this->assertEquals('check-captures/check-pending/20261119/2/20261119-15-88-slot1.jpg', $path);
    }

    public function test_check_verdict_path_formatting()
    {
        $passPath = CheckStoragePath::checkVerdictRelativePath('PASS', 2, 15, 88, 1, 'jpg', '20261119');
        $this->assertEquals('check-captures/check-pass/20261119/2/20261119-15-88-slot1.jpg', $passPath);

        $failPath = CheckStoragePath::checkVerdictRelativePath('FAIL', 2, 15, 88, 1, 'jpg', '20261119');
        $this->assertEquals('check-captures/check-failed/20261119/2/20261119-15-88-slot1.jpg', $failPath);
    }

    public function test_normalize_verdict()
    {
        $this->assertEquals('pass', CheckStoragePath::normalizeVerdict('PASS'));
        $this->assertEquals('pass', CheckStoragePath::normalizeVerdict('pass'));
        $this->assertEquals('pass', CheckStoragePath::normalizeVerdict('match'));
        $this->assertEquals('pass', CheckStoragePath::normalizeVerdict(true));

        $this->assertEquals('failed', CheckStoragePath::normalizeVerdict('FAIL'));
        $this->assertEquals('failed', CheckStoragePath::normalizeVerdict('failed'));
        $this->assertEquals('failed', CheckStoragePath::normalizeVerdict('mismatch'));
        $this->assertEquals('failed', CheckStoragePath::normalizeVerdict('partial'));
        $this->assertEquals('failed', CheckStoragePath::normalizeVerdict(false));
    }

    public function test_move_capture_from_pending_to_pass()
    {
        $user = User::create([
            'name' => 'Test Operator',
            'username' => 'op_' . uniqid(),
            'email' => 'op1_' . uniqid() . '@example.com',
            'nik' => '999999001',
            'role' => 'operator',
            'is_active' => true,
            'password' => bcrypt('secret'),
        ]);
        $ref = Reference::create([
            'user_id' => $user->id,
            'template_id' => 'TL',
            'template_name' => 'Template TL',
            'template_width' => 100,
            'template_height' => 100,
            'resolution_w' => 1920,
            'resolution_h' => 1080,
            'filesize' => 1024,
            'name' => 'Acuan TL',
            'image_path' => 'reference/20261119/1/test.jpg',
            'filename' => 'test.jpg',
            'active' => true,
        ]);

        $session = CheckingSession::create([
            'user_id' => $user->id,
            'reference_id' => $ref->id,
            'batch_code' => 'BATCH-TEST-01',
            'template_id' => 'TL',
            'template_name' => 'Template TL',
            'template_width' => 100,
            'template_height' => 100,
            'total_slots' => 1,
            'status' => 'pending',
        ]);

        $pendingPath = 'check-captures/check-pending/20261119/' . $user->id . '/20261119-' . $ref->id . '-' . $session->id . '-slot1.jpg';
        Storage::disk('local')->put($pendingPath, 'dummy-image-content');

        $capture = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id' => $user->id,
            'reference_id' => $ref->id,
            'slot_number' => 1,
            'image_path' => $pendingPath,
            'filename_original' => 'label-slot1.jpg',
            'filename_stored' => basename($pendingPath),
            'resolution_w' => 100,
            'resolution_h' => 100,
            'filesize' => 19,
            'status' => 'pending',
        ]);

        $newPath = CheckStoragePath::moveCaptureToVerdict($capture, 'PASS', 'local');

        $expectedPath = 'check-captures/check-pass/20261119/' . $user->id . '/20261119-' . $ref->id . '-' . $session->id . '-slot1.jpg';
        $this->assertEquals($expectedPath, $newPath);
        $this->assertFalse(Storage::disk('local')->exists($pendingPath));
        $this->assertTrue(Storage::disk('local')->exists($expectedPath));

        $capture->refresh();
        $this->assertEquals($expectedPath, $capture->image_path);
        $this->assertEquals(basename($expectedPath), $capture->filename_stored);

        // Cleanup
        Storage::disk('local')->delete($expectedPath);
    }

    public function test_move_capture_from_pending_to_failed()
    {
        $user = User::create([
            'name' => 'Test Operator 2',
            'username' => 'op_' . uniqid(),
            'email' => 'op2_' . uniqid() . '@example.com',
            'nik' => '999999002',
            'role' => 'operator',
            'is_active' => true,
            'password' => bcrypt('secret'),
        ]);
        $ref = Reference::create([
            'user_id' => $user->id,
            'template_id' => 'TL',
            'template_name' => 'Template TL',
            'template_width' => 100,
            'template_height' => 100,
            'resolution_w' => 1920,
            'resolution_h' => 1080,
            'filesize' => 1024,
            'name' => 'Acuan TL',
            'image_path' => 'reference/20261119/1/test.jpg',
            'filename' => 'test.jpg',
            'active' => true,
        ]);

        $session = CheckingSession::create([
            'user_id' => $user->id,
            'reference_id' => $ref->id,
            'batch_code' => 'BATCH-TEST-02',
            'template_id' => 'TL',
            'template_name' => 'Template TL',
            'template_width' => 100,
            'template_height' => 100,
            'total_slots' => 1,
            'status' => 'pending',
        ]);

        $pendingPath = 'check-captures/check-pending/20261119/' . $user->id . '/20261119-' . $ref->id . '-' . $session->id . '-slot1.jpg';
        Storage::disk('local')->put($pendingPath, 'dummy-image-content');

        $capture = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id' => $user->id,
            'reference_id' => $ref->id,
            'slot_number' => 1,
            'image_path' => $pendingPath,
            'filename_original' => 'label-slot1.jpg',
            'filename_stored' => basename($pendingPath),
            'resolution_w' => 100,
            'resolution_h' => 100,
            'filesize' => 19,
            'status' => 'pending',
        ]);

        $newPath = CheckStoragePath::moveCaptureToVerdict($capture, 'FAIL', 'local');

        $expectedPath = 'check-captures/check-failed/20261119/' . $user->id . '/20261119-' . $ref->id . '-' . $session->id . '-slot1.jpg';
        $this->assertEquals($expectedPath, $newPath);
        $this->assertFalse(Storage::disk('local')->exists($pendingPath));
        $this->assertTrue(Storage::disk('local')->exists($expectedPath));

        $capture->refresh();
        $this->assertEquals($expectedPath, $capture->image_path);

        // Cleanup
        Storage::disk('local')->delete($expectedPath);
    }
}
