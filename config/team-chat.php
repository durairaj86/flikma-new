<?php

/*
 * Team chat settings. Publish to the host app with:
 *   php artisan vendor:publish --tag=team-chat-config
 */
return [

    // Tells the chat who the users are, which company (tenant) they belong to and who they may talk to.
    // Extend Durai\TeamChat\Support\DefaultHost (or implement Durai\TeamChat\Contracts\ChatHost) to fit the app.
    'host' => App\Support\TeamChatHost::class,

    'user_model' => 'App\\Models\\User',

    // Column on users and on every chat table that keeps companies apart. Null = one shared chat for the whole app.
    'tenant_column' => 'company_id',

    // Used by DefaultHost: who counts as an active colleague, and when someone shows as online.
    'users' => [
        'active_column' => 'status',      // null to skip
        'active_value' => 'active',
        'last_seen_column' => 'last_seen_at',   // null = nobody shows online
        'online_minutes' => 6,
    ],

    'routes' => [
        'prefix' => 'team-chat',
        'middleware' => ['web', 'auth'],
    ],

    // Seconds between checks for new messages: panel open / panel closed / browser tab in the background.
    'poll_seconds' => ['open' => 4, 'closed' => 15, 'hidden' => 45],

    // pdf.js (loaded only when a chat shows a PDF) draws PDF previews in the chat and the viewer. null = no PDF previews.
    'pdfjs' => 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js',

    // Screen capture button in the chat (Alt+P): html2canvas-pro takes a picture of the page (null hides the button).
    // 'editor' = optional mark-up script (a path under public/ or a full URL) that defines
    // window.FKScreenshotEditor.open(blob, strings, {unchangedAsBlob: true}) → Promise<Blob|null> (null = cancelled); without it the picture is sent as it is.
    'capture' => [
        'html2canvas' => 'https://cdn.jsdelivr.net/npm/html2canvas-pro@1.5.8/dist/html2canvas-pro.min.js',
        'editor' => 'js/screenshot-editor.js',
    ],

    // Sticker packs: resources/stickers/<pack>/<code>.png (PNG / WebP only, never SVG). Labels are translated with __().
    // A message stores 'pack/code' in meta.sticker; a code not listed here can not be sent.
    // Long-press reactions, in menu order. One per person per message; the same one again takes it away.
    'reactions' => ['👍', '❤️', '😂', '😮', '😢', '🙏', '🔥', '✅'],

    // Sticker sets (Logistics, Office, Greetings, Sports) drawn by packages/team-chat/tools/make_sticker_sets.py, which also writes
    // the list (sets.json: set => code => English label); 'flikma' is the classic set. FlikmaChat lets each person add / remove sets.
    // + character sets (Mochi, Bean, Cubby) from packages/team-chat/tools/make_character_stickers.py (characters.json)
    // + line-art animated sets (Puff, Otto, Kobi) from packages/team-chat/tools/make_line_stickers.py (stickers_line.json), listed first
    // + 3D animated sets (Kiko, Pip, Bruno) from packages/team-chat/tools/make_3d_stickers.py (stickers3d.json), listed first
    'stickers' => (json_decode((string) @file_get_contents(base_path('packages/team-chat/resources/stickers/stickers_line.json')), true) ?: []) + (json_decode((string) @file_get_contents(base_path('packages/team-chat/resources/stickers/stickers3d.json')), true) ?: []) + (json_decode((string) @file_get_contents(base_path('packages/team-chat/resources/stickers/characters.json')), true) ?: []) + (json_decode((string) @file_get_contents(base_path('packages/team-chat/resources/stickers/sets.json')), true) ?: []) + [
        'flikma' => [
            'thank-you' => 'Thank you', 'done' => 'Done', 'approved' => 'Approved', 'on-the-way' => 'On the way',
            'delivered' => 'Delivered', 'received' => 'Received', 'checking' => 'Checking', 'urgent' => 'Urgent',
            'call-me' => 'Call me', 'welcome' => 'Welcome', 'good-morning' => 'Good morning', 'congrats' => 'Congrats',
        ],
    ],

    'messages' => [
        'max_length' => 2000,
        'page_size' => 30,
        'per_minute' => 40,   // sends per user per minute
    ],

    'uploads' => [
        // Where chat files are kept (a private disk: files are only served to people in the chat).
        'disk' => 'chat',   // config/filesystems.php: storage/app/private/chat, shared with the FlikmaChat app
        'path' => '',   // files straight into the chat disk's folder (storage/app/private/chat/team-chat/{company}/Y/m)

        // Largest file allowed in chat, in KB (5 MB).
        'max_kb' => 5120,

        // Longest voice clip, in seconds.
        'voice_max_seconds' => 120,
        'voice_extensions' => ['webm', 'ogg', 'm4a', 'mp3', 'wav'],

        // File types a chat message may carry (documents, images, voice clips).
        'allowed_extensions' => [
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt',
            'jpg', 'jpeg', 'png', 'gif', 'webp',
            'webm', 'ogg', 'mp3', 'm4a', 'wav',
        ],

        // Never accepted anywhere in the app, whatever the form allows. Checked by name and by file content.
        'blocked_extensions' => [
            'svg', 'svgz', 'html', 'htm', 'xhtml', 'shtml', 'xml', 'js', 'mjs', 'vbs', 'vbe', 'wsf', 'hta',
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'asp', 'aspx', 'jsp', 'cgi', 'pl', 'py', 'rb',
            'exe', 'msi', 'dll', 'com', 'scr', 'bat', 'cmd', 'ps1', 'sh', 'bash', 'jar', 'apk', 'app', 'reg', 'lnk', 'iso',
            'htaccess', 'swf',
        ],
    ],

    'global_upload_guard' => [
        // Appends the BlockUnsafeUploads middleware to the "web" group, so every form in the app refuses blocked files.
        'enabled' => true,
    ],

    'word_filter' => [
        'enabled' => true,

        // The package's English and Arabic lists (resources/words/*.txt).
        'default_lists' => true,

        // Your own lists: full paths, one word or phrase per line, lines starting with # are comments.
        'files' => [],

        // Extra words without editing the files.
        'extra' => [],

        // Extra crime / threat / offence wording (refused with its own message), like the crime-*.txt lists.
        'crime_extra' => [],

        // Words that look like a blocked word but are fine (e.g. place names).
        'allow' => [],
    ],
];
