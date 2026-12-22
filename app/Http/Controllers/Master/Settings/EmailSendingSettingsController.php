<?php

namespace App\Http\Controllers\Master\Settings;

use App\Http\Controllers\Controller;
use App\Mail\DynamicMail;
use App\Services\Mail\CompanySmtp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Settings › Email Sending: send the company's business emails (quotations, statements, reminders ...) through its own SMTP server. */
class EmailSendingSettingsController extends Controller
{
    public function edit()
    {
        return view('modules.settings.email-sending', ['settings' => CompanySmtp::all()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        CompanySmtp::save($data);

        return response()->json(['status' => 'success', 'message' => __('Email sending settings saved')]);
    }

    /** Send one test email now, with the values on the form (saved or not), to the logged-in user. */
    public function test(Request $request)
    {
        $data = $this->validated($request, true);
        $s = array_merge(CompanySmtp::all(), $data);
        if (!filled($data['password'] ?? null)) {
            $s['password'] = CompanySmtp::all()['password'];   // the saved (encrypted) one
        }
        $to = (string) $request->user()->email;
        try {
            CompanySmtp::mailer($s)->to($to)->send(new DynamicMail(
                __('Test email from Flikma'), 'emails.generic',
                ['body' => __('This test email was sent through your own SMTP server :host. Your quotations, statements and reminders will be sent this way.', ['host' => $s['host']])],
                [], $s['from_address'], $s['from_name'] ?: \App\Services\Mail\EmailSender::DEFAULT_NAME,
            ));
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => __('The test email could not be sent: :e', ['e' => \Illuminate\Support\Str::limit($e->getMessage(), 300)])], 422);
        }

        return response()->json(['status' => 'success', 'message' => __('Test email sent to :to. Check that inbox.', ['to' => $to])]);
    }

    private function validated(Request $request, bool $forTest = false): array
    {
        $own = $forTest || $request->input('mode') === 'own';

        return $request->validate([
            'mode' => [$forTest ? 'nullable' : 'required', Rule::in(array_keys(CompanySmtp::MODES))],
            'host' => [$own ? 'required' : 'nullable', 'string', 'max:191', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => [$own ? 'required' : 'nullable', 'integer', 'between:1,65535'],
            'encryption' => [$own ? 'required' : 'nullable', Rule::in(array_keys(CompanySmtp::ENCRYPTIONS))],
            'username' => ['nullable', 'string', 'max:191'],
            'password' => ['nullable', 'string', 'max:500'],
            'from_address' => [$own ? 'required' : 'nullable', 'email', 'max:191'],
            'from_name' => ['nullable', 'string', 'max:100'],
        ], ['host.regex' => __('Enter the server name only, for example smtp.office365.com.')], [
            'host' => __('SMTP server'), 'port' => __('Port'), 'encryption' => __('Encryption'), 'username' => __('Username'),
            'password' => __('Password'), 'from_address' => __('From email'), 'from_name' => __('From name'),
        ]);
    }
}
