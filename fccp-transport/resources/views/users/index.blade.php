@extends('layouts.app')

@section('title', 'Users & Roles — FCCP Transport')

@section('content')
<datalist id="fccp-designations">
    <option value="Judge">
    <option value="IT Director">
    <option value="Registrar">
    <option value="Additional Registrar">
    <option value="Deputy Director IT">
    <option value="Protocol Officer">
    <option value="Driver">
</datalist>

    <!-- 1. Page Header Card -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-2xl bg-white border border-slate-200 p-6 shadow-xs">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">{{ ucfirst(auth()->user()->role) }} Access</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">User Profiles, Status &amp; Role Management</h1>
            <p class="mt-0.5 text-xs text-slate-500">Create users, set designations, dates of birth, and driver license details, toggle active status, or delete accounts.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 transition self-start sm:self-auto">
            &larr; Back to Trips &amp; Dispatch
        </a>
    </div>

    <!-- 2. Add New User Card -->
    <div class="rounded-2xl bg-white border border-slate-200 p-6 shadow-xs">
        <h2 class="text-base font-bold text-slate-900 pb-4 border-b border-slate-100">Add New User Account</h2>

        <form method="POST" action="{{ route('users.store') }}" class="mt-4 space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3 items-end">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g., Bilal Ahmed" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Email Address</label>
                    <input type="email" name="email" value="{{ old('email') }}" required placeholder="bilal@fccp.gov.pk" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Phone</label>
                    <input type="text" name="phone" value="{{ old('phone') }}" placeholder="+92-300-..." class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Designation</label>
                    <input
                        type="text"
                        name="designation"
                        list="fccp-designations"
                        value="{{ old('designation') }}"
                        placeholder="e.g., Judge, IT Director"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none"
                    >
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Date of Birth</label>
                    <input type="date" name="dob" value="{{ old('dob') }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Role</label>
                    <div class="relative">
                        <select id="new-user-role" name="role" class="w-full appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 py-2 text-xs font-semibold text-slate-900 focus:border-emerald-700 focus:outline-none">
                            @foreach (['staff', 'administrator', 'driver', 'superadmin'] as $r)
                                <option value="{{ $r }}" @selected(old('role', 'staff') === $r)>{{ ucfirst($r) }}</option>
                            @endforeach
                        </select>
                        <svg class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                        </svg>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Initial Password</label>
                    <input type="password" name="password" required minlength="6" placeholder="Min 6 chars" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>
            </div>

            <!-- Driver-Specific License Fields -->
            <div id="new-driver-license-fields" class="{{ old('role', 'staff') === 'driver' ? '' : 'hidden' }} grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-3 border-t border-slate-100">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Driver License Number</label>
                    <input type="text" name="license_number" value="{{ old('license_number') }}" placeholder="e.g., ICT-DRV-2099" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">License Expiry Date</label>
                    <input type="date" name="license_expiry" value="{{ old('license_expiry') }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-emerald-900 hover:bg-emerald-800 px-5 py-2 text-xs font-semibold text-white transition cursor-pointer">
                    + Create User
                </button>
            </div>
        </form>
    </div>

    <!-- 3. Read-Only Summary Table with Edit Modal Trigger -->
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="py-3.5 px-4">Name</th>
                        <th class="py-3.5 px-4">Email &amp; Phone</th>
                        <th class="py-3.5 px-4">DOB</th>
                        <th class="py-3.5 px-4">Designation</th>
                        <th class="py-3.5 px-4">Role &amp; License</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($users as $u)
                        <tr class="hover:bg-slate-50/70 align-middle">
                            <td class="py-3.5 px-4 font-semibold text-slate-900">
                                {{ $u->name }}
                            </td>
                            <td class="py-3.5 px-4 text-xs">
                                <p class="text-slate-800">{{ $u->email }}</p>
                                <p class="text-slate-500">{{ $u->phone ?: 'No phone' }}</p>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-slate-700 whitespace-nowrap">
                                {{ $u->dob?->format('d-M-Y') ?: '—' }}
                            </td>
                            <td class="py-3.5 px-4 text-xs font-semibold text-slate-800 whitespace-nowrap">
                                {{ $u->designation ?: '—' }}
                            </td>
                            <td class="py-3.5 px-4 text-xs">
                                <span class="font-bold uppercase text-emerald-900">{{ $u->role }}</span>
                                @if ($u->role === 'driver' || $u->license_number)
                                    <p class="text-slate-500 mt-0.5">
                                        Lic: {{ $u->license_number ?: '—' }}
                                        @if ($u->license_expiry)
                                            (Exp: {{ $u->license_expiry->format('d-M-Y') }})
                                        @endif
                                    </p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase {{ $u->is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">
                                    {{ $u->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        data-open-edit-modal
                                        data-update-url="{{ route('users.update', $u) }}"
                                        data-name="{{ $u->name }}"
                                        data-email="{{ $u->email }}"
                                        data-phone="{{ $u->phone }}"
                                        data-designation="{{ $u->designation }}"
                                        data-dob="{{ $u->dob?->format('Y-m-d') }}"
                                        data-role="{{ $u->role }}"
                                        data-license-number="{{ $u->license_number }}"
                                        data-license-expiry="{{ $u->license_expiry?->format('Y-m-d') }}"
                                        class="rounded-lg bg-emerald-900 hover:bg-emerald-800 px-3 py-1.5 text-xs font-semibold text-white transition cursor-pointer"
                                    >
                                        Edit
                                    </button>

                                    @if (auth()->id() !== $u->id)
                                        <form method="POST" action="{{ route('users.status', $u) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button
                                                type="button"
                                                onclick="window.confirmStatusToggle(this.form, '{{ addslashes($u->name) }}', {{ $u->is_active ? 'true' : 'false' }})"
                                                class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition cursor-pointer"
                                            >
                                                {{ $u->is_active ? 'Deactivate' : 'Activate' }}
                                            </button>
                                        </form>

                                        <form method="POST" action="{{ route('users.destroy', $u) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="button"
                                                onclick="window.confirmUserDelete(this.form, '{{ addslashes($u->name) }}')"
                                                class="rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-700 transition cursor-pointer"
                                            >
                                                Delete
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div
        id="edit-user-modal"
        class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-2xs"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-user-modal-title"
    >
        <div id="edit-user-modal-panel" class="w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-6 shadow-xl space-y-5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div>
                    <h2 id="edit-user-modal-title" class="text-lg font-bold text-slate-900">Edit User Account</h2>
                    <p class="text-xs text-slate-500">Update user profile, designation, role, date of birth, and driver license details.</p>
                </div>
                <button
                    type="button"
                    id="close-edit-user-modal"
                    class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                >
                    &times;
                </button>
            </div>

            <form id="edit-user-form" method="POST" action="" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name</label>
                        <input id="edit-user-name" type="text" name="name" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Email Address</label>
                        <input id="edit-user-email" type="email" name="email" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Phone</label>
                        <input id="edit-user-phone" type="text" name="phone" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Designation</label>
                        <input
                            id="edit-user-designation"
                            type="text"
                            name="designation"
                            list="fccp-designations"
                            placeholder="e.g., Judge, IT Director"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none"
                        >
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Date of Birth</label>
                        <input id="edit-user-dob" type="date" name="dob" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Role</label>
                        <div class="relative">
                            <select id="edit-user-role" name="role" class="w-full appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 py-2 text-xs font-semibold text-slate-900 focus:border-emerald-700 focus:outline-none">
                                @foreach (['superadmin', 'administrator', 'staff', 'driver'] as $r)
                                    <option value="{{ $r }}">{{ ucfirst($r) }}</option>
                                @endforeach
                            </select>
                            <svg class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                            </svg>
                        </div>
                    </div>
                </div>

                <div id="edit-driver-license-fields" class="hidden grid-cols-1 sm:grid-cols-2 gap-4 pt-3 border-t border-slate-100">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Driver License Number</label>
                        <input id="edit-user-license-number" type="text" name="license_number" placeholder="e.g., ICT-DRV-1042" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">License Expiry Date</label>
                        <input id="edit-user-license-expiry" type="date" name="license_expiry" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>
                </div>

                <div class="pt-3 flex items-center justify-end gap-2.5 border-t border-slate-100">
                    <button
                        type="button"
                        id="cancel-edit-user-modal"
                        class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 transition cursor-pointer"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="rounded-lg bg-emerald-900 hover:bg-emerald-800 px-5 py-2 text-xs font-semibold text-white transition cursor-pointer"
                    >
                        Update User
                    </button>
                </div>
            </form>
        </div>
    </div>

<script>
    window.confirmStatusToggle = async (form, userName, isCurrentlyActive) => {
        if (!form) return;

        const nextStateLabel = isCurrentlyActive ? 'Inactive' : 'Active';
        const actionLabel = isCurrentlyActive ? 'Deactivate' : 'Activate';

        if (typeof Swal === 'undefined') {
            if (window.confirm(`Change status for ${userName} to ${nextStateLabel}?`)) {
                form.submit();
            }
            return;
        }

        const result = await Swal.fire({
            title: `${actionLabel} User?`,
            text: `Change account status for "${userName}" to ${nextStateLabel}?`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: `Yes, ${actionLabel}`,
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#064e3b',
            cancelButtonColor: '#64748b',
            reverseButtons: true,
        });

        if (result.isConfirmed) {
            form.submit();
        }
    };

    window.confirmUserDelete = async (form, userName) => {
        if (!form) return;

        if (typeof Swal === 'undefined') {
            if (window.confirm(`Permanently delete ${userName}?`)) {
                form.submit();
            }
            return;
        }

        const result = await Swal.fire({
            title: 'Delete User Account?',
            text: `Permanently delete "${userName}"? This action cannot be undone.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, Delete',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#be123c',
            cancelButtonColor: '#64748b',
            reverseButtons: true,
        });

        if (result.isConfirmed) {
            form.submit();
        }
    };

    (() => {
        // Add New User: toggle driver license fields
        const newRoleSelect = document.getElementById('new-user-role');
        const newLicenseBox = document.getElementById('new-driver-license-fields');
        if (newRoleSelect && newLicenseBox) {
            const syncNewLicense = () => {
                newLicenseBox.classList.toggle('hidden', newRoleSelect.value !== 'driver');
            };
            newRoleSelect.addEventListener('change', syncNewLicense);
            syncNewLicense();
        }

        // Edit User Modal logic
        const modal = document.getElementById('edit-user-modal');
        const closeBtn = document.getElementById('close-edit-user-modal');
        const cancelBtn = document.getElementById('cancel-edit-user-modal');
        const editForm = document.getElementById('edit-user-form');

        const nameInput = document.getElementById('edit-user-name');
        const emailInput = document.getElementById('edit-user-email');
        const phoneInput = document.getElementById('edit-user-phone');
        const designationInput = document.getElementById('edit-user-designation');
        const dobInput = document.getElementById('edit-user-dob');
        const roleSelect = document.getElementById('edit-user-role');
        const licenseBox = document.getElementById('edit-driver-license-fields');
        const licenseNumberInput = document.getElementById('edit-user-license-number');
        const licenseExpiryInput = document.getElementById('edit-user-license-expiry');

        if (!modal || !editForm) return;

        editForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const targetName = nameInput?.value.trim() || 'this user';

            window.confirmFormSubmit(editForm, {
                title: 'Update User Account?',
                text: `Save updated profile and role details for "${targetName}"?`,
                icon: 'question',
                confirmButtonText: 'Yes, Update',
            });
        });

        const syncEditLicense = () => {
            const isDriver = roleSelect?.value === 'driver';
            licenseBox?.classList.toggle('hidden', !isDriver);
            licenseBox?.classList.toggle('grid', isDriver);
        };

      const openModal = (btn) => {
    if (modal.parentElement !== document.body) {
        document.body.appendChild(modal);
    }

    editForm.action = btn.dataset.updateUrl || '';
    if (nameInput) nameInput.value = btn.dataset.name || '';
    if (typeInput) typeInput.value = btn.dataset.vehicleType || '';
    if (modelInput) modelInput.value = btn.dataset.modelName || '';
    if (colorInput) colorInput.value = btn.dataset.color || '';
    if (regInput) regInput.value = btn.dataset.registrationNumber || '';
    if (capacityInput) capacityInput.value = btn.dataset.capacity || '4';
    if (statusSelect) statusSelect.value = btn.dataset.status || 'available';
    if (lastServiceInput) lastServiceInput.value = btn.dataset.lastServiceDate || '';
    if (nextServiceInput) nextServiceInput.value = btn.dataset.nextServiceDate || '';
    if (hasIssueCheckbox) hasIssueCheckbox.checked = btn.dataset.hasIssue === '1';
    if (issueNotesInput) issueNotesInput.value = btn.dataset.issueNotes || '';

    syncIssueNotes();
    document.body.classList.add('overflow-hidden');
    modal.classList.remove('hidden');
};

        const closeModal = () => {
            modal.classList.add('hidden');
        };

        document.querySelectorAll('[data-open-edit-modal]').forEach((btn) => {
            btn.addEventListener('click', () => openModal(btn));
        });

        roleSelect?.addEventListener('change', syncEditLicense);
        closeBtn?.addEventListener('click', closeModal);
        cancelBtn?.addEventListener('click', closeModal);

        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });
    })();
</script>
@endsection