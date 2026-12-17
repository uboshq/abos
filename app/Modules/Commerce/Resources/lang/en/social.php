<?php

declare(strict_types=1);

// ⭐ D6গ — Facebook/Instagram/TikTok ([[SocialEvents]])
return [
    'title' => 'Facebook, Instagram and TikTok',
    'note' => 'They take the product list from the feed address above. With the pixel ID and server key here, each web order is reported to them from the server, so they know which ad brought it. The buyer\'s phone is sent only as a hash; no name or address.',
    'kind' => [
        'meta' => 'Meta (Facebook + Instagram)',
        'tiktok' => 'TikTok',
    ],
    'pixel_id' => 'Pixel ID',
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
