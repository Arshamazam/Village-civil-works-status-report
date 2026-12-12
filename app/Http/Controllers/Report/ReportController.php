<?php

namespace App\Http\Controllers\Report;

use App\Exports\PeriodProgressExport;
use App\Http\Controllers\Controller;
use App\Mail\DailyReportMail;
use App\Models\DailySummary;
use App\Models\ReportRecipient;
use App\Models\ReportRun;
use App\Models\Setting;
use App\Services\DashboardSummary;
use App\Services\ReportBuilder;
use App\Services\RollupService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ReportController extends Controller
{
    /**
     * Reports hub: list runs, recipients, and generation tools (MAIL-6, RPT-2).
     */
    public function index(Request $request)
    {
        $tz = Setting::get('timezone', 'Asia/Karachi');
        $availableDates = DailySummary::orderBy('report_date', 'desc')->pluck('report_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique();

        $selectedDate = $request->get('date', $availableDates->first() ?? Carbon::now($tz)->toDateString());

        $reportRuns = ReportRun::with('tehsil')
            ->latest('id')
            ->take(20)
            ->get();

        $recipients = ReportRecipient::with('tehsil')->orderBy('name')->get();

        return view('reports.index', compact(
            'availableDates',
            'selectedDate',
            'reportRuns',
            'recipients'
        ));
    }

    /**
     * View daily mobilization report in browser as HTML (RPT-2).
     */
    public function showHtml(string $date, RollupService $rollupService, DashboardSummary $dashboardSummary)
    {
        $summaryRecord = DailySummary::where(function ($q) use ($date) {
            $q->where('report_date', $date)->orWhere('report_date', 'like', "$date%");
        })->first();

        if (! $summaryRecord) {
            $payload = $rollupService->execute($date);
        } else {
            $payload = $summaryRecord->payload;
        }

        ['priorityDisplay' => $priorityDisplay, 'dashStats' => $dashStats] = $dashboardSummary->build($payload, $date);

        return view('reports.daily', compact('payload', 'date', 'priorityDisplay', 'dashStats'));
    }

    /**
     * Download or stream the generated PDF report (RPT-1, RPT-2).
     */
    public function downloadPdf(string $date, Request $request, ReportBuilder $reportBuilder)
    {
        $tehsilId = $request->get('tehsil_id') ? (int) $request->get('tehsil_id') : null;
        $filters = array_filter([
            'phase' => $request->get('phase'),
            'tehsil' => $request->get('tehsil'),
            'contractor' => $request->get('contractor'),
            'village' => $request->get('village'),
        ]);
        $result = $reportBuilder->buildDailyPdf($date, $tehsilId, $filters);

        return response($result['content'])
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', "inline; filename=\"{$result['filename']}\"");
    }

    /**
     * Trigger immediate generation and email dispatch (MAIL-6).
     */
    public function sendNow(Request $request)
    {
        $date = $request->input('date', Carbon::now()->toDateString());

        Artisan::call('report:daily', [
            'date' => $date,
            '--force' => true,
        ]);

        return redirect()->back()->with('success', "Daily report for {$date} queued for immediate delivery.");
    }

    /**
     * Resend report to a custom recipient email (MAIL-6).
     */
    public function resend(Request $request, ReportBuilder $reportBuilder, RollupService $rollupService)
    {
        $request->validate([
            'email' => 'required|email',
            'date' => 'required|date',
        ]);

        $date = $request->input('date');
        $email = $request->input('email');

        $summaryRecord = DailySummary::where(function ($q) use ($date) {
            $q->where('report_date', $date)->orWhere('report_date', 'like', "$date%");
        })->first();

        $payload = $summaryRecord ? $summaryRecord->payload : $rollupService->execute($date);
        $pdfResult = $reportBuilder->buildDailyPdf($date);

        try {
            Mail::to($email)->queue(
                new DailyReportMail($payload, $date, $pdfResult['full_path'], $pdfResult['filename'])
            );
        } catch (TransportExceptionInterface $e) {
            report($e);

            return redirect()->back()->with('error', "Report for {$date} could not be sent to {$email}: the mail server rejected the connection. Check the mail settings (MAIL_USERNAME / MAIL_PASSWORD in .env).");
        }

        return redirect()->back()->with('success', config('queue.default') === 'sync'
            ? "Report for {$date} sent to {$email}."
            : "Report for {$date} successfully queued to {$email}.");
    }

    /**
     * Download a combined weekly or monthly progress report (.xlsx / .csv): every register row
     * for every day in the selected period, so nothing is summarised or left out.
     */
    public function exportPeriod(Request $request, ReportBuilder $reportBuilder)
    {
        $validated = $request->validate([
            'period_type' => ['required', 'in:week,month'],
            'week' => ['required_if:period_type,week', 'nullable', 'regex:/^\d{4}-W\d{2}$/'],
            'month' => ['required_if:period_type,month', 'nullable', 'regex:/^\d{4}-\d{2}$/'],
            'format' => ['nullable', 'in:xlsx,csv'],
            'phase' => ['nullable', 'string', 'max:50'],
            'tehsil' => ['nullable', 'string', 'max:100'],
            'contractor' => ['nullable', 'string', 'max:255'],
            'village' => ['nullable', 'string', 'max:255'],
        ]);

        $tz = Setting::get('timezone', 'Asia/Karachi');
        $today = Carbon::now($tz)->startOfDay();

        if ($validated['period_type'] === 'week') {
            [$isoYear, $isoWeek] = explode('-W', $validated['week']);
            $start = Carbon::now($tz)->setISODate((int) $isoYear, (int) $isoWeek, 1)->startOfDay();
            $end = Carbon::now($tz)->setISODate((int) $isoYear, (int) $isoWeek, 7)->startOfDay();
            $periodLabel = "Week_{$isoWeek}_{$isoYear}";
        } else {
            $start = Carbon::parse($validated['month'].'-01', $tz)->startOfMonth();
            $end = $start->copy()->endOfMonth()->startOfDay();
            $periodLabel = $start->format('F_Y');
        }

        if ($start->greaterThan($today)) {
            throw ValidationException::withMessages([
                'period_type' => ['The selected period is entirely in the future; there is no data to report yet.'],
            ]);
        }

        $end = $end->greaterThan($today) ? $today : $end;

        $filters = array_filter($request->only(['phase', 'tehsil', 'contractor', 'village']));

        $rows = collect();
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $rows = $rows->concat($reportBuilder->allRegisterRowsForDate($cursor->toDateString(), $filters));
            $cursor->addDay();
        }

        $format = $validated['format'] ?? 'xlsx';
        $filename = "PRSWSSP_{$periodLabel}_Report".($format === 'csv' ? '.csv' : '.xlsx');

        try {
            return Excel::download(
                new PeriodProgressExport($rows),
                $filename,
                $format === 'csv' ? \Maatwebsite\Excel\Excel::CSV : \Maatwebsite\Excel\Excel::XLSX
            );
        } catch (\Throwable $e) {
            return response()->streamDownload(function () use ($rows) {
                $handle = fopen('php://output', 'w');
                fwrite($handle, "\xEF\xBB\xBF");
                fputcsv($handle, ['Report Date', 'Site Code', 'Village Name', 'Tehsil', 'Package', 'Phase', 'Priority', 'Contractor', 'Day Status', 'Status Description', 'Physical Progress (%)', 'Labour Count', 'Machinery Units', 'Idle Days', 'Blocker Category', 'Idle Reason Code', 'Expected Completion Date', 'Remarks / Required Action']);
                foreach ($rows as $r) {
                    fputcsv($handle, [
                        $r['report_date'] ?? '',
                        $r['site_code'] ?? '',
                        $r['village'] ?? '',
                        $r['tehsil'] ?? '',
                        $r['package'] ?? '—',
                        $r['phase_abbr'] ?? '',
                        $r['group_name'] ?? $r['priority_code'] ?? '',
                        $r['contractor'] ?? 'Unassigned',
                        strtoupper((string) ($r['day_status'] ?? '')),
                        $r['status_label'] ?? '',
                        ($r['physical_progress'] ?? 0).'%',
                        $r['labour'] ?? 0,
                        $r['machinery'] ?? 0,
                        $r['idle_days'] ?? 0,
                        $r['top_level_reason'] ?? '',
                        $r['reason_code'] ?? '',
                        $r['expected_completion_date'] ?? '',
                        $r['remarks'] ?? '',
                    ]);
                }
                fclose($handle);
            }, "PRSWSSP_{$periodLabel}_Report.csv", [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }
    }
}
