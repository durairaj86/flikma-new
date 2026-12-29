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

    /**
     * Enquiry rate requests and quotations: sent from the server's address (the company's own server, else the default one)
     * with the logged-in user's name, and replies go to the user's own email. Works on any server, no "Send As" needed.
     */
    public static function loginUser(Request $request): array
    {
        $user = $request->user();
        if (!$user || !filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return [];
        }
        $company = optional(authUserCompany())->name;

        return ['from_name' => $company ? $user->name . ' - ' . $company : $user->name, 'reply_to' => $user->email];
    }
}
