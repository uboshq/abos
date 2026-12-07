<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use RuntimeException;

/**
 * ⭐ বাইরের সফটওয়্যারের এক বা একাধিক কোড এখনো চেনা হয়নি — এন্ট্রিটা অপেক্ষায় যাবে (নমুনা v6, মালিক ৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ভুল নয় (422 নয়): তথ্য ঠিক আছে, শুধু আমাদের কোন সারি সেটা একবার মানুষকে বলে দিতে হবে ([[CodeMap]])।
 */
final class CodesNotMapped extends RuntimeException
{
    /** @param  list<array{kind: string, code: string, name: ?string, phone: ?string, barcode: ?string}>  $missing */
    public function __construct(public readonly array $missing)
    {
        parent::__construct('codes not mapped: '.implode(', ', array_map(fn (array $m) => $m['kind'].' '.$m['code'], $missing)));
    }
}
