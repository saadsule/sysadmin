@extends('layouts.app')

@section('title', 'Vehicles & Drivers — FCCP Transport')

@section('content')
    <!-- 1. Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-2xl bg-white border border-slate-200 p-6 shadow-xs">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">{{ ucfirst(auth()->user()->role) }} Fleet Control</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Vehicles, Service &amp; Issue Log</h1>
            <p class="mt-0.5 text-xs text-slate-500">Add, update, or remove FCCP vehicles and track tuning schedules and mechanical issues.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 transition self-start sm:self-auto">
            &larr; Back to Trips &amp; Dispatch
        </a>
    </div>

    <!-- 2. Add New Vehicle Card -->
    <div class="rounded-2xl bg-white border border-slate-200 p-6 shadow-xs">
        <h2 class="text-base font-bold text-slate-900 pb-4 border-b border-slate-100">Add New Vehicle</h2>

        <form method="POST" action="{{ route('vehicles.store') }}" class="mt-4 space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Vehicle Name</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g., Protocol Sedan 01" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Vehicle Type</label>
                    <div class="relative">
                        <select name="vehicle_type" required class="w-full appearance-none rounded-lg border border-slate-300 bg-white pl-3 pr-8 py-2 text-xs font-semibold text-slate-900 focus:border-emerald-700 focus:outline-none">
                            @foreach (['Sedan', 'SUV', 'Coaster / Van', 'Double Cabin', 'Hatchback', 'Other'] as $type)
                                <option value="{{ $type }}" @selected(old('vehicle_type', 'Sedan') === $type)>{{ $type }}</option>
                            @endforeach
                        </select>
                        <svg class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                        </svg>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Model Name</label>
                    <input type="text" name="model_name" value="{{ old('model_name') }}" placeholder="e.g., Corolla Grande 2024" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Color</label>
                    <input type="text" name="color" value="{{ old('color') }}" placeholder="e.g., Silver / White" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Registration No.</label>
                    <input type="text" name="registration_number" value="{{ old('registration_number') }}" required placeholder="e.g., ICT-901" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Seating Capacity</label>
                    <input type="number" name="capacity" value="{{ old('capacity', 4) }}" min="1" max="100" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-3 border-t border-slate-100 items-end">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Last Service / Tuning Done</label>
                    <input type="date" name="last_service_date" value="{{ old('last_service_date') }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Next Service / Tuning</label>
                    <input type="date" name="next_service_date" value="{{ old('next_service_date') }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>

                <div class="pb-1">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                        <input id="new-vehicle-has-issue" type="checkbox" name="has_issue" value="1" @checked(old('has_issue')) class="rounded border-slate-300 text-emerald-900 focus:ring-emerald-700">
                        <span>Vehicle Having Some Issue</span>
                    </label>
                </div>

                <div id="new-vehicle-issue-wrap" class="{{ old('has_issue') ? '' : 'hidden' }}">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Issue Details</label>
                    <input type="text" name="issue_notes" value="{{ old('issue_notes') }}" placeholder="e.g., Brake pad squeak / AC gas" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-emerald-900 hover:bg-emerald-800 px-5 py-2 text-xs font-semibold text-white transition cursor-pointer">
                    + Add Vehicle
                </button>
            </div>
        </form>
    </div>

    <!-- 3. Vehicles Table -->
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="py-3.5 px-4">Vehicle &amp; Reg #</th>
                        <th class="py-3.5 px-4">Type, Model &amp; Color</th>
                        <th class="py-3.5 px-4">Last &amp; Next Tuning</th>
                        <th class="py-3.5 px-4">Issue &amp; Status</th>
                        <th class="py-3.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($vehicles as $v)
                        <tr class="hover:bg-slate-50/70 align-middle">
                            <td class="py-3.5 px-4">
                                <p class="font-semibold text-slate-900">{{ $v->name }}</p>
                                <p class="text-xs text-slate-500">{{ $v->registration_number }} &middot; {{ $v->capacity }} seats</p>
                            </td>
                            <td class="py-3.5 px-4 text-xs">
                                <p class="font-semibold text-slate-800">{{ $v->vehicle_type ?: '—' }}</p>
                                <p class="text-slate-500">{{ $v->model_name ?: 'Model N/A' }} &middot; {{ $v->color ?: 'Color N/A' }}</p>
                            </td>
                            <td class="py-3.5 px-4 text-xs">
                                <p class="text-slate-800">Last: <span class="font-medium">{{ $v->last_service_date?->format('d-M-Y') ?: '—' }}</span></p>
                                <p class="text-slate-500 mt-0.5">Next: <span class="font-medium">{{ $v->next_service_date?->format('d-M-Y') ?: '—' }}</span></p>
                            </td>
                            <td class="py-3.5 px-4 text-xs">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase {{ $v->status === 'available' ? 'bg-emerald-100 text-emerald-900' : ($v->status === 'on_trip' ? 'bg-sky-100 text-sky-900' : 'bg-amber-100 text-amber-900') }}">
                                        {{ str_replace('_', ' ', $v->status) }}
                                    </span>
                                    @if ($v->has_issue)
                                        <span class="rounded-full bg-rose-100 text-rose-800 px-2.5 py-0.5 text-[11px] font-bold uppercase">
                                            Has Issue
                                        </span>
                                    @endif
                                </div>
                                @if ($v->has_issue && $v->issue_notes)
                                    <p class="text-rose-700 mt-1">{{ $v->issue_notes }}</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        data-open-vehicle-modal
                                        data-update-url="{{ route('vehicles.update', $v) }}"
                                        data-name="{{ $v->name }}"
                                        data-vehicle-type="{{ $v->vehicle_type }}"
                                        data-model-name="{{ $v->model_name }}"
                                        data-color="{{ $v->color }}"
                                        data-registration-number="{{ $v->registration_number }}"
                                        data-capacity="{{ $v->capacity }}"
                                        data-status="{{ $v->status }}"
                                        data-last-service-date="{{ $v->last_service_date?->format('Y-m-d') }}"
                                        data-next-service-date="{{ $v->next_service_date?->format('Y-m-d') }}"
                                        data-has-issue="{{ $v->has_issue ? '1' : '0' }}"
                                        data-issue-notes="{{ $v->issue_notes }}"
                                        class="rounded-lg bg-emerald-900 hover:bg-emerald-800 px-3 py-1.5 text-xs font-semibold text-white transition cursor-pointer"
                                    >
                                        Edit
                                    </button>

                                    <form method="POST" action="{{ route('vehicles.destroy', $v) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="button"
                                            onclick="window.confirmVehicleDelete(this.form, '{{ addslashes($v->name) }}')"
                                            class="rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-700 transition cursor-pointer"
                                        >
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 px-4 text-center text-xs text-slate-500">No vehicles registered yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Edit Vehicle Modal -->
   <div
    id="edit-vehicle-modal"
    style="background-color: rgba(15, 23, 42, 0.45);"
    class="hidden fixed inset-0 z-[9999] w-screen h-screen flex items-center justify-center overflow-y-auto p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="edit-vehicle-modal-title"
