<?php

namespace Tests\Feature\Admin;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmployeeApiSyncTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->adminUser = User::where('email', 'admin@example.com')->first();
    }

    public function test_guest_cannot_access_employee_sync_page(): void
    {
        $this->get('/admin/employees/sync')->assertRedirect('/login');
        $this->post('/admin/employees/sync', [])->assertRedirect('/login');
    }

    public function test_user_without_import_permission_cannot_access_employee_sync(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('manager');

        $this->actingAs($manager)->get('/admin/employees/sync')->assertStatus(403);
        $this->actingAs($manager)->post('/admin/employees/sync', [
            'company_id' => 2,
            'sync_mode' => 'all',
        ])->assertStatus(403);
    }

    public function test_sync_page_defaults_to_company_2_and_detects_new_existing_and_conflicts(): void
    {
        Employee::create([
            'user_id' => null,
            'employee_id' => 'ROI-2620',
            'card_no' => '22620',
            'first_name' => 'Rohit',
            'last_name' => 'Rawat',
            'email' => 'rohit.rawat@roimantra.com',
            'company' => 'ROI Mantra Private Limited',
            'company_id' => 2,
        ]);

        Employee::create([
            'user_id' => null,
            'employee_id' => 'ROI-LOCAL',
            'card_no' => '99999',
            'first_name' => 'Local',
            'last_name' => 'Conflict',
            'email' => 'conflict@roimantra.com',
            'company' => 'ROI Mantra Private Limited',
            'company_id' => 2,
        ]);

        Http::fake([
            'https://i2u2.i2k2.in/api/employee_list*' => Http::response([
                [
                    'employee_id' => 'ROI-2629',
                    'card_no' => '0',
                    'first_name' => 'Abhinash',
                    'last_name' => 'Kumar Gond',
                    'email' => 'abhinash@roimantra.com',
                    'company_name' => 'ROI Mantra Private Limited',
                ],
                [
                    'employee_id' => 'roi-2620', // case-insensitive existing match
                    'card_no' => '22620',
                    'first_name' => 'Rohit',
                    'last_name' => 'Singh Rawat',
                    'email' => 'rohit.rawat@roimantra.com',
                    'company_name' => 'ROI Mantra Private Limited',
                ],
                [
                    'employee_id' => 'ROI-CONFLICT',
                    'card_no' => '88888',
                    'first_name' => 'Dup',
                    'last_name' => 'Email',
                    'email' => 'conflict@roimantra.com',
                    'company_name' => 'ROI Mantra Private Limited',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->adminUser)->get('/admin/employees/sync');

        $response->assertStatus(200);
        $response->assertSee('Sync Employees from API');
        $response->assertSee('ROI-2629');
        $response->assertSee('Abhinash Kumar Gond');
        $response->assertSee('Unassigned (API: 0)');
        $response->assertSee('New (1)');
        $response->assertSee('Present (1)');
        $response->assertSee('Conflicts (1)');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'company_id=2')
                && str_contains($request->url(), 'password=254032');
        });
    }

    public function test_admin_can_sync_selected_new_employees_with_zero_card_no_normalized_to_null(): void
    {
        Http::fake([
            'https://i2u2.i2k2.in/api/employee_list*' => Http::response([
                [
                    'employee_id' => 'ROI-2629',
                    'card_no' => '0',
                    'first_name' => 'Abhinash',
                    'last_name' => 'Kumar',
                    'email' => 'Abhinash@roimantra.com',
                    'company_name' => 'ROI Mantra Private Limited',
                ],
                [
                    'employee_id' => 'ROI-2625',
                    'card_no' => '0',
                    'first_name' => 'Avinash',
                    'last_name' => 'Sharma',
                    'email' => 'sharma.avinash@roimantra.com',
                    'company_name' => 'ROI Mantra Private Limited',
                ],
                [
                    'employee_id' => 'ROI-2622',
                    'card_no' => '22622',
                    'first_name' => 'Rishikesh',
                    'last_name' => 'Pandey',
                    'email' => 'rishikesh@roimantra.com',
                    'company_name' => 'ROI Mantra Private Limited',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->adminUser)->post('/admin/employees/sync', [
            'company_id' => 2,
            'sync_mode' => 'selected',
            'employee_ids' => ['ROI-2629', 'ROI-2625'],
        ]);

        $response->assertRedirect('/admin/employees/sync?company_id=2');
        $response->assertSessionHas('success', '2 new employee(s) synced successfully.');

        $this->assertDatabaseHas('employees', [
            'employee_id' => 'ROI-2629',
            'card_no' => null,
            'email' => 'abhinash@roimantra.com',
            'company_id' => 2,
            'user_id' => null,
        ]);

        $this->assertDatabaseHas('employees', [
            'employee_id' => 'ROI-2625',
            'card_no' => null,
            'email' => 'sharma.avinash@roimantra.com',
            'company_id' => 2,
            'user_id' => null,
        ]);

        $this->assertDatabaseMissing('employees', ['employee_id' => 'ROI-2622']);
        $this->assertDatabaseMissing('users', ['email' => 'abhinash@roimantra.com']);
    }

    public function test_admin_can_sync_all_new_employees_while_skipping_existing_and_conflicts(): void
    {
        Employee::create([
            'user_id' => null,
            'employee_id' => 'ROI-EXIST',
            'card_no' => '21000',
            'first_name' => 'Existing',
            'last_name' => 'User',
            'email' => 'existing@roimantra.com',
            'company' => 'ROI Mantra Private Limited',
            'company_id' => 2,
        ]);

        Http::fake([
            'https://i2u2.i2k2.in/api/employee_list*' => Http::response([
                [
                    'employee_id' => 'ROI-EXIST',
                    'card_no' => '21000',
                    'first_name' => 'Existing',
                    'last_name' => 'User',
                    'email' => 'existing@roimantra.com',
                    'company_name' => 'ROI Mantra Private Limited',
                ],
                [
                    'employee_id' => 'ROI-NEW-1',
                    'card_no' => '22901',
                    'first_name' => 'New',
                    'last_name' => 'One',
                    'email' => 'new1@roimantra.com',
                    'company_name' => 'ROI Mantra Private Limited',
                ],
                [
                    'employee_id' => 'ROI-CARD-COLLISION',
                    'card_no' => '21000',
                    'first_name' => 'Card',
                    'last_name' => 'Conflict',
                    'email' => 'collision@roimantra.com',
                    'company_name' => 'ROI Mantra Private Limited',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->adminUser)->post('/admin/employees/sync', [
            'company_id' => 2,
            'sync_mode' => 'all',
        ]);

        $response->assertRedirect('/admin/employees/sync?company_id=2');
        $response->assertSessionHas('success', '1 new employee(s) synced successfully.');

        $this->assertDatabaseHas('employees', [
            'employee_id' => 'ROI-NEW-1',
            'card_no' => '22901',
            'company_id' => 2,
        ]);
        $this->assertDatabaseMissing('employees', ['employee_id' => 'ROI-CARD-COLLISION']);
    }

    public function test_selected_mode_without_ids_returns_error(): void
    {
        $response = $this->actingAs($this->adminUser)->post('/admin/employees/sync', [
            'company_id' => 2,
            'sync_mode' => 'selected',
            'employee_ids' => [],
        ]);

        $response->assertRedirect('/admin/employees/sync?company_id=2');
        $response->assertSessionHas('error');
    }

    public function test_api_http_failure_renders_friendly_error(): void
    {
        Http::fake([
            'https://i2u2.i2k2.in/api/employee_list*' => Http::response('Server Error', 500),
        ]);

        $response = $this->actingAs($this->adminUser)->get('/admin/employees/sync');

        $response->assertStatus(200);
        $response->assertSee('API responded with HTTP status 500.');
    }
}
