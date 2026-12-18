<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Contracts\CustomerServiceContracts;
use App\Modules\Service\Models\Contract;
use Illuminate\Support\Facades\Route;

/**
 * সেবা-চুক্তির খাতা, অন্য মডিউলের জন্য ([[CustomerServiceContracts]]) — CRM-এর অভিযোগ আর নবায়নের কাজ এখান থেকে পড়ে।
 *
 * ⓘ চালু = status active আর তারিখের ভেতরে (Service-এ মেয়াদ তারিখ পেরোলেই শেষ, আলাদা অবস্থা নেই)।
 * ⓘ শাখার দেয়াল পেরিয়ে পড়া হয় (acrossBranches), কারণ রাতের কাজ বা অন্য শাখার মানুষের লেখা অভিযোগও গ্রাহকের
 * নিজের শাখার চুক্তি জানতে চায়; গ্রাহক-ID নিজেই শাখা ঠিক করে দেয়।
 */
final class ServiceCustomerContracts implements CustomerServiceContracts
{
    public function activeOn(int $customerId, string $date): ?array
    {
        $c = Contract::acrossBranches()->where('customer_id', $customerId)->where('status', Contract::ACTIVE)
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)
            ->orderByDesc('ends_on')->orderByDesc('id')->first();

        return $c === null ? null : [
            'id' => (int) $c->id, 'document_no' => (string) $c->document_no, 'title' => (string) $c->title,
            'ends_on' => $c->ends_on->toDateString(),
        ];
    }

    public function one(int $contractId): ?array
    {
        $c = Contract::query()->whereKey($contractId)->first();

        return $c === null ? null : [
            'id' => (int) $c->id, 'customer_id' => (int) $c->customer_id, 'document_no' => (string) $c->document_no,
            'title' => (string) $c->title, 'status' => (string) $c->status, 'ends_on' => $c->ends_on->toDateString(),
        ];
    }

    public function ofCustomer(int $customerId): array
    {
        $show = Route::has('service.contract.show');

        return Contract::query()->where('customer_id', $customerId)->orderByDesc('id')->limit(50)->get()
            ->map(fn (Contract $c) => [
                'id' => (int) $c->id, 'document_no' => (string) $c->document_no, 'title' => (string) $c->title,
                'status' => $c->status === Contract::ACTIVE && $c->ends_on->isPast() ? 'expired' : (string) $c->status,
                'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on->toDateString(),
                'url' => $show ? route('service.contract.show', $c->id) : null,
            ])->values()->all();
    }

    public function endingBetween(int $companyId, string $from, string $to): array
    {
        return Contract::acrossBranches()->where('company_id', $companyId)->where('status', Contract::ACTIVE)
            ->whereDate('ends_on', '>=', $from)->whereDate('ends_on', '<=', $to)->orderBy('ends_on')->get()
            ->map(fn (Contract $c) => [
                'id' => (int) $c->id, 'customer_id' => (int) $c->customer_id, 'branch_id' => (int) $c->branch_id,
                'document_no' => (string) $c->document_no, 'title' => (string) $c->title, 'ends_on' => $c->ends_on->toDateString(),
            ])->values()->all();
    }
}
