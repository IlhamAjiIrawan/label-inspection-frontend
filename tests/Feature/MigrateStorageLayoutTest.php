<?php

namespace Tests\Feature;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\Reference;
use App\Models\User;
use App\Services\CheckStoragePath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MigrateStorageLayoutTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name'      => 'Migrate Test User',
            'username'  => 'mig_user_' . uniqid(),
            'email'     => 'mig_user_' . uniqid() . '@example.com',
            'nik'       => '777777001',
            'role'      => 'operator',
            'is_active' => true,
            'password'  => bcrypt('secret'),
        ]);
    }

    public function test_dry_run_does_not_move_files_or_update_db()
    {
        $disk = Storage::disk('local');

        $legacyRefPath = 'references/test-legacy-ref-' . uniqid() . '.jpg';
        $disk->put($legacyRefPath, 'dummy-legacy-ref');

        $ref = Reference::create([
            'user_id'         => $this->user->id,
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'resolution_w'    => 1920,
            'resolution_h'    => 1080,
            'filesize'        => 16,
            'name'            => 'Legacy Acuan',
            'image_path'      => $legacyRefPath,
            'filename'        => basename($legacyRefPath),
            'session_key'     => 'sess-legacy-1',
            'side'            => 'front',
            'active'          => true,
        ]);

        $session = CheckingSession::create([
            'user_id'         => $this->user->id,
            'reference_id'    => $ref->id,
            'batch_code'      => 'BATCH-MIG-DRY',
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'total_slots'     => 1,
            'status'          => 'success',
            'compare_status'  => 'match',
        ]);

        $legacyCapPath = 'check-captures/' . $this->user->id . '/' . $session->id . '/check-legacy-1.jpg';
        $disk->put($legacyCapPath, 'dummy-legacy-capture');

        $cap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->user->id,
            'reference_id'        => $ref->id,
            'slot_number'         => 1,
            'image_path'          => $legacyCapPath,
            'filename_original'   => 'slot1.jpg',
            'filename_stored'     => basename($legacyCapPath),
            'resolution_w'        => 100,
            'resolution_h'        => 100,
            'filesize'            => 20,
            'status'              => 'processed',
            'compare_match'       => true,
        ]);

        $this->artisan('storage:migrate-layout', ['--dry-run' => true])
            ->assertExitCode(0);

        // Verify still at legacy paths
        $this->assertTrue($disk->exists($legacyRefPath));
        $this->assertTrue($disk->exists($legacyCapPath));

        $ref->refresh();
        $cap->refresh();
        $this->assertEquals($legacyRefPath, $ref->image_path);
        $this->assertEquals($legacyCapPath, $cap->image_path);

        // Cleanup
        $disk->delete($legacyRefPath);
        $disk->delete($legacyCapPath);
    }

    public function test_live_migration_moves_files_and_updates_db()
    {
        $disk = Storage::disk('local');

        $legacyRefPath = 'references/test-legacy-ref-' . uniqid() . '.jpg';
        $disk->put($legacyRefPath, 'dummy-legacy-ref-live');

        $ref = Reference::create([
            'user_id'         => $this->user->id,
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'resolution_w'    => 1920,
            'resolution_h'    => 1080,
            'filesize'        => 21,
            'name'            => 'Legacy Acuan Live',
            'image_path'      => $legacyRefPath,
            'filename'        => basename($legacyRefPath),
            'session_key'     => 'sess-legacy-live',
            'side'            => 'front',
            'active'          => true,
        ]);

        $session = CheckingSession::create([
            'user_id'         => $this->user->id,
            'reference_id'    => $ref->id,
            'batch_code'      => 'BATCH-MIG-LIVE',
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'total_slots'     => 1,
            'status'          => 'success',
            'compare_status'  => 'match',
        ]);

        $legacyCapPath = 'check-captures/' . $this->user->id . '/' . $session->id . '/check-legacy-live.jpg';
        $disk->put($legacyCapPath, 'dummy-legacy-capture-live');

        $cap = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->user->id,
            'reference_id'        => $ref->id,
            'slot_number'         => 1,
            'image_path'          => $legacyCapPath,
            'filename_original'   => 'slot1.jpg',
            'filename_stored'     => basename($legacyCapPath),
            'resolution_w'        => 100,
            'resolution_h'        => 100,
            'filesize'            => 25,
            'status'              => 'processed',
            'compare_match'       => true,
        ]);

        $this->artisan('storage:migrate-layout')
            ->assertExitCode(0);

        $ref->refresh();
        $cap->refresh();

        $date = now()->format('Ymd');
        $this->assertStringStartsWith("reference/{$date}/{$ref->id}/", $ref->image_path);
        $this->assertStringStartsWith("check-captures/check-pass/{$date}/{$this->user->id}/", $cap->image_path);

        // Physical check
        $this->assertFalse($disk->exists($legacyRefPath));
        $this->assertFalse($disk->exists($legacyCapPath));
        $this->assertTrue($disk->exists($ref->image_path));
        $this->assertTrue($disk->exists($cap->image_path));

        // Cleanup
        $disk->delete($ref->image_path);
        $disk->delete($cap->image_path);
    }
}
