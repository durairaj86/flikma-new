<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Message reactions and delivered / read times (WhatsApp style). Guarded so it can be applied more than once.
 *   chat_message_reactions  one reaction per person per message. A change deletes the row and inserts a new one (removing
 *                           inserts emoji = null), so a growing id tells other screens which messages to refresh.
 *   chat_receipts           a row each time a person's delivered / read mark moves forward in a chat: "delivered up to
 *                           message 120 at 10:42". Message info reads the first row at or above the message.
 *   chat_participants.delivered_upto  the newest message that reached the person's screen (grey double tick).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenant = config('team-chat.tenant_column');

        if (!Schema::hasTable('chat_message_reactions')) {
            Schema::create('chat_message_reactions', function (Blueprint $t) use ($tenant) {
                $t->id();
                if ($tenant) {
                    $t->unsignedBigInteger($tenant);
                }
                $t->unsignedBigInteger('conversation_id');
                $t->unsignedBigInteger('message_id');
                $t->unsignedBigInteger('user_id');
                $t->string('emoji', 16)->nullable();
                $t->timestamps();
                $t->unique(['message_id', 'user_id']);
                $t->index(['conversation_id', 'id']);
            });
        }

        if (!Schema::hasTable('chat_receipts')) {
            Schema::create('chat_receipts', function (Blueprint $t) use ($tenant) {
                $t->id();
                if ($tenant) {
                    $t->unsignedBigInteger($tenant);
                }
                $t->unsignedBigInteger('conversation_id');
                $t->unsignedBigInteger('user_id');
                $t->string('kind', 10);
                $t->unsignedBigInteger('upto_id');
                $t->timestamp('created_at')->nullable();
                $t->index(['conversation_id', 'kind', 'upto_id']);
            });
        }

        if (!Schema::hasColumn('chat_participants', 'delivered_upto')) {
            Schema::table('chat_participants', function (Blueprint $t) {
                $t->unsignedBigInteger('delivered_upto')->default(0)->after('last_read_message_id');
            });
            // what someone has read has reached them
            DB::table('chat_participants')->update(['delivered_upto' => DB::raw('last_read_message_id')]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_message_reactions');
        Schema::dropIfExists('chat_receipts');
        if (Schema::hasColumn('chat_participants', 'delivered_upto')) {
            Schema::table('chat_participants', fn (Blueprint $t) => $t->dropColumn('delivered_upto'));
        }
    }
};
