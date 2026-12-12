<?php

namespace Tests\Feature;

use App\Models\MisCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MisCaseTest extends TestCase
{
    use RefreshDatabase;

    protected User $hqManager;

    protected User $fieldOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'HQ Manager']);
        Role::firstOrCreate(['name' => 'Field Officer']);

        $this->hqManager = User::factory()->create(['is_active' => true, 'force_password_change' => false]);
        $this->hqManager->assignRole('HQ Manager');

        $this->fieldOfficer = User::factory()->create(['is_active' => true, 'force_password_change' => false]);
        $this->fieldOfficer->assignRole('Field Officer');
    }

    public function test_hq_manager_can_view_mis_case_list(): void
    {
        $response = $this->actingAs($this->hqManager)->get('/mis-cases');

        $response->assertStatus(200);
        $response->assertSeeText('MIS Case Tracking');
    }

    public function test_field_officer_cannot_access_mis_cases(): void
    {
        $response = $this->actingAs($this->fieldOfficer)->get('/mis-cases');

        $response->assertStatus(403);
    }

    public function test_hq_manager_can_create_a_manual_mis_case(): void
    {
        $response = $this->actingAs($this->hqManager)->post('/mis-cases', [
            'case_type' => 'ipc',
            'noting_no' => 'NOT-1234/2026',
            'concerned_wing' => 'QS',
            'remarks' => 'Awaiting QS verification.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('mis_cases', [
            'case_type' => 'ipc',
            'noting_no' => 'NOT-1234/2026',
            'concerned_wing' => 'QS',
            'source' => 'manual',
            'status' => 'pending',
            'created_by' => $this->hqManager->id,
        ]);
    }

    public function test_mis_case_requires_noting_no_and_concerned_wing(): void
    {
        $response = $this->actingAs($this->hqManager)->post('/mis-cases', [
            'case_type' => 'eot',
        ]);

        $response->assertSessionHasErrors(['noting_no', 'concerned_wing']);
    }

    public function test_hq_manager_can_update_mis_case_status(): void
    {
        $case = MisCase::factory()->create(['status' => 'pending']);

        $response = $this->actingAs($this->hqManager)->put("/mis-cases/{$case->id}", [
            'case_type' => $case->case_type,
            'noting_no' => $case->noting_no,
            'concerned_wing' => $case->concerned_wing,
            'status' => 'resolved',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('mis_cases', [
            'id' => $case->id,
            'status' => 'resolved',
        ]);
    }

    public function test_hq_manager_can_delete_a_mis_case(): void
    {
        $case = MisCase::factory()->create();

        $response = $this->actingAs($this->hqManager)->delete("/mis-cases/{$case->id}");

        $response->assertRedirect();
        $this->assertDatabaseMissing('mis_cases', ['id' => $case->id]);
    }
}
