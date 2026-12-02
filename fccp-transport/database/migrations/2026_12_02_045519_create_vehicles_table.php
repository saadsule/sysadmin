<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('registration_number')->unique();
            $table->string('make_model');
            $table->string('vehicle_type')->default('Sedan'); // Sedan | SUV | Van | Coaster
            $table->integer('seating_capacity')->default(4);
            $table->string('status')->default('available'); // available | on_trip | maintenance
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};