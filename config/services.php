<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

      'slack' => [
          'notifications' => [
              'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
              'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
          ],
      ],

      'gemini' => [
          'key' => env('GEMINI_API_KEY'),
          // Document scanning (bill/receipt) only, and deliberately configurable:
          // a single AI Studio key can lose access to a model overnight, or the
          // active model can be transiently overloaded, so which model scanning
          // uses is an env setting rather than hardcoded. See
          // GeminiService::scanModel() for the accepted values.
          'scan_quality' => env('GEMINI_SCAN_QUALITY', 'medium'),
      ],

  
    'biometric' => [
        'token' => env('BIOMETRIC_DEVICE_TOKEN'),
    ],

    // exchangerate-api.com: today's currency rates (forms, rates read from email); USD to SAR is pegged in App\Services\Common\ExchangeRate
    'exchangerate' => [
        'key' => env('EXCHANGERATE_API_KEY'),
    ],

    // Right bar "Raise a ticket": where tickets are emailed, and the Crisp plugin token that opens a conversation for each one
    // (Crisp Marketplace > plugin > Production token; the website id falls back to Admin > Settings > Website chat).
    'support' => [
        'email' => env('SUPPORT_EMAIL', 'support@flikma.com'),
    ],

    'crisp' => [
        'identifier' => env('CRISP_IDENTIFIER'),
        'key' => env('CRISP_KEY'),
        'website_id' => env('CRISP_WEBSITE_ID'),
    ],

    // FlikmaChat, the phone app (separate project, same database): the website footer links to its install page
    'flikmachat' => [
        'url' => env('FLIKMACHAT_URL', 'https://chat.flikma.com'),
    ],

];
