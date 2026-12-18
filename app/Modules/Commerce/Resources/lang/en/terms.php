<?php

declare(strict_types=1);

// Gap 40 — the buyer accepts the shop's terms at checkout
return [
    'field' => 'Terms page (end of its address)',
    'hint' => 'The address of one of the shop\'s own pages, for example terms. When set and the page is published, the buyer must tick it at checkout and the order keeps the time of acceptance. Empty = not asked.',
    'accept_before' => 'I have read and accept the shop\'s',
    'link' => 'terms and conditions',
    'accepted' => 'Terms accepted',
];
