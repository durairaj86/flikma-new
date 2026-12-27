<?php

namespace Durai\TeamChat\Models;

use Illuminate\Database\Eloquent\Model;

class Participant extends Model
{
    protected $table = 'chat_participants';

    protected $guarded = ['id'];

    protected $casts = ['muted' => 'boolean', 'is_admin' => 'boolean'];

    public function conversation()
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}
