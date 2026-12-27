<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Durai\TeamChat\Contracts\ChatHost;
use Durai\TeamChat\Services\ChatService;

/** Lock screen (right bar lock icon / Alt+L). The lock is a session flag, so every tab of this browser is locked; see App\Http\Middleware\ScreenLock. */
class ScreenLockController extends Controller
{
    /** Wrong passwords allowed before the user is signed out and must log in again. */
    public const MAX_ATTEMPTS = 5;

    public function lock(Request $request)
    {
        $request->session()->put(['screen_locked' => true, 'screen_locked_at' => now()->timestamp, 'screen_lock_attempts' => 0]);

        return $request->expectsJson()
            ? response()->json(['locked' => true, 'redirect' => route('screen-lock.show', ['r' => $this->returnPath($request->input('r'))])])
            : redirect()->route('screen-lock.show', ['r' => $this->returnPath($request->input('r'))]);
    }

    public function show(Request $request)
    {
        $return = $this->returnPath($request->query('r'));
        if (!$request->session()->get('screen_locked')) {
            return redirect($return);
        }

        $user = $request->user();
        $company = authUserCompany();

        return response()->view('auth.lock-screen', [
            'user' => $user,
            'companyName' => $company?->name,
            'return' => $return,
            'canUnlock' => (bool) $this->passwordOwner($request)?->password,
            'attemptsLeft' => self::MAX_ATTEMPTS - (int) $request->session()->get('screen_lock_attempts', 0),
            'lockedAt' => $request->session()->get('screen_locked_at'),
            'chatUnread' => $this->chatUnread($request),
        ])->header('Cache-Control', 'no-store');
    }

    /** Is this browser's session still locked (lock screen tabs check when they come back into view). */
    public function status(Request $request)
    {
        $unread = $this->chatUnread($request);

        return response()->json([
            'locked' => (bool) $request->session()->get('screen_locked'),
            'chat_unread' => $unread,
            'chat_label' => $unread === null ? null : trans_choice('new message|new messages', $unread),
        ]);
    }

    public function unlock(Request $request)
    {
        $data = $request->validate(['password' => 'required|string|max:255', 'r' => 'nullable|string|max:2000']);
        $return = $this->returnPath($data['r'] ?? null);

        if (!$request->session()->get('screen_locked')) {
            return redirect($return);
        }

        $owner = $this->passwordOwner($request);
        if ($owner && $owner->password && Hash::check($data['password'], $owner->password)) {
            $request->session()->forget(['screen_locked', 'screen_locked_at', 'screen_lock_attempts']);
            $request->session()->regenerate();

            // the next page tells the other tabs that are still on the lock screen to come back (public/js/screen-lock.js)
            return redirect($return)->with('screen_unlocked', true);
        }

        $attempts = (int) $request->session()->increment('screen_lock_attempts');
        if ($attempts >= self::MAX_ATTEMPTS) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => __('Too many wrong passwords. Please sign in again.')]);
        }

        return redirect()->route('screen-lock.show', ['r' => $return])
            ->withErrors(['password' => trans_choice('Wrong password. :n attempt left.|Wrong password. :n attempts left.', self::MAX_ATTEMPTS - $attempts, ['n' => self::MAX_ATTEMPTS - $attempts])]);
    }

    /** Unread team chat messages, shown on the lock screen as a count only (never who sent what), like a phone's lock screen; null = no chat. */
    private function chatUnread(Request $request): ?int
    {
        $user = $request->user();
        if (!$user || !app()->bound(ChatHost::class)) {
            return null;
        }
        try {
            $host = app(ChatHost::class);

            return $host->canChat($user) ? (new ChatService($host, $user))->unreadTotal() : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Whose password unlocks: the signed-in user, or the admin behind "Login as" (they do not know the company user's password). */
    private function passwordOwner(Request $request): ?User
    {
        if (session('impersonating') && ($id = session('impersonator_id'))) {
            return User::withoutGlobalScopes()->find($id);
        }

        return $request->user();
    }

    /** Only a path on this site (never another host), and never the lock screen itself. */
    private function returnPath(?string $r): string
    {
        $r = (string) $r;
        if ($r === '' || $r[0] !== '/' || str_starts_with($r, '//') || str_starts_with($r, '/\\') || preg_match('#^/lock(/|\?|$)#', $r)) {
            return route('dashboard');
        }

        return $r;
    }
}
