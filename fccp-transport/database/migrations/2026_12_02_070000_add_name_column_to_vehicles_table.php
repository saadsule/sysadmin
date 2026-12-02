<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('vehicles', 'name')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->string('name', 150)->nullable()->after('id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicles', 'name')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->dropColumn('name');
            });
        }
    }
};