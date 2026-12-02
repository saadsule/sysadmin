@extends('layouts.app')

@section('title', 'Trips & Dispatch — FCCP Transport')

@section('content')
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-2xl bg-white border border-slate-200 p-6 shadow-xs">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Role: {{ ucfirst($user->role) }}</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Trips &amp; Fleet Dispatch</h1>
        </div>
        @if ($user->hasRole('staff', 'administrator', 'superadmin'))
            <a href="{{ route('trips.create') }}" class="rounded-xl bg-emerald-900 hover:bg-emerald-800 px-4 py-2.5 text-xs font-semibold text-white">
                + New Trip Request
            </a>
        @endif
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-white border border-slate-200 p-4">
            <p class="text-xs text-slate-500">Visible Trips</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['totalTrips'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-4">
            <p class="text-xs text-slate-500">Pending Approval</p>
            <p class="mt-1 text-2xl font-bold text-amber-700">{{ $stats['pendingTrips'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-4">
            <p class="text-xs text-slate-500">Approved / Active</p>
            <p class="mt-1 text-2xl font-bold text-emerald-800">{{ $stats['activeTrips'] }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-4">
            <p class="text-xs text-slate-500">Available Vehicles</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['availableVehicles'] }}</p>
        </div>
    </div>

    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="py-3.5 px-4">Departure</th>
                        <th class="py-3.5 px-4">Purpose &amp; Route</th>
                        <th class="py-3.5 px-4">Requested By</th>
                        <th class="py-3.5 px-4">Assigned Vehicle &amp; Driver</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($trips as $trip)
                        <tr class="align-top hover:bg-slate-50/70">
                            <td class="py-4 px-4 whitespace-nowrap text-xs">
                                <p class="font-semibold text-slate-900">{{ $trip->departure_at->format('d-M-Y') }}</p>
                                <p class="text-slate-500">{{ $trip->departure_at->format('h:i A') }}</p>
                            </td>
                            <td class="py-4 px-4">
                                <p class="font-semibold text-slate-900">{{ $trip->purpose }}</p>
                                <p class="text-xs text-slate-500 mt-0.5">{{ $trip->pickup_location }} &rarr; {{ $trip->drop_location }}</p>
                            </td>
                            <td class="py-4 px-4 text-xs text-slate-700">
                                {{ $trip->requester?->name }}
                            </td>
                            <td class="py-4 px-4 text-xs">
                                @if ($trip->vehicle && $trip->driver)
                                    <p class="font-semibold text-slate-900">{{ $trip->vehicle->registration_number }} ({{ $trip->vehicle->make_model }})</p>
                                    <p class="text-slate-500">Driver: {{ $trip->driver->full_name }} ({{ $trip->driver->phone }})</p>
                                @else
                                    <span class="text-slate-400 italic">Not assigned yet</span>
                                @endif
                            </td>
                            <td class="py-4 px-4 whitespace-nowrap">
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase
                                    {{ $trip->status === 'completed' ? 'bg-emerald-100 text-emerald-900' : '' }}
                                    {{ $trip->status === 'approved' || $trip->status === 'in_progress' ? 'bg-blue-100 text-blue-900' : '' }}
                                    {{ $trip->status === 'pending' ? 'bg-amber-100 text-amber-900' : '' }}
                                    {{ $trip->status === 'cancelled' ? 'bg-rose-100 text-rose-900' : '' }}">
                                    {{ str_replace('_', ' ', $trip->status) }}
                                </span>
                            </td>
                            <td class="py-4 px-4 text-right whitespace-nowrap text-xs">
                                @if ($user->hasRole('administrator', 'superadmin') && $trip->status === 'pending')
   <form method="POST" action="{{ route('trips.assign', $trip) }}" class="inline-flex items-center justify-end gap-1.5">
    @csrf
    @method('PUT')

    <div class="relative w-32">
        <select
            name="vehicle_id"
            required
            class="w-full appearance-none rounded-lg border border-slate-300 bg-white pl-2.5 pr-6 py-1.5 text-xs font-medium text-slate-800 truncate focus:border-emerald-700 focus:outline-none"
        >
            <option value="">Vehicle...</option>
            @foreach ($availableVehicles as $v)
                <option value="{{ $v->id }}">{{ $v->registration_number }} ({{ $v->display_name ?? $v->name }})</option>
            @endforeach
        </select>
        <svg class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
        </svg>
    </div>

    <div class="relative w-32">
        <select
            name="driver_id"
            required
            class="w-full appearance-none rounded-lg border border-slate-300 bg-white pl-2.5 pr-6 py-1.5 text-xs font-medium text-slate-800 truncate focus:border-emerald-700 focus:outline-none"
        >
            <option value="">{{ $availableDrivers->isEmpty() ? 'No Driver...' : 'Driver...' }}</option>
            @foreach ($availableDrivers as $d)
                <option value="{{ $d->id }}">{{ $d->full_name ?? $d->user?->name ?? 'Driver' }}</option>
            @endforeach
        </select>
        <svg class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
        </svg>
    </div>

    <button type="submit" class="rounded-lg bg-emerald-900 hover:bg-emerald-800 px-3 py-1.5 text-xs font-semibold text-white transition cursor-pointer shrink-0">
        Assign
    </button>
</form>
                                @elseif ($user->hasRole('driver', 'administrator', 'superadmin') && in_array($trip->status, ['approved', 'in_progress'], true))
                                    <form method="POST" action="{{ route('trips.status', $trip) }}" class="inline-flex items-center gap-1.5">
                                        @csrf
                                        @method('PATCH')
                                        @if ($trip->status === 'approved')
                                            <button type="submit" name="status" value="in_progress" class="rounded-lg bg-blue-700 text-white px-2.5 py-1 font-semibold cursor-pointer">
                                                Start Trip
                                            </button>
                                        @endif
                                        <button type="submit" name="status" value="completed" class="rounded-lg bg-emerald-800 text-white px-2.5 py-1 font-semibold cursor-pointer">
                                            Complete
                                        </button>
                                    </form>
                                @else
                                    <span class="text-slate-400">&mdash;</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 px-4 text-center text-xs text-slate-400">
                                No trips found for your role yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection