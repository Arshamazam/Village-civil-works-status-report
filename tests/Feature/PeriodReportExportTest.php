<?php

namespace Tests\Feature;

use App\Exports\PeriodProgressExport;
use App\Models\Contractor;
use App\Models\Package;
use App\Models\Phase;
use App\Models\Priority;
use App\Models\Site;
use App\Models\Tehsil;
use App\Models\User;
use App\Services\RollupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PeriodReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected Site $site;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'Super Admin']);
        $this->superAdmin = User::factory()->create(['is_active' => true, 'force_password_change' => false]);
        $this->superAdmin->assignRole($adminRole);

        $phase = Phase::create(['name' => 'Pilot', 'code' => 'PLT', 'is_active' => true]);
        $tehsil = Tehsil::create(['name' => 'Taunsa', 'district' => 'DG Khan', 'code' => 'TAU']);
        $priority = Priority::create(['code' => 'A', 'name' => 'Priority A', 'deadline' => '2026-10-20', 'colour' => '#EF4444', 'target_days' => 45]);
        $contractor = Contractor::create(['name' => 'Test Contractor']);

        $this->site = Site::create([
            'site_code' => 'PLT-001',
            'village_name' => 'Basti Buzdar',
            'phase_id' => $phase->id,
            'tehsil_id' => $tehsil->id,
            'priority_id' => $priority->id,
            'contractor_id' => $contractor->id,
            'latitude' => 30.701,
            'longitude' => 70.651,
            'status' => 'ongoing',
        ]);

        // Rollups need to exist for the days the period export will walk over.
        $rollup = app(RollupService::class);
        foreach (['2026-10-12', '2026-10-13', '2026-10-14', '2026-10-15', '2026-10-16', '2026-10-17', '2026-10-18'] as $date) {
            $rollup->execute($date);
        }
    }

    public function test_weekly_export_spans_every_day_in_the_selected_week(): void
    {
        Excel::fake();

        $this->actingAs($this->superAdmin)
            ->get('/reports/export/period?period_type=week&week=2026-W42')
            ->assertStatus(200);

        Excel::assertDownloaded('PRSWSSP_Week_42_2026_Report.xlsx', function (PeriodProgressExport $export) {
            $dates = $export->collection()->pluck('report_date')->unique()->sort()->values();

            return $dates->count() === 7
                && $dates->first() === '2026-10-12'
                && $dates->last() === '2026-10-18';
        });
    }

    public function test_monthly_export_includes_contractor_column(): void
    {
        Excel::fake();

        $this->actingAs($this->superAdmin)
            ->get('/reports/export/period?period_type=month&month=2026-10')
            ->assertStatus(200);

        Excel::assertDownloaded('PRSWSSP_October_2026_Report.xlsx', function (PeriodProgressExport $export) {
            $row = $export->collection()->firstWhere('site_code', 'PLT-001');

            return $row !== null && $row['contractor'] === 'Test Contractor';
        });
    }

    public function test_contractor_falls_back_to_package_contractor_when_site_contractor_missing(): void
    {
        $packageContractor = Contractor::create(['name' => 'Package-Level Contractor']);
        $package = Package::create([
            'code' => 'TAU-99',
            'tehsil_id' => $this->site->tehsil_id,
            'phase_id' => $this->site->phase_id,
            'contractor_id' => $packageContractor->id,
        ]);

        $this->site->update(['contractor_id' => null, 'package_id' => $package->id]);

        app(RollupService::class)->execute('2026-10-14');

        Excel::fake();

        $this->actingAs($this->superAdmin)
            ->get('/reports/export/period?period_type=week&week=2026-W42')
            ->assertStatus(200);

        Excel::assertDownloaded('PRSWSSP_Week_42_2026_Report.xlsx', function (PeriodProgressExport $export) {
            $row = $export->collection()
                ->where('site_code', 'PLT-001')
                ->firstWhere('report_date', '2026-10-14');

            return $row !== null && $row['contractor'] === 'Package-Level Contractor';
        });
    }

    public function test_week_param_is_required_for_weekly_period(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->get('/reports/export/period?period_type=week');

        $response->assertSessionHasErrors('week');
    }

    public function test_entirely_future_period_is_rejected(): void
    {
        $farFuture = now()->addYears(5)->format('o-\WW');

        $response = $this->actingAs($this->superAdmin)
            ->get("/reports/export/period?period_type=week&week={$farFuture}");

        $response->assertSessionHasErrors('period_type');
    }
}
