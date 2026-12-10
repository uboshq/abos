<?php

declare(strict_types=1);

// ⭐ API document (sample v6 screen 27) — English. Field and path names as the machine reads them.
return [
    'title' => 'API document · for the programmer of another software',
    'info' => "How your depot's or company's software sends sales, stock and collections to Sales Intelligence. Every detail is in the OpenAPI file; this page is its readable form.",
    'openapi' => '⤓ OpenAPI file',
    'test_key' => 'Get a test key',
    'toc' => 'Contents',
    'field' => 'Field', 'type' => 'Type', 'required' => 'Required?', 'meaning' => 'Meaning', 'yes' => 'yes', 'no' => 'no',
    't_text' => 'text', 't_date' => 'date', 't_number' => 'number', 't_money' => 'money',
    'example' => 'Example',
    's' => [
        'start' => ['h' => 'Start', 'p' => 'Every path starts with :base. Each call needs Authorization: Bearer <key>; send JSON, get JSON back. Up to 120 calls a minute per key; beyond that 429, with when to call again.'],
        'keys' => ['h' => 'Keys and scopes', 'p' => "A live key starts with abos_si_ and is shown once; we keep only its hash. A test key starts with abos_si_test_: everything is checked, nothing is kept. Each key has its own scopes: read, primary, secondary, delivery, return, collection, stock. A depot's key needs the depot owner's \"yes\", and he can stop it at any time."],
        'idem' => ['h' => 'The same send twice', 'p' => 'Every writing call needs an Idempotency-Key (your own unique text). The same key again returns the original answer exactly, and no second entry is made; the same key with other content gets 409.'],
        'errors' => ['h' => 'Error answers', 'p' => '401 unknown or stopped key · 403 no permission for this data, or the depot has not said yes · 409 other content under the same Idempotency-Key · 422 wrong, with the reason per field · 429 too many calls in a minute.'],
        'entries' => ['h' => 'POST /entries — entries (5 kinds)', 'p' => 'One path, five kinds: kind = primary, secondary, delivery, return, collection. The key needs that kind as a scope. We always compute the money (qty × rate); a sent total is never taken. Answers: 201 landed · 202 some codes are not matched yet — the whole entry waits and lands by itself once the codes are matched.'],
        'stock' => ['h' => "POST /stock — the depot's stock", 'p' => 'Day-end stock by product (scope stock). Sending again the same day replaces it; products not sent are removed. Send zeros too — "out" and "unknown" are different.'],
        'read' => ['h' => 'GET — reading', 'p' => 'GET /products · GET /distributors · GET /outlets · GET /team (the SR list) — to match your codes to ours. GET /results?from=&to= — the results of your sends (landed, waiting, refused), up to 31 days per call. Scope read.'],
        'hook' => ['h' => 'News — webhook and signature', 'p' => 'Give the key a webhook address (https only) and we send news: entry.landed, entry.waiting, entry.dropped, entry.decided. Each carries X-SI-Signature: t=<unix>,v1=<hex>; v1 = HMAC-SHA256("<t>.<body>", your secret). Drop news older than 5 minutes so nobody can replay old news.'],
    ],
    'f' => [
        'kind' => 'secondary (IMS), primary, delivery, return, collection',
        'entry_date' => 'the sale day; a future day is refused',
        'distributor' => "the depot code; a depot's own key cannot send another depot",
        'sr' => 'the SR code in your software; we match it',
        'outlet' => 'the outlet code',
        'product' => 'product code or barcode',
        'qty' => 'quantity, in pieces',
        'rate' => "rate; if left out, the product's own rate",
    ],
];
