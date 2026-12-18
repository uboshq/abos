<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\AccountParent;
use App\Modules\Customer\Models\Customer;
use InvalidArgumentException;

/**
 * CRM বাড়তি অংশ — অ্যাকাউন্টের ধাপক্রম (Salesforce "Parent Account", Dynamics "Parent account"-এর মতো):
 *
 * - এক গ্রাহকের একটাই ওপর; নিজে নিজের ওপর নয়; চক্র নয় (A→B→A); গভীরতা MAX_DEPTH পর্যন্ত।
 * - ⛔ ওপর আর নিচ একই কোম্পানি আর একই শাখার — অন্য শাখার একই নামের দোকান অন্য গ্রাহক (মালিক, ১২ ডিসেম্বর)।
 * - ⛔ এখানে টাকা নেই: গাছটা কেবল কে কার — বিল, বাকি, সীমা প্রত্যেক গ্রাহকের নিজের খাতায়, কখনো যোগ হয় না।
 */
final class AccountTree
{
    public const MAX_DEPTH = 6;

    public function setParent(Customer $customer, ?Customer $parent, ?int $by = null): void
    {
        if ($parent === null) {
            AccountParent::query()->where('customer_id', $customer->id)->get()->each->delete();

            return;
        }
        $this->mustBe((int) $parent->id !== (int) $customer->id, 'A customer is not its own head office.');
        $this->mustBe((int) $parent->company_id === (int) $customer->company_id, 'The head office is in another company.');
        $this->mustBe($parent->branch_id !== null && (int) $parent->branch_id === (int) $customer->branch_id,
            'The head office belongs to another branch — each branch has its own customer.');
        $this->mustBe(! in_array((int) $customer->id, $this->ancestors($parent), true), 'That would make a circle.');
        $this->mustBe(count($this->ancestors($parent)) + 1 + $this->height($customer) <= self::MAX_DEPTH, 'The tree would be deeper than '.self::MAX_DEPTH.' levels.');

        $link = AccountParent::query()->firstOrNew(['customer_id' => $customer->id], ['company_id' => $customer->company_id]);
        $link->parent_customer_id = $parent->id;
        $link->set_by = $by;
        $link->save();
    }

    /** @return list<int> ওপরের দিকে, কাছের আগে */
    public function ancestors(Customer $customer): array
    {
        $out = [];
        $id = (int) $customer->id;
        while (count($out) <= self::MAX_DEPTH) {
            $parent = AccountParent::query()->where('customer_id', $id)->value('parent_customer_id');
            if ($parent === null || in_array((int) $parent, $out, true)) {
                break;
            }
            $out[] = $id = (int) $parent;
        }

        return $out;
    }

    /** @return list<int> নিচের সবাই (নাতি-পুতিসহ), নিজে বাদে */
    public function descendants(Customer $customer): array
    {
        $out = [];
        $level = [(int) $customer->id];
        for ($depth = 0; $depth < self::MAX_DEPTH && $level !== []; $depth++) {
            $level = AccountParent::query()->whereIn('parent_customer_id', $level)->pluck('customer_id')->map(fn ($v) => (int) $v)
                ->reject(fn (int $id) => in_array($id, $out, true) || $id === (int) $customer->id)->values()->all();
            array_push($out, ...$level);
        }

        return $out;
    }

    private function height(Customer $customer): int
    {
        $height = 0;
        $level = [(int) $customer->id];
        while ($height < self::MAX_DEPTH) {
            $level = AccountParent::query()->whereIn('parent_customer_id', $level)->pluck('customer_id')->all();
            if ($level === []) {
                break;
            }
            $height++;
        }

        return $height;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
