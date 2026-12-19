<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ যাচাইয়ের পর্দায় প্রতি সারিতে "আগে → পরে" (MRG, ২১ ডিসেম্বর ২০২৬ — দামের ফাইল): বসানোর আগেই চোখে পড়ে কোন দাম কী হচ্ছে।
 *
 * ⓘ কেবল ভুলহীন সারিতে ডাকা হয় ([[ImportRunner::check()]]); কিছু সেভ করে না।
 */
interface PreviewsARow extends Importer
{
    /** @param  array<string, string>  $row */
    public function preview(array $row): string;
}
