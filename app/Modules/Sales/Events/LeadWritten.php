<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Core\Events\DomainEvent;
use App\Modules\Sales\Models\Lead;

/**
 * ⭐ একটা লিড লেখা হলো — নতুন বা বদলানো (CRM ধাপ C2, ১৬ ডিসেম্বর ২০২৬)।
 *
 * ⓘ শোনে CRM: কোম্পানির নিয়মে স্কোর গোনে, আর নতুন লিডে কারো নাম না থাকলে বণ্টনের নিয়মে কাউকে দেয়।
 * ⓘ বিক্রি CRM-কে চেনে না (মডিউলের দেয়াল), তাই খবরটা এই পথে যায়।
 */
final class LeadWritten extends DomainEvent
{
    public static function from(Lead $lead, bool $created, bool $ownerNamed): self
    {
        return new self(
            publicId: (string) $lead->public_id,
            payload: ['lead_id' => (int) $lead->id, 'created' => $created, 'owner_named' => $ownerNamed],
            companyId: (int) $lead->company_id,
        );
    }
}
