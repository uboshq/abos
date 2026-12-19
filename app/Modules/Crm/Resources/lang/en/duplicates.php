<?php

declare(strict_types=1);

return [
    'menu' => 'Possible duplicates',
    'title' => 'Possible duplicates',
    'title_note' => 'Records in the same branch that share a phone, an email or a name. Nothing is merged or removed here — open each record to decide.',
    'kinds' => ['customers' => 'Customers', 'contacts' => 'Contacts', 'leads' => 'Leads'],
    'merge_on_lead' => 'To merge, open the lead to keep and use "Merge" there (history and audit are kept)',
    'totals' => ':groups groups, :records records (of :read read)',
    'capped' => 'Only the first :n records were read.',
    'none' => 'No possible duplicates.',
    'why' => ['phone' => 'Same phone', 'email' => 'Same email', 'name' => 'Same name'],
    'not_same' => 'These are different',
    'dismissed' => 'Noted — this group will not show again.',
    'bad_group' => 'Pick at least two records you can see.',
    'one_branch' => 'Records of different branches are never the same customer.',
];
