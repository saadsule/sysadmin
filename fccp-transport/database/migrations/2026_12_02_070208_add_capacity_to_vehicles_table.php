<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('vehicles', 'capacity')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->unsignedInteger('capacity')->default(4)->after('registration_number');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicles', 'capacity')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->dropColumn('capacity');
            });
        }
    }
};