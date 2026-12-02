<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAssignment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransportController extends Controller
{
    public function dashboard(Request $request)
    {
        $user = $request->user();

        $tripsQuery = Trip::with(['requester', 'vehicle', 'driver'])->latest('departure_at');

        if ($user->role === 'staff') {
            $tripsQuery->where('requested_by', $user->id);
        } elseif ($user->role === 'driver') {
            $driverId = $user->driverProfile?->id;
            $tripsQuery->where('driver_id', $driverId ?? 0);
        }

        $trips = $tripsQuery->get();

        // Vehicles currently on an active assignment or not available
        $busyVehicleIdsFromAssignments = VehicleAssignment::where('status', 'active')
            ->pluck('vehicle_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $availableVehicles = Vehicle::where('status', 'available')
            ->when(!empty($busyVehicleIdsFromAssignments), fn ($q) => $q->whereNotIn('id', $busyVehicleIdsFromAssignments))
            ->orderBy('name')
            ->get();

        // Ensure active driver users have a corresponding Driver profile record
        $driverUsers = User::where('role', 'driver')
            ->where('is_active', true)
            ->get();

        foreach ($driverUsers as $driverUser) {
            Driver::firstOrCreate(
                ['user_id' => $driverUser->id],
                [
                    'full_name' => $driverUser->name,
                    'phone' => $driverUser->phone ?: 'N/A',
                    'license_number' => $driverUser->license_number ?: ('DRV-' . str_pad((string) $driverUser->id, 4, '0', STR_PAD_LEFT)),
                    'license_expiry' => $driverUser->license_expiry ?? null,
                    'status' => 'available',
                ]
            );
        }

        // Drivers currently assigned to an active vehicle assignment or active trip
        $busyDriverUserIds = VehicleAssignment::where('status', 'active')
            ->whereNotNull('driver_id')
            ->pluck('driver_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $busyDriverProfileIdsFromAssignments = empty($busyDriverUserIds)
            ? []
            : Driver::whereIn('user_id', $busyDriverUserIds)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

        $busyDriverProfileIdsFromTrips = Trip::whereIn('status', ['approved', 'in_progress'])
            ->whereNotNull('driver_id')
            ->pluck('driver_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $excludedDriverIds = array_values(array_unique(array_merge(
            $busyDriverProfileIdsFromAssignments,
            $busyDriverProfileIdsFromTrips
        )));

        $availableDrivers = Driver::with('user')
            ->where('status', 'available')
            ->when(!empty($excludedDriverIds), fn ($q) => $q->whereNotIn('id', $excludedDriverIds))
            ->whereHas('user', fn ($u) => $u->where('is_active', true)->where('role', 'driver'))
            ->orderBy('full_name')
            ->get();

        return view('dashboard', [
            'user' => $user,
            'trips' => $trips,
            'availableVehicles' => $availableVehicles,
            'availableDrivers' => $availableDrivers,
            'stats' => [
                'totalTrips' => $trips->count(),
                'pendingTrips' => $trips->where('status', 'pending')->count(),
                'activeTrips' => $trips->whereIn('status', ['approved', 'in_progress'])->count(),
                'availableVehicles' => $availableVehicles->count(),
            ],
        ]);
    }

    public function createTripPage()
    {
        return view('trips.create');
    }

    public function storeTrip(Request $request)
    {
        $minDeparture = now()->addMinutes(30);

        $validator = Validator::make($request->all(), [
            'purpose' => ['required', 'string', 'max:200'],
            'pickup_location' => ['required', 'string', 'max:200'],
            'drop_location' => ['required', 'string', 'max:200'],
            'departure_at' => ['required', 'date'],
            'return_at' => ['nullable', 'date', 'after_or_equal:departure_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validator->after(function ($validator) use ($request, $minDeparture) {
            if ($request->filled('departure_at')) {
                try {
                    $departure = now()->parse($request->input('departure_at'));
                    if ($departure->lt($minDeparture)) {
                        $validator->errors()->add(
                            'departure_at',
                            'You cannot request a trip immediately. Please book a trip for 30 minutes later or more (at or after ' . $minDeparture->format('d-M-Y h:i A') . ').'
                        );
                    }
                } catch (\Throwable $e) {
                    $validator->errors()->add('departure_at', 'Please enter a valid departure date and time.');
                }
            }
        });

        $data = $validator->validate();

        $data['requested_by'] = $request->user()->id;
        $data['status'] = 'pending';

        Trip::create($data);

        return redirect()->route('dashboard')->with('status', 'Official transport request submitted.');
    }

    public function assignTrip(Request $request, Trip $trip)
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'exists:vehicles,id'],
            'driver_id' => ['required', 'exists:drivers,id'],
        ]);

        DB::transaction(function () use ($data, $trip) {
            $vehicle = Vehicle::where('id', $data['vehicle_id'])->lockForUpdate()->firstOrFail();
            $driver = Driver::where('id', $data['driver_id'])->lockForUpdate()->firstOrFail();

            $vehicleBusyInAssignment = VehicleAssignment::where('vehicle_id', $vehicle->id)
                ->where('status', 'active')
                ->exists();

            if ($vehicle->status !== 'available' || $vehicleBusyInAssignment) {
                throw ValidationException::withMessages([
                    'vehicle_id' => 'This vehicle is already assigned or unavailable.',
                ]);
            }

            $driverBusyInAssignment = $driver->user_id
                ? VehicleAssignment::where('driver_id', $driver->user_id)->where('status', 'active')->exists()
                : false;

            $driverBusyInTrip = Trip::where('driver_id', $driver->id)
                ->whereIn('status', ['approved', 'in_progress'])
                ->where('id', '!=', $trip->id)
                ->exists();

            if ($driver->status !== 'available' || $driverBusyInAssignment || $driverBusyInTrip) {
                throw ValidationException::withMessages([
                    'driver_id' => 'This driver is already assigned to another active vehicle or trip.',
                ]);
            }

            $trip->update([
                'vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'status' => 'approved',
            ]);

            $vehicle->update(['status' => 'on_trip']);
            $driver->update(['status' => 'on_duty']);
        });

        return back()->with('status', "Assigned vehicle and driver to Trip #{$trip->id}.");
    }

    public function updateTripStatus(Request $request, Trip $trip)
    {
        $data = $request->validate([
            'status' => ['required', 'in:in_progress,completed,cancelled'],
        ]);

        $user = $request->user();
        if ($user->role === 'driver' && $trip->driver_id !== $user->driverProfile?->id) {
            abort(403, 'You can only update trips assigned to you.');
        }

        $trip->update(['status' => $data['status']]);

        if (in_array($data['status'], ['completed', 'cancelled'], true)) {
            if ($trip->vehicle_id) {
                Vehicle::where('id', $trip->vehicle_id)->update(['status' => 'available']);
            }
            if ($trip->driver_id) {
                Driver::where('id', $trip->driver_id)->update(['status' => 'available']);
            }
        }

        return back()->with('status', "Trip #{$trip->id} marked as " . str_replace('_', ' ', $data['status']) . '.');
    }

    public function fleetPage()
    {
        return view('fleet.index', [
            'vehicles' => Vehicle::latest()->get(),
            'drivers' => Driver::with('user')->latest()->get(),
            'driverUsers' => User::where('role', 'driver')->doesntHave('driverProfile')->get(),
        ]);
    }

    public function storeDriver(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'exists:users,id'],
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:40'],
            'license_number' => ['required', 'string', 'max:80', 'unique:drivers,license_number'],
            'license_expiry' => ['nullable', 'date'],
        ]);

        Driver::create($data);

        return back()->with('status', "Driver {$data['full_name']} registered.");
    }

    public function updateUserRole(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', 'in:superadmin,administrator,staff,driver'],
        ]);

        $user->update(['role' => $data['role']]);

        return back()->with('status', "Updated {$user->name}'s role to {$data['role']}.");
    }

    public function profilePage(Request $request)
    {
        $user = $request->user();

        return view('profile.show', [
            'user' => $user,
            'canEditProfile' => $user->hasRole('administrator', 'superadmin'),
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        if (! $user->hasRole('administrator', 'superadmin')) {
            abort(403, 'Only administrators and superadmins can update profile information.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $user->update($data);

        return back()->with('status', 'Profile details updated.');
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors([
                'current_password' => 'Your current password is incorrect.',
            ]);
        }

        $user->update([
            'password' => Hash::make($data['password']),
        ]);

        return back()->with('status', 'Password updated successfully.');
    }

    private function syncDriverRecord(User $user, array $data = []): void
    {
        if ($user->role !== 'driver') {
            return;
        }

        $licenseNumber = $data['license_number'] ?? $user->license_number;
        if (empty($licenseNumber)) {
            $licenseNumber = 'DRV-' . str_pad((string) $user->id, 4, '0', STR_PAD_LEFT);
        }

        Driver::updateOrCreate(
            ['user_id' => $user->id],
            [
                'full_name' => $user->name,
                'phone' => $user->phone ?: 'N/A',
                'license_number' => $licenseNumber,
                'license_expiry' => $data['license_expiry'] ?? $user->license_expiry ?? null,
                'status' => $user->is_active ? 'available' : 'off_duty',
            ]
        );
    }

    public function usersPage()
    {
        return view('users.index', [
            'users' => User::orderBy('role')->orderBy('name')->get(),
        ]);
    }

    public function storeUser(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'dob' => ['nullable', 'date'],
            'role' => ['required', 'in:staff,administrator,driver,superadmin'],
            'designation' => ['nullable', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:6'],
            'license_number' => ['nullable', 'string', 'max:80'],
            'license_expiry' => ['nullable', 'date'],
        ]);

        $isDriver = $data['role'] === 'driver';

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'dob' => $data['dob'] ?? null,
            'role' => $data['role'],
            'designation' => !empty($data['designation']) ? trim($data['designation']) : null,
            'password' => Hash::make($data['password']),
            'is_active' => true,
            'license_number' => $isDriver ? ($data['license_number'] ?? null) : null,
            'license_expiry' => $isDriver ? ($data['license_expiry'] ?? null) : null,
        ]);

        if ($isDriver) {
            $this->syncDriverRecord($user, $data);
        }

        return back()->with('status', "Created user account for {$user->name}.");
    }

    public function updateManagedUser(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'dob' => ['nullable', 'date'],
            'role' => ['required', 'in:superadmin,administrator,staff,driver'],
            'designation' => ['nullable', 'string', 'max:120'],
            'license_number' => ['nullable', 'string', 'max:80'],
            'license_expiry' => ['nullable', 'date'],
        ]);

        $isDriver = $data['role'] === 'driver';

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'dob' => $data['dob'] ?? null,
            'role' => $data['role'],
            'designation' => !empty($data['designation']) ? trim($data['designation']) : null,
            'license_number' => $isDriver ? ($data['license_number'] ?? null) : null,
            'license_expiry' => $isDriver ? ($data['license_expiry'] ?? null) : null,
        ]);

        $this->syncDriverRecord($user, $data);

        return back()->with('status', "Updated account details for {$user->name}.");
    }

    public function toggleUserStatus(Request $request, User $user)
    {
        if ($request->user()->id === $user->id) {
            return back()->withErrors(['status' => 'You cannot deactivate your own currently logged-in account.']);
        }

        $nextActive = ! $user->is_active;
        $user->update(['is_active' => $nextActive]);

        if ($user->driverProfile) {
            $user->driverProfile->update([
                'status' => $nextActive ? 'available' : 'off_duty',
            ]);
        }

        return back()->with('status', "{$user->name} is now " . ($nextActive ? 'Active' : 'Inactive') . '.');
    }

    public function deleteUser(Request $request, User $user)
    {
        if ($request->user()->id === $user->id) {
            return back()->withErrors(['status' => 'You cannot delete your own currently logged-in account.']);
        }

        $name = $user->name;
        $user->delete();

        return back()->with('status', "Deleted user account: {$name}.");
    }

    public function storeVehicle(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'vehicle_type' => ['required', 'string', 'max:80'],
            'model_name' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:60'],
            'registration_number' => ['required', 'string', 'max:60', 'unique:vehicles,registration_number'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'last_service_date' => ['nullable', 'date'],
            'next_service_date' => ['nullable', 'date', 'after_or_equal:last_service_date'],
            'has_issue' => ['nullable', 'boolean'],
            'issue_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $hasIssue = $request->boolean('has_issue');
        $modelName = $data['model_name'] ?? null;
        $capacity = (int) $data['capacity'];

        Vehicle::create([
            'name' => $data['name'],
            'vehicle_type' => $data['vehicle_type'],
            'model_name' => $modelName,
            'make_model' => $modelName ?? $data['name'],
            'color' => $data['color'] ?? null,
            'registration_number' => strtoupper($data['registration_number']),
            'capacity' => $capacity,
            'seating_capacity' => $capacity,
            'status' => $hasIssue ? 'maintenance' : 'available',
            'last_service_date' => $data['last_service_date'] ?? null,
            'next_service_date' => $data['next_service_date'] ?? null,
            'has_issue' => $hasIssue,
            'issue_notes' => $hasIssue ? ($data['issue_notes'] ?? null) : null,
        ]);

        return back()->with('status', "Added vehicle {$data['name']} to the fleet.");
    }

    public function updateVehicle(Request $request, Vehicle $vehicle)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'vehicle_type' => ['required', 'string', 'max:80'],
            'model_name' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:60'],
            'registration_number' => ['required', 'string', 'max:60', 'unique:vehicles,registration_number,' . $vehicle->id],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'status' => ['required', 'in:available,on_trip,maintenance'],
            'last_service_date' => ['nullable', 'date'],
            'next_service_date' => ['nullable', 'date', 'after_or_equal:last_service_date'],
            'has_issue' => ['nullable', 'boolean'],
            'issue_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $hasIssue = $request->boolean('has_issue');
        $status = $hasIssue && $data['status'] === 'available' ? 'maintenance' : $data['status'];
        $modelName = $data['model_name'] ?? null;
        $capacity = (int) $data['capacity'];

        $vehicle->update([
            'name' => $data['name'],
            'vehicle_type' => $data['vehicle_type'],
            'model_name' => $modelName,
            'make_model' => $modelName ?? $data['name'],
            'color' => $data['color'] ?? null,
            'registration_number' => strtoupper($data['registration_number']),
            'capacity' => $capacity,
            'seating_capacity' => $capacity,
            'status' => $status,
            'last_service_date' => $data['last_service_date'] ?? null,
            'next_service_date' => $data['next_service_date'] ?? null,
            'has_issue' => $hasIssue,
            'issue_notes' => $hasIssue ? ($data['issue_notes'] ?? null) : null,
        ]);

        return back()->with('status', "Updated vehicle {$vehicle->name}.");
    }

    public function deleteVehicle(Vehicle $vehicle)
    {
        $name = $vehicle->name;
        $vehicle->delete();

        return back()->with('status', "Deleted vehicle {$name} from the fleet.");
    }

    public function assignmentsPage()
    {
        $users = User::where('is_active', true)
            ->orderBy('name')
            ->get();

        $busyDriverIds = VehicleAssignment::where('status', 'active')
            ->whereNotNull('driver_id')
            ->pluck('driver_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $drivers = User::where('role', 'driver')
            ->where('is_active', true)
            ->whereNotIn('id', $busyDriverIds)
            ->whereDoesntHave('driverProfile', function ($q) {
                $q->where('status', 'on_duty');
            })
            ->orderBy('name')
            ->get();

        $vehicles = Vehicle::orderBy('model_name')
            ->orderBy('registration_number')
            ->get();

        $assignments = VehicleAssignment::with(['vehicle', 'user', 'driver', 'assignedBy'])
            ->orderByDesc('assigned_at')
            ->get();

        $activeVehicleIds = $assignments
            ->where('status', 'active')
            ->pluck('vehicle_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return view('assignments.index', [
            'users' => $users,
            'drivers' => $drivers,
            'vehicles' => $vehicles,
            'assignments' => $assignments,
            'activeVehicleIds' => $activeVehicleIds,
        ]);
    }

    public function storeAssignment(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'vehicle_ids' => ['required', 'array', 'min:1'],
            'vehicle_ids.*' => ['required', 'integer', 'exists:vehicles,id'],
            'with_driver' => ['nullable', 'boolean'],
            'driver_id' => ['nullable', 'exists:users,id'],
            'assigned_at' => ['nullable', 'date'],
            'take_back_at' => ['required', 'date', 'after:assigned_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $withDriver = $request->boolean('with_driver');
        $driverId = $withDriver ? (int) ($data['driver_id'] ?? 0) : null;

        if ($withDriver && !$driverId) {
            return back()
                ->withErrors(['driver_id' => 'Please select a driver when assigning with a driver.'])
                ->withInput();
        }

        $vehicleIds = array_values(array_unique(array_map('intval', $data['vehicle_ids'])));

        if ($withDriver && count($vehicleIds) > 1) {
            return back()
                ->withErrors(['driver_id' => 'A single driver can only be assigned to one vehicle at a time.'])
                ->withInput();
        }

        $assignedAt = !empty($data['assigned_at'])
            ? now()->parse($data['assigned_at'])
            : now();

        $takeBackAt = now()->parse($data['take_back_at']);
        $createdCount = 0;

        DB::transaction(function () use ($data, $request, $vehicleIds, $withDriver, $driverId, $assignedAt, $takeBackAt, &$createdCount) {
            if ($withDriver && $driverId) {
                $driverUser = User::where('id', $driverId)
                    ->where('role', 'driver')
                    ->lockForUpdate()
                    ->first();

                if (!$driverUser) {
                    throw ValidationException::withMessages([
                        'driver_id' => 'Selected user is not a valid driver.',
                    ]);
                }

                $driverAlreadyAssigned = VehicleAssignment::where('driver_id', $driverId)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->exists();

                $driverOnDuty = Driver::where('user_id', $driverId)
                    ->where('status', 'on_duty')
                    ->lockForUpdate()
                    ->exists();

                if ($driverAlreadyAssigned || $driverOnDuty) {
                    throw ValidationException::withMessages([
                        'driver_id' => "{$driverUser->name} is already assigned to another active vehicle and cannot be assigned until that vehicle is taken back.",
                    ]);
                }
            }

            $vehicles = Vehicle::whereIn('id', $vehicleIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $activeAssignedIds = VehicleAssignment::whereIn('vehicle_id', $vehicleIds)
                ->where('status', 'active')
                ->pluck('vehicle_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $unavailableNames = [];

            foreach ($vehicleIds as $vehicleId) {
                $vehicle = $vehicles->get($vehicleId);
                if (!$vehicle) {
                    continue;
                }

                if ($vehicle->status !== 'available' || in_array((int) $vehicle->id, $activeAssignedIds, true)) {
                    $label = $vehicle->display_name ?: $vehicle->name;
                    $unavailableNames[] = "{$label} ({$vehicle->registration_number})";
                }
            }

            if (!empty($unavailableNames)) {
                throw ValidationException::withMessages([
                    'vehicle_ids' => 'Cannot assign already assigned or unavailable vehicle(s) until marked available/taken back: ' . implode(', ', $unavailableNames),
                ]);
            }

            foreach ($vehicleIds as $vehicleId) {
                $vehicle = $vehicles->get($vehicleId);
                if (!$vehicle) {
                    continue;
                }

                VehicleAssignment::create([
                    'vehicle_id' => $vehicle->id,
                    'user_id' => $data['user_id'],
                    'driver_id' => $driverId,
                    'assigned_by' => auth()->id() ?? $request->user()?->id,
                    'assigned_at' => $assignedAt,
                    'take_back_at' => $takeBackAt,
                    'status' => 'active',
                    'notes' => $data['notes'] ?? null,
                ]);

                $vehicle->update(['status' => 'on_trip']);
                $createdCount++;
            }

            if ($withDriver && $driverId) {
                Driver::where('user_id', $driverId)->update(['status' => 'on_duty']);
            }
        });

        return back()->with('status', "Assigned {$createdCount} vehicle(s) successfully.");
    }

    public function returnAssignment(VehicleAssignment $assignment)
    {
        DB::transaction(function () use ($assignment) {
            $assignment->update([
                'status' => 'returned',
                'returned_at' => now(),
            ]);

            // Only mark vehicle available if it has no other active assignments and no active issue
            $hasOtherActiveVehicleAssignment = VehicleAssignment::where('vehicle_id', $assignment->vehicle_id)
                ->where('status', 'active')
                ->exists();

            if (!$hasOtherActiveVehicleAssignment && $assignment->vehicle && !$assignment->vehicle->has_issue) {
                $assignment->vehicle->update(['status' => 'available']);
            }

            // Free driver only if they have no other active vehicle assignments
            if ($assignment->driver_id) {
                $hasOtherActiveDriverAssignment = VehicleAssignment::where('driver_id', $assignment->driver_id)
                    ->where('status', 'active')
                    ->exists();

                if (!$hasOtherActiveDriverAssignment) {
                    Driver::where('user_id', $assignment->driver_id)->update(['status' => 'available']);
                }
            }
        });

        return back()->with('status', 'Vehicle marked as taken back / returned.');
    }
}