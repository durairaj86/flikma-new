<?php

namespace App\Http\Controllers\Common;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use Illuminate\Support\Facades\Auth;

/** The header bell: a user's own notifications (written by App\Services\Notifier). */
class NotificationController extends Controller
{
    /** The list shown in the bell drawer: unread first, then the latest read ones. */
    public function index()
    {
        $items = AppNotification::where('user_id', Auth::id())
            ->orderByRaw('read_at IS NOT NULL')->orderByDesc('id')->limit(50)->get();

        return view('notifications.list', ['items' => $items]);
    }

    public function count()
    {
        return response()->json(['count' => AppNotification::where('user_id', Auth::id())->whereNull('read_at')->count()]);
    }

    public function read($id)
    {
        AppNotification::where('user_id', Auth::id())->whereKey($id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['status' => 'success']);
    }

    public function readAll()
    {
        AppNotification::where('user_id', Auth::id())->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['status' => 'success']);
    }
}
