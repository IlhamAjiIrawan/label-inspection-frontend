<?php

namespace Tests\Feature;

use App\Models\CheckingSession;
use App\Models\Reference;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected $operator;
    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operator = User::firstOrCreate(
            ['nik' => '000000002'],
            [
                'name'      => 'Operator QC 1',
                'username'  => 'operator1',
                'email'     => 'op1_dash_test@example.com',
                'role'      => 'operator',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );
        $this->operator->role = 'operator';
        $this->operator->is_active = true;
        $this->operator->save();

        $this->admin = User::firstOrCreate(
            ['nik' => '000000001'],
            [
                'name'      => 'Admin Label Inspection',
                'username'  => 'admin',
                'email'     => 'admin_dash_test@example.com',
                'role'      => 'admin',
                'is_active' => true,
                'password'  => bcrypt('secret123'),
            ]
        );
        $this->admin->role = 'admin';
        $this->admin->is_active = true;
        $this->admin->save();
    }

    public function test_unauthenticated_request_is_rejected()
    {
        $response = $this->getJson('/api/dashboard/stats');
        $response->assertStatus(401);
    }

    public function test_operator_can_fetch_dashboard_stats()
    {
        $response = $this->actingAs($this->operator, 'sanctum')
            ->getJson('/api/dashboard/stats');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'operator')
            ->assertJsonStructure([
                'success',
                'data' => [
                    'user' => ['id', 'name', 'nik', 'role'],
                    'active_reference',
                    'today_stats' => ['total', 'pass', 'fail', 'pending', 'pass_rate'],
                    'total_references',
                    'recent_sessions',
                ],
            ]);
    }

    public function test_admin_can_fetch_dashboard_stats()
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/dashboard/stats');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'admin');
    }
}
