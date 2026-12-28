<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Group admins (WhatsApp style): any admin may rename, add, remove and make other admins. Existing groups get their
 * manager (created_by) as the first admin. Guarded with hasColumn so it can be applied more than once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('chat_participants', 'is_admin')) {
            return;
        }
        Schema::table('chat_participants', function (Blueprint $t) {
            $t->boolean('is_admin')->default(false)->after('user_id');
        });
        DB::table('chat_participants as p')
            ->join('chat_conversations as c', 'c.id', '=', 'p.conversation_id')
            ->where('c.type', 'group')->whereNull('c.direct_key')->whereColumn('c.created_by', 'p.user_id')
            ->update(['p.is_admin' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('chat_participants', 'is_admin')) {
            Schema::table('chat_participants', fn (Blueprint $t) => $t->dropColumn('is_admin'));
        }
    }
};
