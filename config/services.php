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

    /*
     * ⭐ অ্যাপ বন্ধ থাকলেও ফোনে বার্তা — Firebase Cloud Messaging (২ অক্টোবর ২০২৬, [[FcmSender]])।
     * ⛔ `credentials` কেবল ফাইলের **পথ** — চাবিটা ওয়েব রুটের বাইরের গোপন ফাইলে, এখানে বা .env-এ কখনো নয়।
     * ফাঁকা থাকলে পুশ চুপচাপ বন্ধ।
     */
    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS', ''),
        'project_id' => env('FIREBASE_PROJECT_ID', ''),
    ],

    /*
     * Messenger calls - LiveKit on the office Mac mini ([[LiveKitToken]]). Empty = calls off (503 calls_off).
     */
    'livekit' => [
        'url' => env('LIVEKIT_URL'),
        'key' => env('LIVEKIT_API_KEY'),
        'secret' => env('LIVEKIT_API_SECRET'),
    ],

    /*
     * Mail module - the hosting's cPanel UAPI for own-domain addresses ([[CpanelMailHost]]). Empty = admin page reads ABOS rows only.
     * CPANEL_WRITE=true only on live: demo never creates, pauses or deletes a real address.
     */
    'cpanel' => [
        'url' => env('CPANEL_URL', ''),
        'user' => env('CPANEL_USER', ''),
        'token' => env('CPANEL_TOKEN', ''),
        'write' => (bool) env('CPANEL_WRITE', false),
        'verify' => (bool) env('CPANEL_VERIFY_TLS', false),
        // ⓘ একই হোস্টিংয়ে চললে সার্ভারের নিজের uapi — টোকেন লাগে না
        'uapi' => env('CPANEL_UAPI', '/usr/bin/uapi'),
        // ⓘ মেইল ফোল্ডারের মূল (~/mail/<domain>/<user>-এর ~); ফাঁকা = যে ব্যবহারকারী চালাচ্ছে তার নিজের বাড়ির ফোল্ডার
        'home' => env('CPANEL_HOME', ''),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
     * ⭐ কোপাইলটের ভাষার মডেল — NEXUS-এর সার্ভারের চাবি (ঠিকানা কন্ট্রোল প্যানেলে, চাবি কেবল এখানে; [[ModelClient]])
     */
    /* ⭐ CRM "আমার দিন" নিজের ক্যালেন্ডারে (CalendarSync) — কোম্পানির OAuth অ্যাপ; ফাঁকা = জোড়ার বোতাম নেই */
    'google_calendar' => [
        'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID', ''),
        'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET', ''),
    ],
    'microsoft_calendar' => [
        'client_id' => env('MICROSOFT_CALENDAR_CLIENT_ID', ''),
        'client_secret' => env('MICROSOFT_CALENDAR_CLIENT_SECRET', ''),
    ],

    'assistant' => [
        'key' => env('ASSISTANT_MODEL_KEY', ''),
    ],

];
