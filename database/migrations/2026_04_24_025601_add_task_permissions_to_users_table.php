<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_main_admin')->default(false)->after('password');
            $table->boolean('can_manage_tasks')->default(false)->after('is_main_admin');
            $table->boolean('is_active')->default(true)->after('can_manage_tasks');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['is_main_admin', 'can_manage_tasks', 'is_active']);
        });
    }
};
