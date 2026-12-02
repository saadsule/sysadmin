@extends('layouts.app')

@section('title', 'My Profile — FCCP Transport')

@section('content')
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-2xl bg-white border border-slate-200 p-6 shadow-xs">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Account &amp; Security</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">My Profile</h1>
            <p class="mt-0.5 text-xs text-slate-500">
                @if ($canEditProfile)
                    View your account details, update profile information, and change your password.
                @else
                    View your account details and update your password. Profile edits are restricted to administrators.
                @endif
            </p>
        </div>
        <a href="{{ route('dashboard') }}" class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 transition self-start sm:self-auto">
            &larr; Back to Trips &amp; Dispatch
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Profile Details (Editable by administrator & superadmin; Read-only for staff & driver) -->
        <section class="lg:col-span-6 rounded-2xl bg-white border border-slate-200 p-6 sm:p-8 shadow-xs">
            <div class="flex items-center justify-between gap-2 pb-4 border-b border-slate-100">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Profile Information</h2>
                    <p class="text-xs text-slate-500">
                        {{ $canEditProfile ? 'You have permission to update profile details.' : 'Read-only view for ' . ucfirst($user->role) . ' accounts.' }}
                    </p>
                </div>
                <span class="rounded-full bg-emerald-100 border border-emerald-200 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-emerald-900">
                    {{ $user->role }}
                </span>
            </div>

            @if ($canEditProfile)
                <form method="POST" action="{{ route('profile.update') }}" class="mt-5 space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Full Name</label>
                        <input
                            type="text"
                            name="name"
                            value="{{ old('name', $user->name) }}"
                            required
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                        >
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Email Address</label>
                        <input
                            type="email"
                            name="email"
                            value="{{ old('email', $user->email) }}"
                            required
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                        >
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Phone Number</label>
                        <input
                            type="text"
                            name="phone"
                            value="{{ old('phone', $user->phone) }}"
                            placeholder="+92-300-0000000"
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                        >
                    </div>

                    <div class="pt-2">
                        <button type="submit" class="rounded-xl bg-emerald-900 hover:bg-emerald-800 px-5 py-2.5 text-sm font-semibold text-white transition cursor-pointer">
                            Save Profile Changes
                        </button>
                    </div>
                </form>
            @else
                <dl class="mt-5 space-y-4 text-sm">
                    <div class="rounded-xl bg-slate-50 border border-slate-200/80 px-4 py-3">
                        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Full Name</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">{{ $user->name }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 border border-slate-200/80 px-4 py-3">
                        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Email Address</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">{{ $user->email }}</dd>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="rounded-xl bg-slate-50 border border-slate-200/80 px-4 py-3">
                            <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Phone Number</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900">{{ $user->phone ?: 'Not set' }}</dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-200/80 px-4 py-3">
                            <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Role</dt>
                            <dd class="mt-0.5 font-bold uppercase text-emerald-900">{{ $user->role }}</dd>
                        </div>
                    </div>
                </dl>
            @endif
        </section>

        <!-- Update Password (Available to Every Authenticated User) -->
        <section class="lg:col-span-6 rounded-2xl bg-white border border-slate-200 p-6 sm:p-8 shadow-xs">
            <div class="pb-4 border-b border-slate-100">
                <h2 class="text-base font-bold text-slate-900">Change Password</h2>
                <p class="text-xs text-slate-500">All users can update their own password anytime.</p>
            </div>

            <form method="POST" action="{{ route('profile.password.update') }}" class="mt-5 space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Current Password</label>
                    <input
                        type="password"
                        name="current_password"
                        required
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                    >
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">New Password</label>
                    <input
                        type="password"
                        name="password"
                        required
                        minlength="6"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                    >
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Confirm New Password</label>
                    <input
                        type="password"
                        name="password_confirmation"
                        required
                        minlength="6"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 focus:border-emerald-700 focus:outline-none"
                    >
                </div>

                <div class="pt-2">
                    <button type="submit" class="rounded-xl bg-slate-900 hover:bg-slate-800 px-5 py-2.5 text-sm font-semibold text-white transition cursor-pointer">
                        Update Password
                    </button>
                </div>
            </form>
        </section>
    </div>
@endsection