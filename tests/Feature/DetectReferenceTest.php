<?php

namespace Tests\Feature;

use App\Models\CheckingSession;
use App\Models\Reference;
use App\Models\ReferenceOcrResult;
use App\Models\User;
use App\Services\ActiveReferenceService;
use App\Services\ReferenceMatcherClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DetectReferenceTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::firstOrCreate(
            ['nik' => '000000301'],
            [
                'name'      => 'Detect Ref Operator',
                'username'  => 'detect_ref_op',
                'email'     => 'detect_ref_op@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );
    }

    private function createTwoSideSet(string $setKey, string $name, string $frontText, string $backText, ?string $keywords = null): array
    {
        $front = Reference::create([
            'user_id'          => $this->user->id,
            'template_id'      => 'AUTO',
            'template_name'    => $name,
            'name'             => $name,
            'match_keywords'   => $keywords,
            'template_width'   => 10,
            'template_height'  => 20,
            'image_path'       => "reference/20261215/1/{$setKey}-front.jpg",
            'filename'         => "{$setKey}-front-1.png",
            'session_key'      => $setKey,
            'template_set_key' => $setKey,
            'side'             => 'front',
            'sheet_no'         => 1,
            'sheet_count'      => 1,
            'resolution_w'     => 800,
            'resolution_h'     => 600,
            'filesize'         => 10000,
        ]);

        ReferenceOcrResult::create([
            'reference_id'      => $front->id,
            'user_id'           => $this->user->id,
            'original_filename' => $front->filename,
            'engine'            => 'paddle',
            'cleaned_text'      => $frontText,
            'status'            => 'success',
            'external_response' => [
                'icon_summary' => ['icon_count' => 1, 'formatted_text' => '[Machine Wash Cold]'],
            ],
        ]);

        $back = Reference::create([
            'user_id'          => $this->user->id,
            'template_id'      => 'AUTO',
            'template_name'    => $name,
            'name'             => $name,
            'match_keywords'   => $keywords,
            'template_width'   => 10,
            'template_height'  => 20,
            'image_path'       => "reference/20261215/1/{$setKey}-back.jpg",
            'filename'         => "{$setKey}-back-1.png",
            'session_key'      => $setKey,
            'template_set_key' => $setKey,
            'side'             => 'back',
            'sheet_no'         => 1,
            'sheet_count'      => 1,
            'resolution_w'     => 800,
            'resolution_h'     => 600,
            'filesize'         => 10000,
        ]);

        ReferenceOcrResult::create([
            'reference_id'      => $back->id,
            'user_id'           => $this->user->id,
            'original_filename' => $back->filename,
            'engine'            => 'paddle',
            'cleaned_text'      => $backText,
            'status'            => 'success',
        ]);

        return [$front, $back];
    }

    public function test_detect_reference_single_active_bypasses_fastapi()
    {
        [$front,] = $this->createTwoSideSet('TSET-SINGLE-1', 'Single Style', '100% COTTON', 'RN 12345');
        ActiveReferenceService::activateSetForUser($this->user->id, 'TSET-SINGLE-1', $front->id, 'replace');

        $mockClient = \Mockery::mock(ReferenceMatcherClient::class);
        $mockClient->shouldNotReceive('matchReference');
        $this->app->instance(ReferenceMatcherClient::class, $mockClient);

        $res = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/check/detect-reference', [
                'slot_texts' => ['front1' => '100% COTTON', 'back1' => 'RN 12345'],
            ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.status', 'single_active')
            ->assertJsonPath('data.matched_set_key', 'TSET-SINGLE-1')
            ->assertJsonPath('data.matched_reference.id', $front->id)
            ->assertJsonPath('data.pool_count', 1);
    }

    public function test_detect_reference_confident_match_and_fallback_manual()
    {
        [$frontA,] = $this->createTwoSideSet('TSET-DET-A', 'Polo Size M', '100% COTTON SIZE M', 'RN 11111', 'SIZE M');
        [$frontB,] = $this->createTwoSideSet('TSET-DET-B', 'Polo Size L', '100% COTTON SIZE L', 'RN 11111', 'SIZE L');

        ActiveReferenceService::syncPool($this->user->id, ['TSET-DET-A', 'TSET-DET-B'], 'TSET-DET-A');

        // 1. Confident match to B (non-primary)
        $mockClient = \Mockery::mock(ReferenceMatcherClient::class);
        $mockClient->shouldReceive('matchReference')
            ->once()
            ->withArgs(function ($slotTexts, $candidates) {
                return count($candidates) === 2
                    && ($slotTexts['front1'] ?? '') === '100% COTTON SIZE L';
            })
            ->andReturn([
                'success' => true,
                'data'    => [
                    'status'          => 'confident',
                    'matched_set_key' => 'TSET-DET-B',
                    'confidence'      => 0.962,
                    'margin'          => 0.24,
                    'min_score'       => 0.70,
                    'min_margin'      => 0.05,
                    'elapsed_ms'      => 1.8,
                    'candidates'      => [
                        ['set_key' => 'TSET-DET-B', 'name' => 'Polo Size L', 'sheet_count' => 1, 'score' => 0.962],
                        ['set_key' => 'TSET-DET-A', 'name' => 'Polo Size M', 'sheet_count' => 1, 'score' => 0.722],
                    ],
                ],
            ]);
        $this->app->instance(ReferenceMatcherClient::class, $mockClient);

        $res = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/check/detect-reference', [
                'slot_texts' => ['front1' => '100% COTTON SIZE L', 'back1' => 'RN 11111'],
            ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.status', 'confident')
            ->assertJsonPath('data.matched_set_key', 'TSET-DET-B')
            ->assertJsonPath('data.matched_reference.id', $frontB->id)
            ->assertJsonPath('data.candidates.0.reference_id', $frontB->id)
            ->assertJsonPath('data.candidates.1.reference_id', $frontA->id);

        // 2. FastAPI offline -> graceful fallback_manual
        $mockDown = \Mockery::mock(ReferenceMatcherClient::class);
        $mockDown->shouldReceive('matchReference')
            ->once()
            ->andReturn(['success' => false, 'error' => 'Connection refused']);
        $this->app->instance(ReferenceMatcherClient::class, $mockDown);

        $fallbackRes = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/check/detect-reference', [
                'slot_texts' => ['front1' => '100% COTTON'],
            ]);

        $fallbackRes->assertStatus(200)
            ->assertJsonPath('data.status', 'fallback_manual')
            ->assertJsonPath('data.matched_set_key', null)
            ->assertJsonCount(2, 'data.candidates');
    }

    public function test_union_script_hints_aggregates_all_scripts_in_pool()
    {
        $this->createTwoSideSet('TSET-HINT-LAT', 'Latin Only', '100% COTTON', 'MADE IN INDONESIA');
        $this->createTwoSideSet('TSET-HINT-MULTI', 'Export Arab & Cyrillic', 'AR: ١٠٠٪ قطن', 'BG: 100% ПАМУК');

        ActiveReferenceService::syncPool($this->user->id, ['TSET-HINT-LAT', 'TSET-HINT-MULTI'], 'TSET-HINT-LAT');

        $hints = ActiveReferenceService::resolveUnionScriptHints($this->user->id);
        $this->assertNotNull($hints);
        $parts = explode(',', $hints);
        $this->assertContains('latin', $parts);
        $this->assertContains('cyrillic', $parts);
        $this->assertContains('arabic', $parts);
        $this->assertNotContains('el', $parts);
    }

    public function test_checking_session_persists_auto_match_audit_fields()
    {
        [$front,] = $this->createTwoSideSet('TSET-AUDIT-1', 'Audit Ref', '100% COTTON', 'RN 999');

        $session = CheckingSession::create([
            'user_id'          => $this->user->id,
            'reference_id'     => $front->id,
            'batch_code'       => 'CHK-AUDIT-MATCH-01',
            'template_id'      => 'AUTO',
            'template_name'    => 'Audit Ref',
            'template_width'   => 10,
            'template_height'  => 20,
            'total_slots'      => 4,
            'status'           => 'pending',
            'match_mode'       => 'auto_confident',
            'auto_match_score' => 0.9612,
        ]);

        $fresh = $session->fresh();
        $this->assertSame('auto_confident', $fresh->match_mode);
        $this->assertEqualsWithDelta(0.9612, $fresh->auto_match_score, 0.0001);
    }
}
