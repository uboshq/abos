<?php

declare(strict_types=1);

// ⭐ D6গ — Facebook/Instagram/TikTok ([[SocialEvents]])
return [
    'title' => 'Facebook, Instagram and TikTok',
    'look_only' => 'Changing these needs the right to manage the shop; you can only look.',
    'note' => 'They take the product list from the feed address above. With the pixel ID and server key here, each web order is reported to them from the server, so they know which ad brought it. The buyer\'s phone is sent only as a hash; no name or address.',
    'kind' => [
        'meta' => 'Meta (Facebook + Instagram)',
        'tiktok' => 'TikTok',
        // Gap 85
        'ga4' => 'Google Analytics 4',
    ],
    'pixel_id' => 'Pixel ID',
    // Gap 85: GA4, server to server, only after the buyer says yes to ad measurement
    'ga4_id' => 'Measurement ID (G-...)',
    'ga4_secret' => 'Measurement Protocol API secret',
    'token' => 'Server key (access token)',
    'token_kept' => 'Leave empty to keep the current key.',
    'test_code' => 'Test code (optional)',
    'active' => 'On',
    'save' => 'Save',
    'saved' => 'Connection saved.',
    'last_sent' => 'Last sent',
    'source' => [
        'facebook' => 'from Facebook',
        'instagram' => 'from Instagram',
        'tiktok' => 'from TikTok',
        'google' => 'from Google',
        'other' => 'from another link',
    ],
];
