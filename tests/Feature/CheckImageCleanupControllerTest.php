<?php

namespace Tests\Feature;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CheckImageCleanupControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected $admin;
    protected $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::firstOrCreate(
            ['nik' => '000000001'],
            [
                'name'      => 'Admin QC Test',
                'username'  => 'admin_cleanup_test',
                'email'     => 'admin_cleanup_test@example.com',
                'role'      => 'admin',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );
        $this->admin->role = 'admin';
        $this->admin->is_active = true;
        $this->admin->save();

        $this->operator = User::firstOrCreate(
            ['nik' => '000000002'],
            [
                'name'      => 'Operator QC Test',
                'username'  => 'op_cleanup_test',
                'email'     => 'op_cleanup_test@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );
        $this->operator->role = 'operator';
        $this->operator->is_active = true;
        $this->operator->save();
    }

    public function test_unauthenticated_request_is_rejected()
    {
        $this->getJson('/api/admin/check-images/stats')->assertStatus(401);
        $this->postJson('/api/admin/check-images/cleanup')->assertStatus(401);
    }

    public function test_operator_is_forbidden_from_storage_cleanup_endpoints()
    {
        $this->actingAs($this->operator, 'sanctum')
            ->getJson('/api/admin/check-images/stats')
            ->assertStatus(403)
            ->assertJsonPath('error', 'forbidden_role');

        $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/admin/check-images/cleanup')
            ->assertStatus(403)
            ->assertJsonPath('error', 'forbidden_role');
    }

    public function test_admin_can_retrieve_storage_statistics()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/check-images/stats');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'summary' => [
                        'check_pass'    => ['count', 'bytes', 'formatted', 'retention_days'],
                        'check_failed'  => ['count', 'bytes', 'formatted', 'retention_days'],
                        'check_pending' => ['count', 'bytes', 'formatted', 'retention_days'],
                        'reference'     => ['count', 'bytes', 'formatted', 'retention_days'],
                        'total'         => ['count', 'bytes', 'formatted'],
                        'purged_captures_count',
                        'active_captures_count',
                    ],
                    'recent_logs',
                    'policies' => [
                        'pass_days',
                        'failed_days',
                        'pending_days',
                        'reference',
                    ],
                ],
            ]);
    }

    public function test_admin_can_trigger_dry_run_cleanup()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/check-images/cleanup', [
                'pass_days'    => 30,
                'failed_days'  => 90,
                'pending_days' => 1,
                'dry_run'      => true,
                'call_fastapi' => false,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.cleanup.dry_run', true)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'cleanup' => [
                        'dry_run',
                        'pass',
                        'failed',
                        'pending',
                        'total_deleted',
                        'total_freed_bytes',
                        'total_freed_formatted',
                    ],
                    'summary',
                ],
            ]);

        $this->assertStringContainsString('[SIMULASI]', $response->json('message'));
        $this->assertDatabaseHas('storage_cleanup_logs', [
            'dry_run' => true,
            'status'  => 'simulated',
        ]);
    }

    public function test_admin_can_trigger_live_cleanup()
    {
        $disk = Storage::disk('local');

        $session = CheckingSession::create([
            'user_id'         => $this->admin->id,
            'batch_code'      => 'BATCH-CTRL-TEST',
            'template_id'     => 'TL',
            'template_name'   => 'Template TL',
            'template_width'  => 100,
            'template_height' => 100,
            'total_slots'     => 1,
            'status'          => 'success',
        ]);

        $oldDate = Carbon::now()->subDays(45);
        $dateStr = $oldDate->format('Ymd');
        $passRelPath = "check-captures/check-pass/{$dateStr}/{$this->admin->id}/{$dateStr}-99-ctrl-slot1.jpg";
        $disk->put($passRelPath, 'dummy image content for controller test');

        $capture = CheckCapture::create([
            'checking_session_id' => $session->id,
            'user_id'             => $this->admin->id,
            'slot_number'         => 1,
            'image_path'          => $passRelPath,
            'filename_original'   => 'ctrl_pass.jpg',
            'filename_stored'     => "{$dateStr}-99-ctrl-slot1.jpg",
            'resolution_w'        => 100,
            'resolution_h'        => 100,
            'filesize'            => 38,
            'status'              => 'processed',
            'compare_match'       => true,
            'compare_verdict'     => 'PASS',
        ]);
        DB::table('check_captures')->where('id', $capture->id)->update(['created_at' => $oldDate]);

        $this->assertTrue($disk->exists($passRelPath));

        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/check-images/cleanup', [
                'pass_days'    => 30,
                'failed_days'  => 90,
                'pending_days' => 1,
                'dry_run'      => false,
                'call_fastapi' => false,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.cleanup.dry_run', false);

        // Verify physical file is purged
        $this->assertFalse($disk->exists($passRelPath));

        // Verify database metadata preserved
        $refreshed = CheckCapture::find($capture->id);
        $this->assertNotNull($refreshed);
        $this->assertNull($refreshed->image_path);
        $this->assertNotNull($refreshed->image_purged_at);

        // Verify log created in storage_cleanup_logs
        $this->assertDatabaseHas('storage_cleanup_logs', [
            'dry_run' => false,
            'status'  => 'success',
        ]);
    }

    public function test_cleanup_validation_rejects_zero_days_without_force()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/check-images/cleanup', [
                'pass_days' => 0,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['pass_days']);
    }

    public function test_cleanup_validation_accepts_zero_days_with_force()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/check-images/cleanup', [
                'pass_days'    => 0,
                'force'        => true,
                'dry_run'      => true,
                'call_fastapi' => false,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true);
    }
}
