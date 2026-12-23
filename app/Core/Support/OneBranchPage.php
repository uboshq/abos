<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * ⭐ এক শাখার পাতা — উপরের বারে "সব শাখা" থাকলে কারণসহ একটা পাতা, শুধু ৪০৪ নয় (মালিকের নির্দেশে mgo ডেমোর A–Z হাঁটা,
 *   ২৩ ডিসেম্বর ২০২৬: সেলুনের "আজ" আর "লাইন" মালিকের কাছে কারণ ছাড়া ৪০৪ দিত — মালিক সাধারণত "সব শাখা"-তেই থাকেন)।
 *
 * ⓘ শাখা কোথা থেকে: হেডারে বাছা এক শাখা ([[ViewedBranch::one()]]), নয়তো প্রসঙ্গের শাখা — আগের নিয়মই।
 */
final class OneBranchPage
{
    public static function branch(): int
    {
        $branch = ViewedBranch::one() ?? CompanyContext::branchId();

        if ($branch === null) {
            throw new HttpResponseException(response()->view('errors.pick-branch', [], 409));
        }

        return (int) $branch;
    }
}
