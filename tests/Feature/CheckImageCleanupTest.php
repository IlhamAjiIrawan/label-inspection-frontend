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
        \Illuminate\Support\Facades\DB::table('check_captures')
            ->where('id', $cap->id)
            ->update([
                'created_at' => now()->subDays(3),
                'updated_at' => now()->subDays(3),
            ]);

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

        // Jalankan cleanup semua kategori dengan threshold 0 hari (bersihkan semuanya dengan opsi force: true)
        $this->service->runAll([
            'pass_days'    => 0,
            'failed_days'  => 0,
            'pending_days' => 0,
            'force'        => true,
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

    public function test_cleanup_processes_multiple_chunks_and_bulk_updates()
    {
        $disk = Storage::disk('local');
        $oldDate = now()->subDays(40)->format('Ymd');

        $session = CheckingSession::create([
            'user_id'         => $this->user->id,
            'batch_code'      => 'BATCH-CHUNK-TEST',
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'total_slots'     => 7,
            'status'          => 'success',
        ]);

        $createdCapIds = [];
        $filePaths = [];

        for ($i = 1; $i <= 7; $i++) {
            $path = "check-captures/check-pass/{$oldDate}/{$this->user->id}/chunk-slot-{$i}.jpg";
            $disk->put($path, "content-slot-{$i}");
            $filePaths[] = $path;

            $cap = CheckCapture::create([
                'checking_session_id' => $session->id,
                'user_id'           => $this->user->id,
                'slot_number'       => $i,
                'image_path'        => $path,
                'filename_original' => "chunk_{$i}.jpg",
                'filename_stored'   => "chunk-slot-{$i}.jpg",
                'resolution_w'      => 100,
                'resolution_h'      => 100,
                'filesize'          => 20 + $i,
                'status'            => 'processed',
                'compare_match'     => true,
            ]);
            \Illuminate\Support\Facades\DB::table('check_captures')->where('id', $cap->id)->update(['created_at' => now()->subDays(40)]);
            $createdCapIds[] = $cap->id;
        }

        // Subclass untuk mengekspos purgeCaptures dengan chunkSize kecil (3) -> 3 chunks: [3, 3, 1]
        $subService = new class extends CheckImageCleanupService {
            public function purgeWithSmallChunk($query, $category, $cutoff, $dryRun, $chunkSize = 3) {
                return $this->purgeCaptures($query, $category, $cutoff, $dryRun, $chunkSize);
            }
        };

        $cutoff = now()->subDays(30);
        $query = CheckCapture::whereIn('id', $createdCapIds)->whereNull('image_purged_at');

        $result = $subService->purgeWithSmallChunk($query, 'check-pass', $cutoff, false, 3);

        $this->assertEquals(7, $result['deleted_records']);

        // Verifikasi semua file fisik terhapus
        foreach ($filePaths as $fp) {
            $this->assertFalse($disk->exists($fp), "File {$fp} should be deleted.");
        }

        // Verifikasi bulk update berhasil untuk seluruh record
        $purgedCount = CheckCapture::whereIn('id', $createdCapIds)
            ->whereNotNull('image_purged_at')
            ->whereNull('image_path')
            ->count();

        $this->assertEquals(7, $purgedCount, 'Semua 7 capture harus telah berstatus purged via bulk update.');
    }

    public function test_cleanup_query_uses_purged_created_index()
    {
        $cutoff = now()->subDays(30);
        $explain = \Illuminate\Support\Facades\DB::select(
            'EXPLAIN SELECT id FROM check_captures WHERE image_purged_at IS NULL AND created_at <= ?',
            [$cutoff]
        );

        $this->assertNotEmpty($explain);
        $usedKey = $explain[0]->key ?? null;
        $possibleKeys = $explain[0]->possible_keys ?? '';

        // Pastikan index komposit check_captures_purged_created_idx ada di possible_keys atau key terpilih
        $this->assertTrue(
            $usedKey === 'check_captures_purged_created_idx' || strpos($possibleKeys, 'check_captures_purged_created_idx') !== false,
            "Query cleanup harus memanfaatkan index check_captures_purged_created_idx. Used: {$usedKey}, Possible: {$possibleKeys}"
        );
    }

    public function test_cleanup_pending_guards_against_active_updated_session()
    {
        $disk = Storage::disk('local');
        $oldDate = now()->subDays(3)->format('Ymd');

        $session = CheckingSession::create([
            'user_id'         => $this->user->id,
            'batch_code'      => 'BATCH-ACTIVE-PEND',
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'total_slots'     => 1,
            'status'          => 'pending',
        ]);

        $activePendingPath = "check-captures/check-pending/{$oldDate}/{$this->user->id}/test-active-pending.jpg";
        $disk->put($activePendingPath, 'active-pending-content');

        $cap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'           => $this->user->id,
            'slot_number'       => 1,
            'image_path'        => $activePendingPath,
            'filename_original' => 'active_pending.jpg',
            'filename_stored'   => 'test-active-pending.jpg',
            'resolution_w'      => 100,
            'resolution_h'      => 100,
            'filesize'          => 20,
            'status'            => 'pending',
        ]);

        // Dibuat 3 hari lalu, tapi baru di-update 5 menit yang lalu (masih aktif)
        \Illuminate\Support\Facades\DB::table('check_captures')
            ->where('id', $cap->id)
            ->update([
                'created_at' => now()->subDays(3),
                'updated_at' => now()->subMinutes(5),
            ]);

        // Jalankan cleanup pending 1 hari
        $result = $this->service->cleanupPendingCaptures(1, false);

        // Capture aktif TIDAK boleh terhapus
        $cap->refresh();
        $this->assertNull($cap->image_purged_at, 'Capture pending yang baru saja di-update tidak boleh terhapus.');
        $this->assertEquals($activePendingPath, $cap->image_path);
        $this->assertTrue($disk->exists($activePendingPath));

        // Cleanup test
        $disk->delete($activePendingPath);
    }

    public function test_cleanup_enforces_minimum_days_unless_force()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->cleanupPassCaptures(0, false, false);
    }

    public function test_cleanup_allows_zero_days_with_force()
    {
        $result = $this->service->cleanupPassCaptures(0, true, true);
        $this->assertIsArray($result);
        $this->assertEquals(0, $result['threshold_days']);
    }

    public function test_cleanup_never_deletes_protected_base_category_folders()
    {
        $disk = Storage::disk('local');
        $basePass = 'check-captures/check-pass';
        $baseFailed = 'check-captures/check-failed';
        $basePending = 'check-captures/check-pending';

        if (!$disk->exists($basePass)) {
            $disk->makeDirectory($basePass);
        }
        if (!$disk->exists($baseFailed)) {
            $disk->makeDirectory($baseFailed);
        }
        if (!$disk->exists($basePending)) {
            $disk->makeDirectory($basePending);
        }

        // Jalankan cleanup retensi
        $this->service->runAll([
            'pass_days'    => 1,
            'failed_days'  => 1,
            'pending_days' => 1,
            'dry_run'      => false,
            'call_fastapi' => false,
        ]);

        // Folder kategori dasar harus tetap ada
        $this->assertTrue($disk->exists($basePass), 'Base folder check-pass must not be deleted.');
        $this->assertTrue($disk->exists($baseFailed), 'Base folder check-failed must not be deleted.');
        $this->assertTrue($disk->exists($basePending), 'Base folder check-pending must not be deleted.');
    }
}
