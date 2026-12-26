<?php

namespace App\Http\Controllers\Job;

use App\Http\Controllers\Controller;
use App\Services\TeamChat\JobThread;
use Durai\TeamChat\Contracts\ChatHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Team chat" on the job drawer: the job's group chat id, for TeamChat.open() in the panel. */
class JobTeamChatController extends Controller
{
    public function open(Request $request, int $id): JsonResponse
    {
        abort_unless(app(ChatHost::class)->canChat($request->user()), 403);

        return response()->json(['conversation' => ['id' => (new JobThread($request->user()))->open($id)->id]]);
    }
}
