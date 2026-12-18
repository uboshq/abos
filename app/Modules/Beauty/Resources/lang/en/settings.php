<?php

declare(strict_types=1);

return [
    'enabled' => 'Beauty & Wellness module on',
    'revenue_branch' => 'Prepaid revenue goes to (served = the branch that did the service, sold = the branch that sold it)',
    'breakage' => 'Unused prepaid balance on expiry',
    'slot_minutes' => 'Booking grid (minutes)',
    'hold_minutes' => 'Online slot hold (minutes)',
    'web_deposit_percent' => 'Online booking deposit (% of the price; 0 = none)',
    'web_gift_amounts' => 'Gift card amounts sold online (comma list; empty = none)',
    'web_gift_days' => 'Online gift card life in days (0 = no end)',
    'remind_hours' => 'Reminder SMS this many hours before a booking (0 = off)',
    'queue_token' => 'Queue TV / QR key',
    'queue_avg_min' => 'Average service minutes (walk-in wait estimate)',
    'queue_chairs' => 'Chairs for walk-ins',
    'service_charge_percent' => 'Service charge (%)',
    'service_charge_code' => 'Service charge product code',
    'franchise_cooling_days' => 'Franchise: days between disclosure and signing',
    'franchise_vat_percent' => 'Franchise: VAT on royalty (%)',
    'franchise_wht_percent' => 'Franchise: withholding tax on royalty (%)',
    'franchise_bida_cap_percent' => 'Franchise: BIDA remittance cap (%)',
    'franchise_redemption_percent' => 'Franchise: cross-redemption settlement (% of value)',
    'franchise_fixed_price' => 'Franchise: franchisor fixes prices (legal risk — off by default)',
    'freelance_settle' => 'Freelancer: when to settle',
    'freelance_wht_percent' => 'Freelancer: tax withheld at source %',
    'settle' => [
        'per_job' => 'Every job',
        'daily' => 'End of each day',
        'weekly' => 'Weekly (up to last week)',
        'monthly' => 'Monthly (up to last month)',
    ],
    'retention_review' => 'Ask for a review by SMS after each visit',
    'retention_review_hours' => 'Hours after the bill to ask for the review',
    'retention_rebook' => 'Remind guests by SMS to book again (only with SMS consent)',
    'retention_greet' => 'Birthday and anniversary greetings by SMS (only with SMS consent)',
];
