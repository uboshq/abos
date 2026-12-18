<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Core\Events\DomainEvent;
use App\Modules\Sales\Models\SalesReturn;

/**
 * একটা বিক্রয় ফেরত খাতায় বসে গেল ([[InvoiceConfirmed]]-এর জোড়া; ১৯ ডিসেম্বর ২০২৬, বিউটির কমিশন ফেরতে উল্টো সারি)।
 *
 * করতে পারে: কমিশন উল্টো করা, বিজ্ঞপ্তি। **করতে পারে না: হিসাবের দাখিলা, স্টক** — ওগুলো confirm()-এর ভেতরে হয়ে গেছে।
 */
final class SalesReturnConfirmed extends DomainEvent
{
    public static function from(SalesReturn $return): self
    {
        return new self(
            publicId: (string) $return->public_id,
            payload: [
                'document_no' => (string) $return->document_no,
                'total' => (string) $return->total,
                'trx_date' => (string) $return->trx_date->toDateString(),
            ],
        );
    }
}
