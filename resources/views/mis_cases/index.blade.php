@extends('layouts.app', ['title' => 'MIS Case Tracking'])

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="sm:flex sm:items-center sm:justify-between pb-6 border-b border-slate-200">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">MIS Case Tracking</h1>
            <p class="mt-1 text-sm text-slate-500">Track EOT, IPC and VO noting numbers and the wing a case is currently pending in.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mt-6">
        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm" x-data="{ wing: '', customWing: '' }">
            <h2 class="text-base font-bold text-slate-900 mb-4">Add Case</h2>
            <form method="POST" action="{{ route('mis-cases.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase">Case Type</label>
                    <select name="case_type" required class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm text-sm px-3 py-2">
                        <option value="eot">EOT (Extension of Time)</option>
                        <option value="ipc">IPC (Interim Payment Certificate)</option>
                        <option value="vo">VO (Variation Order)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase">Noting No.</label>
                    <input type="text" name="noting_no" required placeholder="e.g. 1234/2026"
                           class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm text-sm px-3 py-2">
                    <p class="mt-1 text-[11px] text-slate-400">Entered manually. Once the MIS lookup is available, this will be fetched automatically and stay editable.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase">Concerned Wing</label>
                    <select x-model="wing" required
                            class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm text-sm px-3 py-2">
                        <option value="">-- Select Wing --</option>
                        <option>Consultant</option>
                        <option>TM/DM</option>
                        <option>QS</option>
                        <option>Engineer</option>
                        <option>CID</option>
                        <option>PD</option>
                        <option>CFO</option>
                        <option value="__other">Other (specify)</option>
                    </select>
                    <input type="text" x-model="customWing" x-show="wing === '__other'" x-cloak placeholder="Enter wing name"
                           class="mt-2 block w-full rounded-lg border-slate-300 shadow-sm text-sm px-3 py-2">
                    <input type="hidden" name="concerned_wing" :value="wing === '__other' ? customWing : wing">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase">Village / Site (optional)</label>
                    <select name="site_id" class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm text-sm px-3 py-2">
                        <option value="">-- Not site-specific --</option>
                        @foreach($sites as $s)
                            <option value="{{ $s->id }}">{{ $s->site_code }} &mdash; {{ $s->village_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase">Remarks</label>
                    <textarea name="remarks" rows="2" placeholder="Optional notes"
                              class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm text-sm px-3 py-2"></textarea>
                </div>
                <button type="submit" class="w-full py-2.5 px-4 rounded-lg bg-slate-900 text-white font-semibold text-sm hover:bg-slate-800 transition">
                    Save Case
                </button>
            </form>
        </div>

        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-hidden shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase">
                    <tr>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Noting No.</th>
                        <th class="px-4 py-3">Concerned Wing</th>
                        <th class="px-4 py-3">Village / Site</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($cases as $case)
                    <tr>
                        <td class="px-4 py-3 font-bold text-slate-900 uppercase">{{ $case->case_type }}</td>
                        <td class="px-4 py-3 font-mono text-slate-700">{{ $case->noting_no }}</td>
                        <td class="px-4 py-3 text-slate-700">
                            {{ $case->concerned_wing }}
                            <span class="ml-1 text-[10px] uppercase font-semibold {{ $case->source === 'api' ? 'text-emerald-600' : 'text-slate-400' }}">({{ $case->source }})</span>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $case->site?->village_name ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('mis-cases.update', $case) }}" class="inline-flex items-center gap-2">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="case_type" value="{{ $case->case_type }}">
                                <input type="hidden" name="noting_no" value="{{ $case->noting_no }}">
                                <input type="hidden" name="concerned_wing" value="{{ $case->concerned_wing }}">
                                <select name="status" onchange="this.form.submit()"
                                        class="text-[11px] font-bold rounded-lg border-slate-300 px-2 py-1 {{ $case->status === 'resolved' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                    <option value="pending" {{ $case->status === 'pending' ? 'selected' : '' }}>Pending</option>
                                    <option value="resolved" {{ $case->status === 'resolved' ? 'selected' : '' }}>Resolved</option>
                                </select>
                            </form>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('mis-cases.destroy', $case) }}" onsubmit="return confirm('Delete this MIS case?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-rose-600 hover:text-rose-800 font-semibold">Delete</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-slate-400">No MIS cases recorded yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
