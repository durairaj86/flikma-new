<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat "About" label each user sets for themselves in FlikmaChat (like WhatsApp: "Available", "At the port"…), shown under
 * their name in chats. Guarded so it can be applied by hand on any database.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'chat_about')) {
            Schema::table('users', function (Blueprint $t) {
                $t->string('chat_about', 140)->nullable()->after('designation');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'chat_about')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('chat_about'));
        }
    }
};
