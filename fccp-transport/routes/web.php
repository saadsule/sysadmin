<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\TransportController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [TransportController::class, 'dashboard'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Profile (view for all users; profile details update for administrator/superadmin only)
    Route::get('/profile', [TransportController::class, 'profilePage'])->name('profile.show');
    Route::put('/profile', [TransportController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/password', [TransportController::class, 'updatePassword'])->name('profile.password.update');

    // Staff, Administrator, Superadmin: Create trip requests
    Route::middleware('role:staff,administrator,superadmin')->group(function () {
        Route::get('/trips/create', [TransportController::class, 'createTripPage'])->name('trips.create');
        Route::post('/trips', [TransportController::class, 'storeTrip'])->name('trips.store');
    });

    // Administrator & Superadmin: Dispatch, Fleet & User Management
    Route::middleware('role:administrator,superadmin')->group(function () {
        Route::put('/trips/{trip}/assign', [TransportController::class, 'assignTrip'])->name('trips.assign');

        Route::get('/fleet', [TransportController::class, 'fleetPage'])->name('fleet.index');
        Route::post('/vehicles', [TransportController::class, 'storeVehicle'])->name('vehicles.store');
        Route::put('/vehicles/{vehicle}', [TransportController::class, 'updateVehicle'])->name('vehicles.update');
        Route::delete('/vehicles/{vehicle}', [TransportController::class, 'deleteVehicle'])->name('vehicles.destroy');
        Route::post('/drivers', [TransportController::class, 'storeDriver'])->name('drivers.store');

        Route::get('/users', [TransportController::class, 'usersPage'])->name('users.index');
        Route::post('/users', [TransportController::class, 'storeUser'])->name('users.store');
        Route::put('/users/{user}', [TransportController::class, 'updateManagedUser'])->name('users.update');
        Route::patch('/users/{user}/status', [TransportController::class, 'toggleUserStatus'])->name('users.status');
        Route::delete('/users/{user}', [TransportController::class, 'deleteUser'])->name('users.destroy');

        Route::get('/assignments', [TransportController::class, 'assignmentsPage'])->name('assignments.index');
Route::post('/assignments', [TransportController::class, 'storeAssignment'])->name('assignments.store');
Route::patch('/assignments/{assignment}/return', [TransportController::class, 'returnAssignment'])->name('assignments.return');

    });

    // Driver, Administrator, Superadmin: Trip Execution Status
    Route::middleware('role:driver,administrator,superadmin')->group(function () {
        Route::patch('/trips/{trip}/status', [TransportController::class, 'updateTripStatus'])->name('trips.status');
    });

    // Superadmin Only: Role assignment
    Route::middleware('role:superadmin')->group(function () {
        Route::patch('/users/{user}/role', [TransportController::class, 'updateUserRole'])->name('users.role');
    });
});