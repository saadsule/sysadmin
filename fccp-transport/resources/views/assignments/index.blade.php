@extends('layouts.app')

@section('title', 'Vehicle Assignments — FCCP Transport')

@section('content')
    @php
        $busyVehicleIds = collect($activeVehicleIds ?? [])
            ->merge(
                collect($assignments ?? [])
                    ->where('status', 'active')
                    ->pluck('vehicle_id')
            )
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();
    @endphp

    <!-- 1. Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-2xl bg-white border border-slate-200 p-6 shadow-xs">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">{{ ucfirst(auth()->user()->role) }} Fleet Allocation</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Assign Vehicles &amp; Allocation Register</h1>
            <p class="mt-0.5 text-xs text-slate-500">Assign one or multiple vehicles to any user with or without a driver, set the take-back date, and monitor all active/past allocations.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 transition self-start sm:self-auto">
            &larr; Back to Trips &amp; Dispatch
        </a>
    </div>

    <!-- 2. Assign Vehicle(s) Form Card -->
    <div class="rounded-2xl bg-white border border-slate-200 p-6 shadow-xs">
        <h2 class="text-base font-bold text-slate-900 pb-4 border-b border-slate-100">Assign Vehicle or Multiple Vehicles to User</h2>

        <form id="assign-vehicles-form" method="POST" action="{{ route('assignments.store') }}" class="mt-4 space-y-5">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Assign To User</label>
                    <select id="assign-target-user" name="user_id" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-900 focus:border-emerald-700 focus:outline-none">
                        <option value="">-- Select User --</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}" @selected(old('user_id') == $u->id)>
                                {{ $u->name }}{{ $u->designation ? ' (' . $u->designation . ')' : '' }} — {{ strtoupper($u->role) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Date &amp; Time Assigned</label>
                    <input
                        type="datetime-local"
                        name="assigned_at"
                        value="{{ old('assigned_at', now()->format('Y-m-d\TH:i')) }}"
                        required
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none"
                    >
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Date &amp; Time of Taking Vehicle Back</label>
                    <input
                        type="datetime-local"
                        name="take_back_at"
                        value="{{ old('take_back_at', now()->addDays(1)->format('Y-m-d\TH:i')) }}"
                        required
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none"
                    >
                </div>
            </div>

            <!-- Multiple Vehicles Selection -->
            <div class="pt-3 border-t border-slate-100">
                <label class="block text-xs font-semibold text-slate-700 mb-2">Select Vehicle(s) (One or Multiple)</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                    @foreach ($vehicles as $v)
                        @php
                            $isUnavailable = ($v->status !== 'available') || in_array((int) $v->id, $busyVehicleIds, true);
                            $badgeLabel = in_array((int) $v->id, $busyVehicleIds, true) && $v->status === 'available'
                                ? 'assigned'
                                : str_replace('_', ' ', $v->status);
                        @endphp

                        <label class="flex items-start gap-2.5 rounded-xl border p-3 transition {{ $isUnavailable ? 'border-slate-200 bg-slate-100/80 opacity-65 cursor-not-allowed' : 'border-slate-200 bg-white hover:bg-slate-50 cursor-pointer' }}">
                            <input
                                type="checkbox"
                                name="vehicle_ids[]"
                                value="{{ $v->id }}"
                                @disabled($isUnavailable)
                                @checked(!$isUnavailable && in_array($v->id, old('vehicle_ids', [])))
                                class="mt-0.5 rounded border-slate-300 text-emerald-900 focus:ring-emerald-700 disabled:cursor-not-allowed"
                            >
                            <div class="text-xs">
                                <p class="font-semibold text-slate-900">{{ $v->display_name }}</p>
                                <p class="text-slate-500">
                                    {{ $v->registration_number }}
                                    @if ($v->vehicle_type) &middot; {{ $v->vehicle_type }} @endif
                                    @if ($v->model_name) &middot; {{ $v->model_name }} @endif
                                </p>
                                <span class="inline-block mt-1 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase {{ $isUnavailable ? ($v->status === 'on_trip' ? 'bg-sky-100 text-sky-900' : 'bg-amber-100 text-amber-900') : 'bg-emerald-100 text-emerald-900' }}">
                                    {{ $badgeLabel }}
                                </span>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <!-- With or Without Driver -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-3 border-t border-slate-100 items-start">
                <div class="space-y-2">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                        <input
                            id="assign-with-driver"
                            type="checkbox"
                            name="with_driver"
                            value="1"
                            @checked(old('with_driver'))
                            class="rounded border-slate-300 text-emerald-900 focus:ring-emerald-700"
                        >
                        <span>Assign With Driver (Uncheck for Without Driver)</span>
                    </label>

                 <div id="assign-driver-select-wrap" class="{{ old('with_driver') ? '' : 'hidden' }} pt-1">
    <label class="block text-xs font-semibold text-slate-700 mb-1">Driver Name (Available Drivers Only)</label>
    <select id="assign-driver-id" name="driver_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-900 focus:border-emerald-700 focus:outline-none">
        <option value="">-- Select Driver --</option>
        @foreach ($drivers as $d)
            <option value="{{ $d->id }}" @selected(old('driver_id') == $d->id)>
                {{ $d->name }} @if ($d->license_number) (Lic: {{ $d->license_number }}) @endif
            </option>
        @endforeach
    </select>
    @if ($drivers->isEmpty())
        <p class="mt-1 text-[11px] font-medium text-amber-700">
            All drivers are currently assigned to active vehicles. Mark a vehicle taken back to free a driver.
        </p>
    @endif
</div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Notes / Purpose (Optional)</label>
                    <input type="text" name="notes" value="{{ old('notes') }}" placeholder="e.g., Official duty / Court hearing / Protocol" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>
            </div>

            <div class="flex justify-end pt-2">
                <button type="submit" class="rounded-lg bg-emerald-900 hover:bg-emerald-800 px-5 py-2 text-xs font-semibold text-white transition cursor-pointer">
                    Assign Selected Vehicle(s)
                </button>
            </div>
        </form>
    </div>

    <!-- 3. Assigned Vehicles View Table -->
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-slate-900">Assigned Vehicles Overview</h2>
                <p class="text-xs text-slate-500">Shows which vehicle is assigned to which user, driver status &amp; name, assignment date, and take-back date.</p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="py-3.5 px-4">Vehicle</th>
                        <th class="py-3.5 px-4">Assigned To User</th>
                        <th class="py-3.5 px-4">Driver</th>
                        <th class="py-3.5 px-4">Date Assigned</th>
                        <th class="py-3.5 px-4">Take Back Date</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($assignments as $a)
                        <tr class="hover:bg-slate-50/70 align-middle">
                            <td class="py-3.5 px-4 text-xs">
                                <p class="font-semibold text-slate-900">{{ $a->vehicle?->display_name ?? '—' }}</p>
                                <p class="text-slate-500">{{ $a->vehicle?->registration_number ?? '' }} @if ($a->vehicle?->model_name) &middot; {{ $a->vehicle->model_name }} @endif</p>
                            </td>
                            <td class="py-3.5 px-4 text-xs">
                                <p class="font-semibold text-slate-900">{{ $a->user?->name ?? '—' }}</p>
                                <p class="text-slate-500 uppercase">{{ $a->user?->role ?? '' }}</p>
                            </td>
                            <td class="py-3.5 px-4 text-xs">
                                @if ($a->driver)
                                    <span class="rounded-full bg-emerald-100 text-emerald-900 px-2 py-0.5 text-[10px] font-bold uppercase">With Driver</span>
                                    <p class="font-semibold text-slate-800 mt-1">{{ $a->driver->name }}</p>
                                @else
                                    <span class="rounded-full bg-slate-100 text-slate-700 px-2 py-0.5 text-[10px] font-bold uppercase">Without Driver</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-xs text-slate-700 whitespace-nowrap">
                                {{ $a->assigned_at?->format('d-M-Y h:i A') ?: '—' }}
                            </td>
                            <td class="py-3.5 px-4 text-xs whitespace-nowrap">
                                <p class="font-semibold text-slate-900">{{ $a->take_back_at?->format('d-M-Y h:i A') ?: '—' }}</p>
                                @if ($a->returned_at)
                                    <p class="text-emerald-700 text-[11px]">Taken back: {{ $a->returned_at->format('d-M-Y h:i A') }}</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase {{ $a->status === 'active' ? 'bg-sky-100 text-sky-900' : 'bg-emerald-100 text-emerald-900' }}">
                                    {{ $a->status }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                @if ($a->status === 'active')
                                    <form method="POST" action="{{ route('assignments.return', $a) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="button"
                                            onclick="window.confirmTakeBack(this.form, '{{ addslashes($a->vehicle?->display_name ?? 'Vehicle') }}', '{{ addslashes($a->user?->name ?? 'User') }}')"
                                            class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition cursor-pointer"
                                        >
                                            Mark Taken Back
                                        </button>
                                    </form>
                                @else
                                    <span class="text-xs text-slate-400">Completed</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-6 px-4 text-center text-xs text-slate-500">No vehicle assignments recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <script>
        window.confirmTakeBack = async (form, vehicleName, userName) => {
            if (!form) return;

            if (typeof Swal === 'undefined') {
                if (window.confirm(`Mark "${vehicleName}" assigned to "${userName}" as taken back?`)) {
                    form.submit();
                }
                return;
            }

            const result = await Swal.fire({
                title: 'Mark Vehicle Taken Back?',
                text: `Confirm taking back "${vehicleName}" from "${userName}"?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Yes, Taken Back',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#064e3b',
                cancelButtonColor: '#64748b',
                reverseButtons: true,
            });

            if (result.isConfirmed) {
                form.submit();
            }
        };

        (() => {
            const withDriverCheckbox = document.getElementById('assign-with-driver');
            const driverWrap = document.getElementById('assign-driver-select-wrap');
            const driverSelect = document.getElementById('assign-driver-id');
            const assignForm = document.getElementById('assign-vehicles-form');

            const syncDriverField = () => {
                const enabled = Boolean(withDriverCheckbox?.checked);
                driverWrap?.classList.toggle('hidden', !enabled);
                if (!enabled && driverSelect) {
                    driverSelect.value = '';
                }
            };

            withDriverCheckbox?.addEventListener('change', syncDriverField);
            syncDriverField();

            assignForm?.addEventListener('submit', async (event) => {
                event.preventDefault();

                const checkedVehicles = assignForm.querySelectorAll('input[name="vehicle_ids[]"]:not(:disabled):checked').length;
                if (checkedVehicles === 0) {
                    const withDriverChecked = Boolean(withDriverCheckbox?.checked);
if (withDriverChecked && checkedVehicles > 1) {
    if (typeof Swal !== 'undefined') {
        await Swal.fire({
            title: 'One Driver Per Vehicle',
            text: 'A driver can only be assigned to one vehicle at a time. Select a single vehicle or uncheck "Assign With Driver".',
            icon: 'warning',
            confirmButtonColor: '#064e3b',
        });
    } else {
        alert('A driver can only be assigned to one vehicle at a time.');
    }
    return;
}
                    if (typeof Swal !== 'undefined') {
                        await Swal.fire({
                            title: 'No Available Vehicle Selected',
                            text: 'Please select at least one available vehicle to assign.',
                            icon: 'info',
                            confirmButtonColor: '#064e3b',
                        });
                    } else {
                        alert('Please select at least one available vehicle to assign.');
                    }
                    return;
                }

                if (typeof Swal === 'undefined') {
                    if (window.confirm(`Assign ${checkedVehicles} selected vehicle(s)?`)) {
                        assignForm.submit();
                    }
                    return;
                }

                const result = await Swal.fire({
                    title: 'Confirm Vehicle Assignment?',
                    text: `Assign ${checkedVehicles} selected vehicle(s) with the specified assignment and take-back dates?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Assign',
                    cancelButtonText: 'Cancel',
                    confirmButtonColor: '#064e3b',
                    cancelButtonColor: '#64748b',
                    reverseButtons: true,
                });

                if (result.isConfirmed) {
                    assignForm.submit();
                }
            });
        })();
    </script>
@endsection