<?php

declare(strict_types=1);

return [
    'taken' => 'Backup taken: :name (:size) — copied to :copies destination(s).',
    'taken_nowhere' => 'Backup taken: :name (:size) — ⚠️ but it reached no destination, so the file is only on this server.',

    'destination_added' => 'The destination was added. Test it once now.',
    'destination_ok' => ':name — reached, and written to.',
    'destination_removed' => 'The destination was removed. Past runs keep the name.',

    'no_destination' => 'No destination is set — backups stay on this server only.',
    'no_destination_why' => 'A backup on the same disk goes with the disk. Give it at least one second place — a pendrive, an external drive, or another computer.',

    'nothing_yet' => 'No backup has been taken yet.',
    'download_warning' => 'This one file holds everything the company has — prices, salaries, dues. Keep it somewhere safe.',

    'notify_failed' => '⛔ Last night the backup failed',
    'notify_failed_body' => 'Reason: :reason — until this is put right, every day of work is going unbacked.',
    'notify_failed_no_reason' => 'no reason was recorded',
    'failed_detail_hidden' => 'the backup was not made — only a super admin sees the details',
    // Verification failed: 14 Oct 2026
    'verification_failed' => 'The backup was taken but could not be restored in the check. Nothing can be restored from this copy. Take it again and look at the reason.',
    'lock_on' => 'The lock on outside copies is on. Key mark: :mark',
    'lock_keep_the_key' => 'Put this line in .env, and keep the key outside the server too (not beside the backups). Lose it and the locked copies never open again.',
];
