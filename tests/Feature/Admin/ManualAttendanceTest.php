<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\OtherCompanyAttendance;
use App\Models\SyncLog;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManualAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $admin;
    protected User $manager;
    protected User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->superAdmin = User::where('email', 'admin@example.com')->first();

        $this->admin = User::factory()->create(['email' => 'ops.admin@example.com']);
        $this->admin->assignRole('admin');

        $this->manager = User::factory()->create(['email' => 'ops.manager@example.com']);
        $this->manager->assignRole('manager');

        $this->regularUser = User::factory()->create(['email' => 'ops.user@example.com']);
        $this->regularUser->assignRole('user');
    }

    public function test_only_super_admin_can_access_manual_attendance_routes(): void
    {
        $this->get('/admin/attendances/manual')->assertRedirect('/login');
        $this->post('/admin/attendances/manual', [])->assertRedirect('/login');
        $this->post('/admin/attendances/manual/push', [])->assertRedirect('/login');

        foreach ([$this->admin, $this->manager, $this->regularUser] as $nonSuper) {
            $this->actingAs($nonSuper)->get('/admin/attendances/manual')->assertStatus(403);
            $this->actingAs($nonSuper)->post('/admin/attendances/manual', [])->assertStatus(403);
            $this->actingAs($nonSuper)->post('/admin/attendances/manual/push', [])->assertStatus(403);
        }

        $this->actingAs($this->superAdmin)
            ->get('/admin/attendances/manual')
            ->assertStatus(200)
            ->assertSee('Manual Attendance Entry');
    }

    public function test_navigation_and_button_visibility_are_restricted_to_super_admin(): void
    {
        $this->actingAs($this->superAdmin)
            ->get('/admin/attendances')
            ->assertStatus(200)
            ->assertSee('Manual Entry')
            ->assertSee('Manual Attendance');

        $this->actingAs($this->admin)
            ->get('/admin/attendances')
            ->assertStatus(200)
            ->assertDontSee('Manual Entry')
            ->assertDontSee('Manual Attendance');
    }

    public function test_super_admin_can_save_manual_attendance_for_roi_and_other_companies(): void
    {
        $roiEmp = Employee::create([
            'employee_id' => 'ROI-1001',
            'card_no' => '21001',
            'first_name' => 'Aarav',
            'last_name' => 'Sharma',
            'email' => 'aarav@roimantra.com',
            'company' => 'ROI Mantra Private Limited',
        ]);

        $otherEmp = Employee::create([
            'employee_id' => 'I2K2-2001',
            'card_no' => '12001',
            'first_name' => 'Neha',
            'last_name' => 'Verma',
            'email' => 'neha@i2k2.com',
            'company' => 'I2K2 Networks Private Limited',
        ]);

        $res1 = $this->actingAs($this->superAdmin)->post('/admin/attendances/manual', [
            'employee_id' => $roiEmp->id,
            'punch_date' => '2026-12-28',
            'show_status' => 'present',
            'check_in_time' => '09:30',
            'check_out_time' => '18:45',
            'notes' => 'Missed biometric punch',
        ]);

        $res1->assertRedirect('/admin/attendances/manual?date=2026-12-28');
        $res1->assertSessionHas('success');

        $this->assertDatabaseHas('attendances', [
            'card_no' => '21001',
            'badgenumber' => 'ROI-1001',
            'check_in_time' => '09:30:00',
            'check_out_time' => '18:45:00',
            'show_status' => 'present',
        ]);

        $res2 = $this->actingAs($this->superAdmin)->post('/admin/attendances/manual', [
            'employee_id' => $otherEmp->id,
            'punch_date' => '2026-12-28',
            'show_status' => 'present',
            'check_in_time' => '10:00',
            'check_out_time' => '19:00',
        ]);

        $res2->assertRedirect('/admin/attendances/manual?date=2026-12-28');
        $res2->assertSessionHas('success');

        $this->assertDatabaseHas('other_company_attendances', [
            'card_no' => '12001',
            'badgenumber' => 'I2K2-2001',
            'employee_name' => 'Neha Verma',
            'company_name' => 'I2K2 Networks Private Limited',
            'show_status' => 'present',
        ]);

        $this->assertEquals(2, SyncLog::where('trigger_type', 'manual_entry')->count());
    }

    public function test_super_admin_can_save_and_push_manual_attendance_to_biometric_server(): void
    {
        $emp = Employee::create([
            'employee_id' => 'ROI-3001',
            'card_no' => '23001',
            'first_name' => 'Vikram',
            'last_name' => 'Rao',
            'email' => 'vikram@roimantra.com',
            'company' => 'ROI Mantra Private Limited',
        ]);

        Http::fake([
            '*update_day_punches_api.php*' => Http::response([
                'status' => 1,
                'message' => 'Attendance punches updated successfully for 2026-12-28.',
                'data' => [
                    'emp_code' => '23001',
                    'duration_formatted' => '09h 00m 00s',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->superAdmin)->post('/admin/attendances/manual', [
            'employee_id' => $emp->id,
            'punch_date' => '2026-12-28',
            'show_status' => 'present',
            'check_in_time' => '09:30',
            'check_out_time' => '18:30',
            'push_to_biometric' => '1',
        ]);

        $response->assertRedirect('/admin/attendances/manual?date=2026-12-28');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('attendances', [
            'card_no' => '23001',
            'show_status' => 'present',
        ]);

        $this->assertDatabaseHas('sync_logs', [
            'trigger_type' => 'manual_entry_push',
            'status' => 'success',
        ]);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'update_day_punches_api.php')
                && $request['emp_code'] === '23001'
                && $request['date'] === '2026-12-28'
                && $request['first_time'] === '2026-12-28 09:30:00'
                && $request['last_time'] === '2026-12-28 18:30:00'
                && $request['terminal_alias'] === 'MANUAL_ENTRY';
        });
    }

    public function test_local_record_is_preserved_when_biometric_server_push_fails(): void
    {
        $emp = Employee::create([
            'employee_id' => 'ROI-3002',
            'card_no' => '23002',
            'first_name' => 'Priya',
            'last_name' => 'Nair',
            'email' => 'priya@roimantra.com',
            'company' => 'ROI Mantra Private Limited',
        ]);

        Http::fake([
            '*update_day_punches_api.php*' => Http::response(['status' => 0, 'message' => 'SQL Error'], 500),
        ]);

        $response = $this->actingAs($this->superAdmin)->post('/admin/attendances/manual', [
            'employee_id' => $emp->id,
            'punch_date' => '2026-12-28',
            'show_status' => 'present',
            'check_in_time' => '10:00',
            'check_out_time' => '19:00',
            'push_to_biometric' => '1',
        ]);

        $response->assertRedirect('/admin/attendances/manual?date=2026-12-28');
        $response->assertSessionHas('warning');

        $this->assertDatabaseHas('attendances', ['card_no' => '23002']);
        $this->assertDatabaseHas('sync_logs', [
            'trigger_type' => 'manual_entry_push',
            'status' => 'failed',
        ]);
    }

    public function test_super_admin_can_push_existing_manual_entry_to_server_via_push_endpoint(): void
    {
        $emp = Employee::create([
            'employee_id' => 'ROI-3003',
            'card_no' => '23003',
            'first_name' => 'Karan',
            'last_name' => 'Mehta',
            'email' => 'karan@roimantra.com',
            'company' => 'ROI Mantra Private Limited',
        ]);

        $attendance = Attendance::create([
            'card_no' => '23003',
            'badgenumber' => 'ROI-3003',
            'punch_date' => '2026-12-28',
            'check_in_datetime' => '2026-12-28 09:15:00',
            'check_in_time' => '09:15:00',
            'check_out_datetime' => '2026-12-28 18:15:00',
            'check_out_time' => '18:15:00',
            'show_status' => 'present',
        ]);

        Http::fake([
            '*update_day_punches_api.php*' => Http::response([
                'status' => 1,
                'message' => 'Attendance punches updated successfully for 2026-12-28.',
            ], 200),
        ]);

        $response = $this->actingAs($this->superAdmin)->post('/admin/attendances/manual/push', [
            'target_table' => 'attendances',
            'record_id' => $attendance->id,
        ]);

        $response->assertRedirect('/admin/attendances/manual?date=2026-12-28');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('sync_logs', [
            'trigger_type' => 'manual_entry_push',
            'status' => 'success',
        ]);
    }

    public function test_absent_entry_time_validation_and_duplicate_overwrite_protection(): void
    {
        $emp = Employee::create([
            'employee_id' => 'ROI-4001',
            'card_no' => null, // No card assigned -> falls back to employee_id
            'first_name' => 'Riya',
            'last_name' => 'Sen',
            'email' => 'riya@roimantra.com',
            'company' => 'ROI Mantra Private Limited',
        ]);

        // Invalid time order
        $invalidTime = $this->actingAs($this->superAdmin)->post('/admin/attendances/manual', [
            'employee_id' => $emp->id,
            'punch_date' => '2026-12-28',
            'show_status' => 'present',
            'check_in_time' => '18:00',
            'check_out_time' => '09:00',
        ]);
        $invalidTime->assertSessionHasErrors('check_out_time');

        // Save absent record
        $absentRes = $this->actingAs($this->superAdmin)->post('/admin/attendances/manual', [
            'employee_id' => $emp->id,
            'punch_date' => '2026-12-28',
            'show_status' => 'absent',
        ]);
        $absentRes->assertSessionHas('success');

        $this->assertDatabaseHas('attendances', [
            'card_no' => 'ROI-4001',
            'badgenumber' => 'ROI-4001',
            'show_status' => 'absent',
            'check_in_time' => null,
            'check_out_time' => null,
        ]);

        // Duplicate without overwrite_existing is rejected
        $dupRes = $this->actingAs($this->superAdmin)->post('/admin/attendances/manual', [
            'employee_id' => $emp->id,
            'punch_date' => '2026-12-28',
            'show_status' => 'present',
            'check_in_time' => '09:30',
        ]);
        $dupRes->assertSessionHas('error');
        $this->assertDatabaseHas('attendances', [
            'card_no' => 'ROI-4001',
            'show_status' => 'absent',
        ]);

        // With overwrite_existing = 1, updates cleanly
        $overwriteRes = $this->actingAs($this->superAdmin)->post('/admin/attendances/manual', [
            'employee_id' => $emp->id,
            'punch_date' => '2026-12-28',
            'show_status' => 'present',
            'check_in_time' => '09:30',
            'check_out_time' => '18:30',
            'overwrite_existing' => '1',
        ]);
        $overwriteRes->assertSessionHas('success');
        $this->assertDatabaseHas('attendances', [
            'card_no' => 'ROI-4001',
            'show_status' => 'present',
            'check_in_time' => '09:30:00',
            'check_out_time' => '18:30:00',
        ]);
    }
}
