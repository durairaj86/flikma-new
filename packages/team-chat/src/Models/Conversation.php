<?php

namespace Durai\TeamChat\Models;

use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $table = 'chat_conversations';

    protected $guarded = ['id'];

    protected $casts = ['last_message_at' => 'datetime'];

    public function participants()
    {
        return $this->hasMany(Participant::class, 'conversation_id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    public static function directKey(int $a, int $b): string
    {
        return min($a, $b) . ':' . max($a, $b);
    }
}
