<?php

namespace App\Services\Mail;

use Illuminate\Http\Request;

/**
 * The From of an email sent from the Send Email drawer: the company's default sender, or the logged-in user's own address
 * (the drawer's "From" choice). Replies go to whichever address it was sent from.
 */
class EmailSender
{
    public const DEFAULT_NAME = 'Flikma';

    /** The default sender as the drawer shows it: the company's own SMTP sender, or the server's. [address, name] */
    public static function defaultSender(): array
    {
        return CompanySmtp::sender((int) companyId() ?: null);
    }

    /** Queue options (from_address / from_name) for the choice in the request; empty = the default sender. */
    public static function forRequest(Request $request): array
    {
        $user = $request->user();
        if ($request->input('from_choice') === 'me' && $user && filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return ['from_address' => $user->email, 'from_name' => $user->name ?: self::DEFAULT_NAME];
        }

        return [];
    }
}
