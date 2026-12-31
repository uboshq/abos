<?php

declare(strict_types=1);

// ⭐ কার্ড মেশিনের পাতা — রিটেইল (৩১ ডিসেম্বর ২০২৬; [[CardMachineController]])
return [
    'title' => 'Card machines',
    'lead' => 'Which counter\'s card machine belongs to which bank. Card money reaches the bill only when the machine approves it.',
    'name' => 'Machine name',
    'method' => 'Bank card',
    'driver' => 'How it works',
    'driver_manual' => 'By hand: type the slip number',
    'driver_signed_callback' => 'Connected: the machine takes the amount and sends the result',
    'ref' => 'Terminal ID (TID)',
    'state' => 'Status',
    'on' => 'On',
    'off' => 'Off',
    'add' => 'Add machine',
    'save' => 'Save',
    'saved' => 'Card machine saved.',
    'none' => 'No card machine yet.',
    'noun' => 'machines',
    'search' => 'Find a machine, terminal ID or card',
    'edit' => 'Change machine',
    'back' => 'Back to card machines',
    'turn_on' => 'Turn on',
    'turn_off' => 'Turn off',
    'binds' => 'Once a machine is bound, that bank\'s card money needs the machine\'s approval before it goes on a bill. Turn the machine off to work as before.',
    'secret' => 'The machine\'s secret key',
    'secret_once' => 'Copy it into the machine or its connector now. This key will not be shown again.',
    'new_secret' => 'Make a new secret key (the old one stops at once)',
    'doors' => 'Machine addresses',
    'doors_how' => 'Put these two addresses and the secret key in the settings of the machine or its connector. Every request is signed with the key: X-ABOS-Timestamp and X-ABOS-Signature = sha256=HMAC(time.body).',
    'door_next' => 'Take the next amount',
    'door_result' => 'Send the result',
];
