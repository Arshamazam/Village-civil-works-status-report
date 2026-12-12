<?php

namespace App\Http\Controllers\Mis;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MisCase;
use App\Models\Site;
use Illuminate\Http\Request;

class MisCaseController extends Controller
{
    public function index()
    {
        $cases = MisCase::with(['site', 'creator'])->latest()->get();
        $sites = Site::orderBy('village_name')->get(['id', 'site_code', 'village_name']);

        return view('mis_cases.index', compact('cases', 'sites'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'site_id' => ['nullable', 'exists:sites,id'],
            'case_type' => ['required', 'in:eot,ipc,vo'],
            'noting_no' => ['required', 'string', 'max:255'],
            'concerned_wing' => ['required', 'string', 'max:255'],
            'remarks' => ['nullable', 'string'],
        ]);

        $misCase = MisCase::create([
            ...$validated,
            'source' => 'manual',
            'status' => 'pending',
            'created_by' => $request->user()->id,
        ]);

        AuditLog::log('created_mis_case', $misCase, null, $misCase->toArray());

        return back()->with('success', 'MIS case recorded.');
    }

    public function update(Request $request, MisCase $misCase)
    {
        $validated = $request->validate([
            'site_id' => ['nullable', 'exists:sites,id'],
            'case_type' => ['required', 'in:eot,ipc,vo'],
            'noting_no' => ['required', 'string', 'max:255'],
            'concerned_wing' => ['required', 'string', 'max:255'],
            'status' => ['required', 'in:pending,resolved'],
            'remarks' => ['nullable', 'string'],
        ]);

        $before = $misCase->toArray();
        $misCase->update($validated);
        AuditLog::log('updated_mis_case', $misCase, $before, $misCase->toArray());

        return back()->with('success', 'MIS case updated.');
    }

    public function destroy(MisCase $misCase)
    {
        $before = $misCase->toArray();
        $misCase->delete();
        AuditLog::log('deleted_mis_case', $misCase, $before, null);

        return back()->with('success', 'MIS case deleted.');
    }
}
