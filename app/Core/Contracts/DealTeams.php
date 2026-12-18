<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ সুযোগ আর গ্রাহকের দল — ভূমিকা ধরে দেখা বা লেখা (CRM দ্বিতীয় ফাঁক ১০; SF Opportunity/Account Teams)।
 *
 * ⚠️ সুযোগ বিক্রয়ের জিনিস, আর বিক্রয় CRM-কে চেনে না — তাই মাঝে এই চুক্তি ([[DealStageGate]]-এর ছাঁচে)।
 * CRM বাস্তবায়ন দেয় (`module.php`-র `bindings`); CRM বন্ধ থাকলে কোরের [[NoDealTeams]] — দল নেই, দেখার দেয়াল আগের মতো।
 */
interface DealTeams
{
    /**
     * বিক্রয়কর্মীর নিজের সুযোগের বাইরে দলের সূত্রে যা দেখা যায় — দেওয়া where-গুচ্ছের ভিতরে `orWhere…` যোগ করে।
     * ⓘ সুযোগের দলে থাকলে সেই সুযোগ; গ্রাহকের দলে থাকলে সেই গ্রাহকের সব সুযোগ।
     */
    public function widen(Builder $query, User $user): void;

    /** দলের সূত্রে এই সুযোগে লেখার অধিকার আছে কি ("edit" ভূমিকা — সুযোগের বা তার গ্রাহকের দলে) */
    public function mayEdit(User $user, int $opportunityId, ?int $customerId): bool;
}
