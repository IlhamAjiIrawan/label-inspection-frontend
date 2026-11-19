<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class UserManagementTest extends TestCase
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
                'username'  => 'admin_test',
                'email'     => 'admin_test@example.com',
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
                'username'  => 'operator_test',
                'email'     => 'operator_test@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );
        $this->operator->role = 'operator';
        $this->operator->is_active = true;
        $this->operator->save();
    }

    public function test_login_returns_role_and_active_status()
    {
        $response = $this->postJson('/api/login', ['nik' => '000000001']);
        $response->assertStatus(200)
                 ->assertJsonStructure(['token', 'user' => ['id', 'name', 'nik', 'role', 'is_active']])
                 ->assertJsonPath('user.role', 'admin')
                 ->assertJsonPath('user.is_active', true);
    }

    public function test_inactive_user_cannot_login()
    {
        $this->operator->is_active = false;
        $this->operator->save();

        $response = $this->postJson('/api/login', ['nik' => '000000002']);
        $response->assertStatus(403)
                 ->assertJsonPath('error', 'account_inactive');
    }

    public function test_admin_can_view_user_list()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
                         ->getJson('/api/users');

        $response->assertStatus(200)
                 ->assertJsonPath('success', true)
                 ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'total']]);
    }

    public function test_operator_forbidden_from_user_management_api()
    {
        $response = $this->actingAs($this->operator, 'sanctum')
                         ->getJson('/api/users');

        $response->assertStatus(403)
                 ->assertJsonPath('error', 'forbidden_role');
    }

    public function test_admin_can_create_user_with_9_digit_nik()
    {
        $newNik = '888777666';
        User::where('nik', $newNik)->delete();

        $response = $this->actingAs($this->admin, 'sanctum')
                         ->postJson('/api/users', [
                             'name'      => 'Budi Operator Baru',
                             'nik'       => $newNik,
                             'role'      => 'operator',
                             'is_active' => true,
                         ]);

        $response->assertStatus(201)
                 ->assertJsonPath('success', true)
                 ->assertJsonPath('data.nik', $newNik)
                 ->assertJsonPath('data.role', 'operator');

        $this->assertDatabaseHas('users', ['nik' => $newNik, 'role' => 'operator']);
    }

    public function test_create_user_validation_rejects_invalid_nik()
    {
        // 8 digit
        $response = $this->actingAs($this->admin, 'sanctum')
                         ->postJson('/api/users', [
                             'name' => 'Invalid NIK',
                             'nik'  => '12345678',
                             'role' => 'operator',
                         ]);
        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['nik']);

        // non-numeric
        $response = $this->actingAs($this->admin, 'sanctum')
                         ->postJson('/api/users', [
                             'name' => 'Invalid NIK 2',
                             'nik'  => '12345678A',
                             'role' => 'operator',
                         ]);
        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['nik']);
    }

    public function test_admin_can_update_user()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
                         ->putJson('/api/users/' . $this->operator->id, [
                             'name'      => 'Operator Updated Name',
                             'nik'       => $this->operator->nik,
                             'role'      => 'operator',
                             'is_active' => true,
                         ]);

        $response->assertStatus(200)
                 ->assertJsonPath('data.name', 'Operator Updated Name');

        $this->assertDatabaseHas('users', ['id' => $this->operator->id, 'name' => 'Operator Updated Name']);
    }

    public function test_admin_can_toggle_user_active_status()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
                         ->patchJson('/api/users/' . $this->operator->id . '/toggle-active', [
                             'is_active' => false,
                         ]);

        $response->assertStatus(200)
                 ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('users', ['id' => $this->operator->id, 'is_active' => false]);
    }

    public function test_admin_cannot_deactivate_themselves()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
                         ->patchJson('/api/users/' . $this->admin->id . '/toggle-active', [
                             'is_active' => false,
                         ]);

        $response->assertStatus(422)
                 ->assertJsonPath('error', 'cannot_deactivate_self');
    }

    public function test_admin_cannot_delete_themselves()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
                         ->deleteJson('/api/users/' . $this->admin->id);

        $response->assertStatus(422)
                 ->assertJsonPath('error', 'cannot_delete_self');
    }

    public function test_operator_cannot_delete_reference()
    {
        $response = $this->actingAs($this->operator, 'sanctum')
                         ->deleteJson('/api/references/99999');

        $response->assertStatus(403)
                 ->assertJsonPath('error', 'forbidden_role');
    }
}
