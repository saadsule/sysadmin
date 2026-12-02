<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('vehicles', 'vehicle_type')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->string('vehicle_type')->nullable();
            });
        }

        if (!Schema::hasColumn('vehicles', 'model_name')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->string('model_name')->nullable();
            });
        }

        if (!Schema::hasColumn('vehicles', 'color')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->string('color')->nullable();
            });
        }

        if (!Schema::hasColumn('vehicles', 'last_service_date')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->date('last_service_date')->nullable();
            });
        }

        if (!Schema::hasColumn('vehicles', 'next_service_date')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->date('next_service_date')->nullable();
            });
        }

        if (!Schema::hasColumn('vehicles', 'has_issue')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->boolean('has_issue')->default(false);
            });
        }

        if (!Schema::hasColumn('vehicles', 'issue_notes')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->text('issue_notes')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            foreach ([
                'vehicle_type',
                'model_name',
                'color',
                'last_service_date',
                'next_service_date',
                'has_issue',
                'issue_notes',
            ] as $column) {
                if (Schema::hasColumn('vehicles', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};