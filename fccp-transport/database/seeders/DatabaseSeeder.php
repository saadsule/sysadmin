<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $superAdmin = User::updateOrCreate(
            ['email' => 'superadmin@fccp.gov.pk'],
            [
                'name' => 'FCCP Super Admin',
                'password' => Hash::make('password123'),
                'role' => 'superadmin',
                'phone' => '+92-300-0000001',
            ]
        );

        User::updateOrCreate(
            ['email' => 'admin@fccp.gov.pk'],
            [
                'name' => 'Transport Administrator',
                'password' => Hash::make('password123'),
                'role' => 'administrator',
                'phone' => '+92-300-0000002',
            ]
        );

        User::updateOrCreate(
            ['email' => 'staff@fccp.gov.pk'],
            [
                'name' => 'Registry Staff',
                'password' => Hash::make('password123'),
                'role' => 'staff',
                'phone' => '+92-300-0000003',
            ]
        );

        $driverUser = User::updateOrCreate(
            ['email' => 'driver@fccp.gov.pk'],
            [
                'name' => 'Tariq Mahmood (Driver)',
                'password' => Hash::make('password123'),
                'role' => 'driver',
                'phone' => '+92-300-0000004',
            ]
        );

        Driver::updateOrCreate(
            ['license_number' => 'ICT-DRV-1042'],
            [
                'user_id' => $driverUser->id,
                'full_name' => 'Tariq Mahmood',
                'phone' => '+92-300-0000004',
                'status' => 'available',
            ]
        );

        Vehicle::updateOrCreate(
            ['registration_number' => 'ICT-8821'],
            [
                'make_model' => 'Toyota Corolla Altis',
                'vehicle_type' => 'Sedan',
                'seating_capacity' => 4,
                'status' => 'available',
            ]
        );
    }
}