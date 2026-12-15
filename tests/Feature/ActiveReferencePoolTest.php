<?php

namespace Tests\Feature;

use App\Models\Reference;
use App\Models\ReferenceOcrResult;
use App\Models\User;
use App\Models\UserActiveReference;
use App\Services\ActiveReferenceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ActiveReferencePoolTest extends TestCase
{
    use DatabaseTransactions;

    protected $userA;
    protected $userB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userA = User::firstOrCreate(
            ['nik' => '000000201'],
            [
                'name'      => 'Pool User A',
                'username'  => 'pool_user_a',
                'email'     => 'pool_a@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );

        $this->userB = User::firstOrCreate(
            ['nik' => '000000202'],
            [
                'name'      => 'Pool User B',
                'username'  => 'pool_user_b',
                'email'     => 'pool_b@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );
    }

    private function makeRefSet(string $setKey, string $name, int $ownerId, bool $withOcr = true): Reference
    {
        $ref = Reference::create([
            'user_id'          => $ownerId,
            'template_id'      => 'AUTO',
            'template_name'    => $name,
            'name'             => $name,
            'template_width'   => 10,
            'template_height'  => 20,
            'image_path'       => 'reference/20261215/1/' . $setKey . '.jpg',
            'filename'         => $setKey . '-front-1.png',
            'session_key'      => $setKey,
            'template_set_key' => $setKey,
            'side'             => 'front',
            'sheet_no'         => 1,
            'sheet_count'      => 1,
            'resolution_w'     => 800,
            'resolution_h'     => 600,
            'filesize'         => 12345,
        ]);

        if ($withOcr) {
            ReferenceOcrResult::create([
                'reference_id'      => $ref->id,
                'user_id'           => $ownerId,
                'original_filename' => $ref->filename,
                'engine'            => 'paddle',
                'cleaned_text'      => 'TEXT FOR ' . $name,
                'status'            => 'success',
            ]);
        }

        return $ref;
    }

    public function test_user_can_add_promote_remove_and_sync_pool_independently()
    {
        $r1 = $this->makeRefSet('TSET-POOL-1', 'Style Alpha Size M', $this->userA->id);
        $r2 = $this->makeRefSet('TSET-POOL-2', 'Style Alpha Size L', $this->userA->id);
        $r3 = $this->makeRefSet('TSET-POOL-3', 'Style Beta Size S', $this->userB->id);

        // Activate r1 as primary via replace mode
        $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/references/activate', ['template_set_key' => 'TSET-POOL-1'])
            ->assertStatus(200);

        // Add r2 and r3 to pool without wiping r1
        $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/references/active-pool', [
                'action'  => 'add',
                'set_key' => 'TSET-POOL-2',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.primary_set_key', 'TSET-POOL-1');

        $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/references/active-pool', [
                'action'       => 'add',
                'set_key'      => 'TSET-POOL-3',
                'make_primary' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.count', 3)
            ->assertJsonPath('data.primary_set_key', 'TSET-POOL-3');

        // User B has independent pool
        $this->actingAs($this->userB, 'sanctum')
            ->postJson('/api/references/activate', ['template_set_key' => 'TSET-POOL-2'])
            ->assertStatus(200);

        $poolB = $this->actingAs($this->userB, 'sanctum')
            ->getJson('/api/references/active-pool')
            ->assertStatus(200);
        $poolB->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.primary_set_key', 'TSET-POOL-2');

        // References index reports in_pool & is_primary accurately for user A
        $idxA = $this->actingAs($this->userA, 'sanctum')
            ->getJson('/api/references?q=TSET-POOL-')
            ->assertStatus(200);
        $idxA->assertJsonPath('meta.active_pool.count', 3)
            ->assertJsonPath('meta.active_pool.primary_set_key', 'TSET-POOL-3');

        // Removing primary (TSET-POOL-3) automatically promotes next remaining (TSET-POOL-1)
        $remRes = $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/references/active-pool', [
                'action'  => 'remove',
                'set_key' => 'TSET-POOL-3',
            ])
            ->assertStatus(200);
        $remRes->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.primary_set_key', 'TSET-POOL-1');

        // Sync pool to exact list with primary
        $syncRes = $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/references/active-pool', [
                'action'          => 'sync',
                'set_keys'        => ['TSET-POOL-2', 'TSET-POOL-3'],
                'primary_set_key' => 'TSET-POOL-2',
            ])
            ->assertStatus(200);
        $syncRes->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.primary_set_key', 'TSET-POOL-2');
    }

    public function test_pool_enforces_max_limit_and_activate_add_mode()
    {
        $keys = [];
        for ($i = 1; $i <= ActiveReferenceService::MAX_ACTIVE_POOL + 1; $i++) {
            $k = 'TSET-LIMIT-' . $i;
            $this->makeRefSet($k, 'Limit Ref ' . $i, $this->userA->id);
            $keys[] = $k;
        }

        // Sync up to MAX_ACTIVE_POOL succeeds
        $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/references/active-pool', [
                'action'   => 'sync',
                'set_keys' => array_slice($keys, 0, ActiveReferenceService::MAX_ACTIVE_POOL),
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.count', ActiveReferenceService::MAX_ACTIVE_POOL);

        // Adding 11th via active-pool or activate(mode=add) returns 422
        $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/references/active-pool', [
                'action'  => 'add',
                'set_key' => $keys[ActiveReferenceService::MAX_ACTIVE_POOL],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'pool_limit_reached');

        $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/references/activate', [
                'template_set_key' => $keys[ActiveReferenceService::MAX_ACTIVE_POOL],
                'mode'             => 'add',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'pool_limit_reached');

        // Default replace mode resets pool to 1
        $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/references/activate', [
                'template_set_key' => $keys[ActiveReferenceService::MAX_ACTIVE_POOL],
            ])
            ->assertStatus(200);

        $this->actingAs($this->userA, 'sanctum')
            ->getJson('/api/references/active-pool')
            ->assertStatus(200)
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.primary_set_key', $keys[ActiveReferenceService::MAX_ACTIVE_POOL]);
    }

    public function test_match_keywords_update_and_cleanup_deleted_set_promotes_pool_member()
    {
        $r1 = $this->makeRefSet('TSET-KW-1', 'Polo M', $this->userA->id);
        $r2 = $this->makeRefSet('TSET-KW-2', 'Polo L', $this->userA->id);

        // Update match_keywords without requiring name
        $this->actingAs($this->userA, 'sanctum')
            ->patchJson('/api/references/' . $r1->id, [
                'match_keywords' => 'SIZE M, POLO-2026',
                'apply_to_set'   => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.match_keywords', 'SIZE M, POLO-2026');

        // Put both in pool with r1 as primary
        ActiveReferenceService::syncPool($this->userA->id, ['TSET-KW-1', 'TSET-KW-2'], 'TSET-KW-1');

        // Simulate deletion of r1 and cleanupDeletedSet
        $r1->delete();
        ActiveReferenceService::cleanupDeletedSet(['TSET-KW-1'], [$r1->id]);

        $pool = ActiveReferenceService::getActivePoolForUser($this->userA->id, false);
        $this->assertSame(1, $pool['count']);
        $this->assertSame('TSET-KW-2', $pool['primary_set_key']);
    }
}
