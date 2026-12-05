<?php

declare(strict_types=1);

// ⭐ External door, ABOS link, Excel import and phone — sample v4 screens 19–22 (owner, 5 Dec 2026)
return [
    'not_found' => ':what not found — check the code or number.',
    'not_your_distributor' => 'This key cannot send another distributor\'s data.',
    'kind_not_on_phone' => 'Primary (lifting) is not entered from the phone — use the office or the web.',
    'key_unknown' => 'The key was not recognised, or it has been revoked.',
    'scope_missing' => 'This key is not allowed to ":scope".',
    // Screen 19 — API keys
    'new_key' => 'New key',
    'make_key' => 'Make the key',
    'new_key_info' => 'One key = one outside software. With a distributor picked, the key sends and reads only that distributor\'s data. The key text is shown once.',
    'key_made' => 'The key for ":name" is made.',
    'key_revoked' => 'The key for ":name" is revoked — nothing gets in with it from now on.',
    'token_once' => 'The key for ":name" — keep it now',
    'token_keep' => 'This text will never be shown again. If it is lost, revoke the old key and make a new one.',
    'key_count' => '{0} No keys|{1} :count key|[2,*] :count keys',
    'key_search' => 'Name or last 4 characters',
    'no_keys' => 'No keys yet — press "New key" to let outside software send data.',
    'head_office' => 'Head office (all distributors)',
    'revoked' => 'Revoked',
    'revoked_on' => 'Revoked :at',
    'revoke' => 'Revoke key',
    'revoke_confirm' => 'Revoke the key for ":name"? That software will not be able to send anything.',
    'sample_title' => 'A sample send',
    'sample_note' => 'Every send has its own "Idempotency-Key"; the same key again returns the first answer, never a second entry. ABOS counts the money itself — quantity × rate.',
    'refused_title' => '{0} Nothing refused today|{1} :count refused today|[2,*] :count refused today',
    'none_refused' => 'Nothing was refused today.',
    'field' => [
        'kind' => 'Key type',
        'whose' => 'Whose',
        'scopes' => 'What it may do',
        'last_used' => 'Last used',
        'sent_today' => 'Sent today',
        'refused_today' => 'Refused today',
        'remote_url' => 'Their ABOS address',
    ],
    'kind' => [
        'api' => 'Other software (API)',
        'abos' => 'Distributor\'s ABOS',
    ],
    'scope' => [
        'read' => 'Read products, distributors and outlets',
        'primary' => 'Send primary',
        'secondary' => 'Send IMS',
        'delivery' => 'Send delivery',
        'return' => 'Send returns',
        'collection' => 'Send collections',
    ],
];
