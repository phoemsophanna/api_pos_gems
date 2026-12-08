<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'canChangeWaiter')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('canChangeWaiter')->default(false)->after('isSuperAdmin');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'canChangeWaiter')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('canChangeWaiter');
            });
        }
    }
};
