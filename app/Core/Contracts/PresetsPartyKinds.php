<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\Company;

/**
 * ⭐ নতুন কোম্পানির গ্রাহক/সরবরাহকারীর ডিফল্ট ধরন, ব্যবসার ধরন মেনে (মালিক, ১৬ ডিসেম্বর ২০২৬) — কোর মাস্টার ডেটা চেনে না, চুক্তি চেনে।
 * ⓘ বাস্তবায়ন মাস্টার ডেটার ([[App\Modules\MasterData\Services\PartyKindPresets]]); বাঁধা না থাকলে প্ল্যাটফর্ম কাজটা ছাড়ে (fc20, BoundariesTest)।
 */
interface PresetsPartyKinds
{
    public function presetFor(Company $company, string $businessType): void;
}
