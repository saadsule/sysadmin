@extends('layouts.app')

@section('title', 'Request Trip — FCCP Transport')

@section('content')
    @php
        $minDepartureCarbon = now()->addMinutes(30)->startOfMinute();
        $minDepartureAt = $minDepartureCarbon->format('Y-m-d\TH:i');
        $minReturnAt = now()->startOfMinute()->format('Y-m-d\TH:i');
        $hasOldDeparture = filled(old('departure_at'));
        $isRoundTrip = (bool) old('is_round_trip', filled(old('return_at')));
        $defaultDepartureAt = $minDepartureAt;

        if ($hasOldDeparture) {
            try {
                $parsedOld = now()->parse(old('departure_at'))->startOfMinute();
                $defaultDepartureAt = $parsedOld->lt($minDepartureCarbon)
                    ? $minDepartureAt
                    : $parsedOld->format('Y-m-d\TH:i');
            } catch (\Throwable $e) {
                $defaultDepartureAt = $minDepartureAt;
            }
        }
    @endphp

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-2xl bg-white border border-slate-200 p-6 shadow-xs">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Trip Requisition</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Request Official Transport</h1>
            <p class="mt-0.5 text-xs text-slate-500">Submit a vehicle and driver dispatch request for FCCP official duty.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 transition self-start sm:self-auto">
            &larr; Back to Trips &amp; Dispatch
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Full-Width Main Form -->
        <section class="lg:col-span-8 rounded-2xl bg-white border border-slate-200 p-6 sm:p-8 shadow-xs">
            <h2 class="text-base font-bold text-slate-900 pb-4 border-b border-slate-100">Duty &amp; Route Details</h2>

            <form id="trip-request-form" method="POST" action="{{ route('trips.store') }}" class="mt-5 space-y-5">
                @csrf

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Purpose of Duty</label>
                    <input
                        type="text"
                        name="purpose"
                        value="{{ old('purpose') }}"
                        required
                        placeholder="e.g., Registry Dispatch to Supreme Court / Bench Protocol"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                    >
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pickup Location</label>
                        <input
                            type="text"
                            name="pickup_location"
                            value="{{ old('pickup_location', 'FCCP Court House, Constitution Ave') }}"
                            required
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                        >
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Drop Location</label>
                        <input
                            type="text"
                            name="drop_location"
                            value="{{ old('drop_location') }}"
                            required
                            placeholder="e.g., Ministry of Law, Pak Secretariat"
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                        >
                    </div>
                </div>

                <div class="pt-1">
                    <label class="inline-flex items-center gap-2.5 text-xs font-semibold text-slate-800 cursor-pointer select-none">
                        <input
                            id="round-trip-checkbox"
                            type="checkbox"
                            name="is_round_trip"
                            value="1"
                            @checked($isRoundTrip)
                            class="h-4 w-4 rounded border-slate-300 text-emerald-900 focus:ring-emerald-700 cursor-pointer"
                        >
                        <span>Round Trip (Check to specify Expected Return date &amp; time)</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Departure Date &amp; Time</label>
                        <input
                            id="departure-at-input"
                            type="datetime-local"
                            name="departure_at"
                            min="{{ $minDepartureAt }}"
                            value="{{ $defaultDepartureAt }}"
                            data-has-old="{{ $hasOldDeparture ? '1' : '0' }}"
                            required
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                        >
                        <p id="departure-lead-time-warning" class="hidden mt-1.5 text-xs font-medium text-rose-700">
                            You cannot request a trip immediately. Please request to book a trip for 30 minutes later or more from the current time.
                        </p>
                    </div>

                    <div id="expected-return-wrap" class="{{ $isRoundTrip ? '' : 'hidden' }}">
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Expected Return</label>
                        <input
                            id="return-at-input"
                            type="datetime-local"
                            name="return_at"
                            min="{{ $minReturnAt }}"
                            value="{{ old('return_at') }}"
                            @disabled(!$isRoundTrip)
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none disabled:bg-slate-100"
                        >
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Operational Notes (Optional)</label>
                    <textarea
                        name="notes"
                        rows="3"
                        placeholder="Any special protocol instructions, passenger count, or luggage/file details..."
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                    >{{ old('notes') }}</textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-3">
                    <a href="{{ route('dashboard') }}" class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-5 py-2.5 text-sm font-semibold text-slate-700 transition">
                        Cancel
                    </a>
                    <button type="submit" class="rounded-xl bg-emerald-900 hover:bg-emerald-800 px-6 py-2.5 text-sm font-semibold text-white transition cursor-pointer">
                        Submit Trip Request
                    </button>
                </div>
            </form>
        </section>

        <!-- Side Panel -->
        <aside class="lg:col-span-4 space-y-6">
            <div class="rounded-2xl bg-white border border-slate-200 p-6 shadow-xs space-y-3">
                <h2 class="text-sm font-bold text-slate-900">How Dispatch Works</h2>
                <ul class="space-y-2.5 text-xs text-slate-600 leading-relaxed">
                    <li><span class="font-semibold text-slate-900">1. Request Submitted:</span> Your trip is logged as <span class="font-semibold text-amber-800">Pending</span> for Transport Administrator review.</li>
                    <li><span class="font-semibold text-slate-900">2. Vehicle &amp; Driver Assigned:</span> An available vehicle and driver are assigned, moving the trip to <span class="font-semibold text-blue-800">Approved</span>.</li>
                    <li><span class="font-semibold text-slate-900">3. Duty Execution:</span> The assigned driver starts and completes the trip, freeing the vehicle and driver for next duty.</li>
                </ul>
            </div>

            <div class="rounded-2xl bg-emerald-950 text-white p-6 shadow-xs space-y-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-amber-300">Requester Profile</p>
                <p class="text-sm font-bold">{{ auth()->user()->name }}</p>
                <p class="text-xs text-emerald-200">{{ auth()->user()->email }}</p>
                <p class="pt-1 text-[11px] font-semibold uppercase tracking-wider text-emerald-300">Role: {{ auth()->user()->role }}</p>
            </div>
        </aside>
    </div>

    <script>
        (() => {
            const form = document.getElementById('trip-request-form');
            const roundTripCheckbox = document.getElementById('round-trip-checkbox');
            const returnWrap = document.getElementById('expected-return-wrap');
            const depInput = document.getElementById('departure-at-input');
            const retInput = document.getElementById('return-at-input');
            const warningEl = document.getElementById('departure-lead-time-warning');
            if (!form || !depInput) return;

            const leadTimeMessage = 'You cannot request a trip immediately. Please request to book a trip for 30 minutes later or more from the current time.';

            const formatLocalDateTime = (dateObj) => {
                const pad = (n) => String(n).padStart(2, '0');
                return `${dateObj.getFullYear()}-${pad(dateObj.getMonth() + 1)}-${pad(dateObj.getDate())}T${pad(dateObj.getHours())}:${pad(dateObj.getMinutes())}`;
            };

            const toMinuteEpochMs = (dateOrValue) => {
                const d = typeof dateOrValue === 'string' ? new Date(dateOrValue) : dateOrValue;
                if (!(d instanceof Date) || Number.isNaN(d.getTime())) return NaN;
                return Math.floor(d.getTime() / 60000) * 60000;
            };

            const getPlus30MinFormatted = () => formatLocalDateTime(new Date(Date.now() + 30 * 60 * 1000));
            const getNowFormatted = () => formatLocalDateTime(new Date());

            const isLessThan30MinAhead = () => {
                if (!depInput.value) return true;
                const chosenMinuteMs = toMinuteEpochMs(depInput.value);
                const minMinuteMs = toMinuteEpochMs(new Date(Date.now() + 30 * 60 * 1000));
                return Number.isNaN(chosenMinuteMs) || chosenMinuteMs < minMinuteMs;
            };

            const syncReturnMin = () => {
                if (!retInput) return;
                const nowMin = getNowFormatted();
                const depVal = depInput.value;
                retInput.min = depVal && depVal > nowMin ? depVal : nowMin;
            };

            const syncRoundTripVisibility = () => {
                const isRoundTrip = Boolean(roundTripCheckbox?.checked);
                returnWrap?.classList.toggle('hidden', !isRoundTrip);

                if (retInput) {
                    retInput.disabled = !isRoundTrip;
                    retInput.required = isRoundTrip;
                    if (!isRoundTrip) {
                        retInput.value = '';
                    } else {
                        syncReturnMin();
                        if (!retInput.value && depInput.value) {
                            retInput.value = depInput.value;
                        }
                    }
                }
            };

            const syncWarningVisibility = () => {
                const invalidLeadTime = isLessThan30MinAhead();
                warningEl?.classList.toggle('hidden', !invalidLeadTime);
                depInput.classList.toggle('border-rose-500', invalidLeadTime);
                depInput.classList.toggle('border-slate-300', !invalidLeadTime);
            };

            let userEditedDeparture = false;

            const syncTimeBoundsAndDefaults = () => {
                const plus30 = getPlus30MinFormatted();
                depInput.min = plus30;

                const hasOld = depInput.dataset.hasOld === '1';
                if (!hasOld && !userEditedDeparture) {
                    depInput.value = plus30;
                }

                syncReturnMin();
                syncWarningVisibility();
            };

            roundTripCheckbox?.addEventListener('change', syncRoundTripVisibility);

            depInput.addEventListener('input', () => {
                userEditedDeparture = true;
                syncReturnMin();
                syncWarningVisibility();
            });

            depInput.addEventListener('change', () => {
                userEditedDeparture = true;
                syncReturnMin();
                syncWarningVisibility();
            });

            syncRoundTripVisibility();
            syncTimeBoundsAndDefaults();
            setInterval(syncTimeBoundsAndDefaults, 30000);

            form.addEventListener('submit', async (event) => {
                syncTimeBoundsAndDefaults();
                syncRoundTripVisibility();

                if (isLessThan30MinAhead()) {
                    event.preventDefault();
                    syncWarningVisibility();

                    if (typeof Swal !== 'undefined') {
                        await Swal.fire({
                            title: '30-Minute Advance Notice Required',
                            text: leadTimeMessage,
                            icon: 'warning',
                            confirmButtonColor: '#064e3b',
                        });
                    } else {
                        alert(leadTimeMessage);
                    }

                    depInput.focus();
                }
            });
        })();
    </script>
@endsection