>
        <div class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-xl space-y-5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div>
                    <h2 id="edit-vehicle-modal-title" class="text-lg font-bold text-slate-900">Edit Vehicle</h2>
                    <p class="text-xs text-slate-500">Update vehicle details, tuning schedule, and issue status.</p>
                </div>
                <button type="button" id="close-edit-vehicle-modal" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">
                    &times;
                </button>
            </div>

            <form id="edit-vehicle-form" method="POST" action="" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Vehicle Name</label>
                        <input id="edit-vehicle-name" type="text" name="name" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Vehicle Type</label>
                        <input id="edit-vehicle-type" type="text" name="vehicle_type" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Model Name</label>
                        <input id="edit-vehicle-model-name" type="text" name="model_name" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Color</label>
                        <input id="edit-vehicle-color" type="text" name="color" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Registration No.</label>
                        <input id="edit-vehicle-reg" type="text" name="registration_number" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Capacity</label>
                        <input id="edit-vehicle-capacity" type="number" name="capacity" min="1" max="100" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                        <select id="edit-vehicle-status" name="status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-900 focus:border-emerald-700 focus:outline-none">
                            <option value="available">Available</option>
                            <option value="on_trip">On Trip</option>
                            <option value="maintenance">Maintenance</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-3 border-t border-slate-100">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Last Service / Tuning Done</label>
                        <input id="edit-vehicle-last-service" type="date" name="last_service_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Next Service / Tuning</label>
                        <input id="edit-vehicle-next-service" type="date" name="next_service_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none">
                    </div>
                </div>

                <div class="space-y-3 pt-3 border-t border-slate-100">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                        <input id="edit-vehicle-has-issue" type="checkbox" name="has_issue" value="1" class="rounded border-slate-300 text-emerald-900 focus:ring-emerald-700">
                        <span>Vehicle Having Some Issue</span>
                    </label>

                    <div id="edit-vehicle-issue-wrap" class="hidden">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Issue Details</label>
                        <textarea id="edit-vehicle-issue-notes" name="issue_notes" rows="2" placeholder="Describe the issue or tuning requirement..." class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-700 focus:outline-none"></textarea>
                    </div>
                </div>

                <div class="pt-3 flex items-center justify-end gap-2.5 border-t border-slate-100">
                    <button type="button" id="cancel-edit-vehicle-modal" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-700 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" class="rounded-lg bg-emerald-900 hover:bg-emerald-800 px-5 py-2 text-xs font-semibold text-white transition cursor-pointer">
                        Update Vehicle
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        window.confirmVehicleDelete = async (form, vehicleName) => {
            if (!form) return;

            if (typeof Swal === 'undefined') {
                if (window.confirm(`Delete vehicle "${vehicleName}"?`)) {
                    form.submit();
                }
                return;
            }

            const result = await Swal.fire({
                title: 'Delete Vehicle?',
                text: `Remove "${vehicleName}" from the FCCP fleet?`,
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
            // Add New Vehicle: toggle issue notes
            const newHasIssue = document.getElementById('new-vehicle-has-issue');
            const newIssueWrap = document.getElementById('new-vehicle-issue-wrap');
            if (newHasIssue && newIssueWrap) {
                const syncNewIssue = () => {
                    newIssueWrap.classList.toggle('hidden', !newHasIssue.checked);
                };
                newHasIssue.addEventListener('change', syncNewIssue);
                syncNewIssue();
            }

            // Edit Vehicle Modal
            const modal = document.getElementById('edit-vehicle-modal');
            const closeBtn = document.getElementById('close-edit-vehicle-modal');
            const cancelBtn = document.getElementById('cancel-edit-vehicle-modal');
            const editForm = document.getElementById('edit-vehicle-form');

            const nameInput = document.getElementById('edit-vehicle-name');
            const typeInput = document.getElementById('edit-vehicle-type');
            const modelInput = document.getElementById('edit-vehicle-model-name');
            const colorInput = document.getElementById('edit-vehicle-color');
            const regInput = document.getElementById('edit-vehicle-reg');
            const capacityInput = document.getElementById('edit-vehicle-capacity');
            const statusSelect = document.getElementById('edit-vehicle-status');
            const lastServiceInput = document.getElementById('edit-vehicle-last-service');
            const nextServiceInput = document.getElementById('edit-vehicle-next-service');
            const hasIssueCheckbox = document.getElementById('edit-vehicle-has-issue');
            const issueWrap = document.getElementById('edit-vehicle-issue-wrap');
            const issueNotesInput = document.getElementById('edit-vehicle-issue-notes');

            if (!modal || !editForm) return;

            const syncEditIssue = () => {
                issueWrap?.classList.toggle('hidden', !hasIssueCheckbox?.checked);
            };

            editForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                const label = nameInput?.value.trim() || 'this vehicle';

                if (typeof Swal === 'undefined') {
                    if (window.confirm(`Update vehicle "${label}"?`)) {
                        editForm.submit();
                    }
                    return;
                }

                const result = await Swal.fire({
                    title: 'Update Vehicle?',
                    text: `Save changes for "${label}"?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Update',
                    cancelButtonText: 'Cancel',
                    confirmButtonColor: '#064e3b',
                    cancelButtonColor: '#64748b',
                    reverseButtons: true,
                });

                if (result.isConfirmed) {
                    editForm.submit();
                }
            });

            const closeEditModal = () => {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            };
            
          document.querySelectorAll('[data-open-vehicle-modal]').forEach((btn) => {
    btn.addEventListener('click', () => {
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }

        editForm.action = btn.dataset.updateUrl || '';
        if (nameInput) nameInput.value = btn.dataset.name || '';
        if (typeInput) typeInput.value = btn.dataset.vehicleType || '';
        if (modelInput) modelInput.value = btn.dataset.modelName || '';
        if (colorInput) colorInput.value = btn.dataset.color || '';
        if (regInput) regInput.value = btn.dataset.registrationNumber || '';
        if (capacityInput) capacityInput.value = btn.dataset.capacity || 4;
        if (statusSelect) statusSelect.value = btn.dataset.status || 'available';
        if (lastServiceInput) lastServiceInput.value = btn.dataset.lastServiceDate || '';
        if (nextServiceInput) nextServiceInput.value = btn.dataset.nextServiceDate || '';
        if (hasIssueCheckbox) hasIssueCheckbox.checked = btn.dataset.hasIssue === '1';
        if (issueNotesInput) issueNotesInput.value = btn.dataset.issueNotes || '';

        syncEditIssue();
        document.body.classList.add('overflow-hidden');
        modal.classList.remove('hidden');
    });
});

            hasIssueCheckbox?.addEventListener('change', syncEditIssue);
            closeBtn?.addEventListener('click', () => modal.classList.add('hidden'));
            cancelBtn?.addEventListener('click', () => modal.classList.add('hidden'));
            modal.addEventListener('click', (e) => {
                if (e.target === modal) modal.classList.add('hidden');
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                    modal.classList.add('hidden');
                }
            });
        })();
    </script>
@endsection