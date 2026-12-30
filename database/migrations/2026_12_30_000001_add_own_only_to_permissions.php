<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Own records only": a rights row (department or user) can limit a section to the records the user created or is assigned to. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['department_module_permissions', 'user_module_permissions'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'own_only')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->boolean('own_only')->default(false);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['department_module_permissions', 'user_module_permissions'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'own_only')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('own_only'));
            }
        }
    }
};
