<?php

namespace App\Http\Controllers\Common;

use App\Http\Controllers\Controller;
use App\Services\Mail\EmailSignature;
use Illuminate\Http\Request;

/** The signed-in user's own email signature (Send Email drawer › Edit signature). */
class EmailSignatureController extends Controller
{
    public function show(Request $request)
    {
        return response()->json(['signature' => EmailSignature::of($request->user()) ?? '']);
    }

    public function save(Request $request)
    {
        $request->validate(['signature' => ['nullable', 'string', 'max:' . EmailSignature::MAX]], [], ['signature' => __('Signature')]);

        $user = $request->user();
        $user->email_signature = trim(str_replace(["\r\n", "\r"], "\n", (string) $request->input('signature'))) ?: null;
        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => $user->email_signature ? __('Signature saved') : __('Signature removed'),
            'signature' => $user->email_signature ?? '',
        ]);
    }
}
