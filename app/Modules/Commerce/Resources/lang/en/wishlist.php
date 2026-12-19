<?php

declare(strict_types=1);

// ⭐ D5ঝ — wishlist and recommendations ([[Wishlists]], [[Recommendations]])
return [
    'add' => 'Save to wishlist',
    'remove' => 'Remove from wishlist',
    'added' => 'Saved to your wishlist.',
    'removed' => 'Removed from your wishlist.',
    'mine' => 'Wishlist',
    'notify_note' => 'If an item here sells out and comes back, or its price falls to a new low, we will tell you by SMS.',
    // gap 47: price drop on a wished item
    'price_shop_field' => 'Text buyers when a wished product gets cheaper (marketing; only buyers who say yes)',
    'price_alert_on' => 'You get a text when a product here gets cheaper.',
    'price_alert_off' => 'Want a text when a product here gets cheaper? At most one a day.',
    'price_alert_start' => 'Yes, text me',
    'price_alert_stop' => 'Stop these texts',
    'price_alert_saved' => 'Saved.',
    'price_sms' => ':shop — price down on your wishlist: :items. :link',
    'sms' => ':shop — back in stock from your wishlist: :items. :link',
    'pick' => [
        'for_you' => 'For you',
        'popular' => 'Popular',
    ],
    'refuse' => [
        'not_here' => 'This item is not in this shop.',
        'full' => 'A wishlist holds at most :n items.',
    ],
    // ⭐ মাল এলে জানান (শেষ হওয়া পণ্যে)
    'notify_login' => 'Sign in to be told when it is back',
    'notify_me' => 'Tell me when it is back',
    'notify_on' => 'We will text you when it is back',
];
