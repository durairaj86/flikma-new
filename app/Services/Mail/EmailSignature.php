<?php

namespace App\Services\Mail;

use App\Models\User;
use Illuminate\Http\Request;

/** The sender's own signature, added to the footer of an email when they tick "Add my signature" (like Outlook). */
class EmailSignature
{
    public const MAX = 2000;

    /** The signature to add for this request: only when the box was ticked and the signed-in user has one saved. */
    public static function forRequest(Request $request): ?string
    {
        if (!$request->boolean('use_signature')) {
            return null;
        }

        return self::of($request->user());
    }

    public static function of(?User $user): ?string
    {
        $text = trim((string) ($user?->email_signature ?? ''));

        return $text === '' ? null : $text;
    }
}
