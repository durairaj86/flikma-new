<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team chat tables. Every table carries the tenant column (config team-chat.tenant_column, e.g. company_id) so each
 * company only ever sees its own chats. Guarded with hasTable so it can be applied on databases that already have them.
 *   chat_conversations  one row per chat: "direct" (two people, direct_key = "smallerId:largerId") or "group" (name)
 *   chat_participants   who is in a chat; last_read_message_id drives unread counts and read ticks
 *   chat_messages       text, file or voice clip (file columns are used from phase 3)
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenant = config('team-chat.tenant_column');

        if (!Schema::hasTable('chat_conversations')) {
            Schema::create('chat_conversations', function (Blueprint $t) use ($tenant) {
                $t->id();
                if ($tenant) {
                    $t->unsignedBigInteger($tenant)->index();
                }
                $t->string('type', 10)->default('direct');
                $t->string('name', 100)->nullable();
                $t->string('direct_key', 41)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('last_message_at')->nullable();
                $t->timestamps();
                $t->unique($tenant ? [$tenant, 'direct_key'] : ['direct_key'], 'chat_conversations_direct_unique');
            });
        }

        if (!Schema::hasTable('chat_participants')) {
            Schema::create('chat_participants', function (Blueprint $t) use ($tenant) {
                $t->id();
                $t->unsignedBigInteger('conversation_id');
                $t->unsignedBigInteger('user_id');
                if ($tenant) {
                    $t->unsignedBigInteger($tenant);
                }
                $t->unsignedBigInteger('last_read_message_id')->default(0);
                $t->boolean('muted')->default(false);
                $t->timestamps();
                $t->unique(['conversation_id', 'user_id']);
                $t->index($tenant ? [$tenant, 'user_id'] : ['user_id']);
            });
        }

        if (!Schema::hasTable('chat_messages')) {
            Schema::create('chat_messages', function (Blueprint $t) use ($tenant) {
                $t->id();
                $t->unsignedBigInteger('conversation_id');
                if ($tenant) {
                    $t->unsignedBigInteger($tenant);
                }
                $t->unsignedBigInteger('user_id');
                $t->string('type', 10)->default('text');
                $t->text('body')->nullable();
                $t->string('file_path', 255)->nullable();
                $t->string('file_name', 191)->nullable();
                $t->unsignedInteger('file_size')->nullable();
                $t->string('file_mime', 100)->nullable();
                $t->unsignedSmallInteger('duration')->nullable();
                $t->json('meta')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->index(['conversation_id', 'id']);
                if ($tenant) {
                    $t->index([$tenant, 'id']);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_participants');
        Schema::dropIfExists('chat_conversations');
    }
};
