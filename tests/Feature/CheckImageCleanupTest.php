<?php

namespace Tests\Feature;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\Reference;
use App\Models\User;
use App\Services\CheckImageCleanupService;
use App\Services\CheckStoragePath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CheckImageCleanupTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;
    protected $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name'      => 'Cleanup Test User',
            'username'  => 'clean_user_' . uniqid(),
            'email'     => 'clean_user_' . uniqid() . '@example.com',
            'nik'       => '666666001',
            'role'      => 'operator',
            'is_active' => true,
            'password'  => bcrypt('secret'),
        ]);

        $this->service = new CheckImageCleanupService();
    }

    public function test_cleanup_pass_captures_older_than_threshold()
    {
        $disk = Storage::disk('local');
        $oldDate = now()->subDays(35)->format('Ymd');
        $recentDate = now()->subDays(5)->format('Ymd');

        $session = CheckingSession::create([
            'user_id'         => $this->user->id,
            'batch_code'      => 'BATCH-CLEAN-PASS',
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'total_slots'     => 1,
            'status'          => 'success',
        ]);

        // Capture lama (35 hari lalu) - harus dibersihkan
        $oldPath = "check-captures/check-pass/{$oldDate}/{$this->user->id}/test-old-pass.jpg";
        $disk->put($oldPath, 'image-old-pass-content');

        $oldCap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'           => $this->user->id,
            'slot_number'       => 1,
            'image_path'        => $oldPath,
            'filename_original' => 'old_pass.jpg',
            'filename_stored'   => 'test-old-pass.jpg',
            'resolution_w'      => 100,
            'resolution_h'      => 100,
            'filesize'          => 22,
            'status'            => 'processed',
            'compare_match'     => true,
        ]);
        \Illuminate\Support\Facades\DB::table('check_captures')->where('id', $oldCap->id)->update(['created_at' => now()->subDays(35)]);

        // Capture baru (5 hari lalu) - harus tetap tersimpan
        $recentPath = "check-captures/check-pass/{$recentDate}/{$this->user->id}/test-recent-pass.jpg";
        $disk->put($recentPath, 'image-recent-pass-content');

        $recentCap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'           => $this->user->id,
            'slot_number'       => 2,
            'image_path'        => $recentPath,
            'filename_original' => 'recent_pass.jpg',
            'filename_stored'   => 'test-recent-pass.jpg',
            'resolution_w'      => 100,
            'resolution_h'      => 100,
            'filesize'          => 25,
            'status'            => 'processed',
            'compare_match'     => true,
        ]);
        \Illuminate\Support\Facades\DB::table('check_captures')->where('id', $recentCap->id)->update(['created_at' => now()->subDays(5)]);

        // Jalankan cleanup retensi PASS 30 hari
        $result = $this->service->cleanupPassCaptures(30, false);

        $this->assertGreaterThanOrEqual(1, $result['total_deleted']);

        // Verifikasi capture lama
        $oldCap->refresh();
        $this->assertNotNull($oldCap->image_purged_at);
        $this->assertNull($oldCap->image_path);
        $this->assertFalse($disk->exists($oldPath));

        // Verifikasi capture baru tetap utuh
        $recentCap->refresh();
        $this->assertNull($recentCap->image_purged_at);
        $this->assertEquals($recentPath, $recentCap->image_path);
        $this->assertTrue($disk->exists($recentPath));

        // Cleanup test
        $disk->delete($recentPath);
    }

    public function test_cleanup_failed_captures_older_than_threshold()
    {
        $disk = Storage::disk('local');
        $oldDate = now()->subDays(95)->format('Ymd');

        $session = CheckingSession::create([
            'user_id'         => $this->user->id,
            'batch_code'      => 'BATCH-CLEAN-FAIL',
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'total_slots'     => 1,
            'status'          => 'failed',
        ]);

        $oldPath = "check-captures/check-failed/{$oldDate}/{$this->user->id}/test-old-failed.jpg";
        $disk->put($oldPath, 'image-old-failed-content');

        $cap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'           => $this->user->id,
            'slot_number'       => 1,
            'image_path'        => $oldPath,
            'filename_original' => 'old_fail.jpg',
            'filename_stored'   => 'test-old-failed.jpg',
            'resolution_w'      => 100,
            'resolution_h'      => 100,
            'filesize'          => 24,
            'status'            => 'processed',
            'compare_match'     => false,
        ]);
        \Illuminate\Support\Facades\DB::table('check_captures')->where('id', $cap->id)->update(['created_at' => now()->subDays(95)]);

        $result = $this->service->cleanupFailedCaptures(90, false);

        $this->assertGreaterThanOrEqual(1, $result['total_deleted']);

        $cap->refresh();
        $this->assertNotNull($cap->image_purged_at);
        $this->assertNull($cap->image_path);
        $this->assertFalse($disk->exists($oldPath));
    }

    public function test_cleanup_pending_captures_older_than_threshold()
    {
        $disk = Storage::disk('local');
        $oldDate = now()->subDays(3)->format('Ymd');

        $session = CheckingSession::create([
            'user_id'         => $this->user->id,
            'batch_code'      => 'BATCH-CLEAN-PEND',
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'total_slots'     => 1,
            'status'          => 'pending',
        ]);

        $oldPath = "check-captures/check-pending/{$oldDate}/{$this->user->id}/test-stale-pending.jpg";
        $disk->put($oldPath, 'image-pending-content');

        $cap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'           => $this->user->id,
            'slot_number'       => 1,
            'image_path'        => $oldPath,
            'filename_original' => 'stale.jpg',
            'filename_stored'   => 'test-stale-pending.jpg',
            'resolution_w'      => 100,
            'resolution_h'      => 100,
            'filesize'          => 21,
            'status'            => 'pending',
        ]);
        \Illuminate\Support\Facades\DB::table('check_captures')->where('id', $cap->id)->update(['created_at' => now()->subDays(3)]);

        $result = $this->service->cleanupPendingCaptures(1, false);

        $this->assertGreaterThanOrEqual(1, $result['total_deleted']);

        $cap->refresh();
        $this->assertNotNull($cap->image_purged_at);
        $this->assertNull($cap->image_path);
        $this->assertFalse($disk->exists($oldPath));
    }

    public function test_reference_images_are_never_purged_by_cleanup()
    {
        $disk = Storage::disk('local');
        $oldDate = now()->subDays(300)->format('Ymd');

        $refPath = "reference/{$oldDate}/1/test-old-ref.jpg";
        $disk->put($refPath, 'permanent-reference-content');

        $ref = Reference::create([
            'user_id'         => $this->user->id,
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'resolution_w'    => 1920,
            'resolution_h'    => 1080,
            'filesize'        => 27,
            'name'            => 'Permanent Acuan',
            'image_path'      => $refPath,
            'filename'        => 'test-old-ref.jpg',
            'active'          => true,
            'created_at'      => now()->subDays(300),
        ]);

        // Jalankan cleanup semua kategori dengan threshold 0 hari (bersihkan semuanya)
        $this->service->runAll([
            'pass_days'    => 0,
            'failed_days'  => 0,
            'pending_days' => 0,
            'dry_run'      => false,
            'call_fastapi' => false,
        ]);

        // Verifikasi gambar acuan tetap ADA dan tidak terhapus
        $ref->refresh();
        $this->assertEquals($refPath, $ref->image_path);
        $this->assertTrue($disk->exists($refPath));

        // Cleanup test
        $disk->delete($refPath);
    }

    public function test_cleanup_artisan_command()
    {
        $this->artisan('check:cleanup-images', [
            '--pass-days'    => 30,
            '--failed-days'  => 90,
            '--pending-days' => 1,
            '--dry-run'      => true,
            '--skip-fastapi' => true,
        ])->assertExitCode(0);
    }
}
