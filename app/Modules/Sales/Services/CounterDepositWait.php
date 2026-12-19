<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\DocumentStatus;
use App\Models\Approval;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\VoucherApproval;
use App\Modules\Accounts\Services\VoucherSigning;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Support\Collection;

/**
 * ⭐ কাউন্টারের জমা-ভাউচার সইয়ের অপেক্ষায় কি না — নিজে `pending` গুনে নয়, ভাউচারের একমাত্র উত্তর থেকে
 * ([[VoucherApproval::signingOf()]] / [[VoucherApproval::waitingIds()]]; CO, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বোর্ডের পথের হুবহু: অনুরোধের পরে ভাউচার বদলালে অনুরোধটা বাসি ([[VoucherSigning::STALE]]) — অপেক্ষা নয়, খসড়া; পরের পোস্টে
 * ভাউচারের নিজের পথ ([[VoucherApproval::stopping()]]) পুরনোটা তুলে নতুন সই চায়। ⛔ আগে কাউন্টার বাসি অনুরোধকেও "সইয়ের অপেক্ষায়"
 * বলত — বিলটা এমন সইয়ের জন্য আটকে থাকত যে সই পড়লেও কাগজ ঢাকত না।
 * ⓘ চালান আর বিলের নিজের সই এখানে নয় — ওরা ছাপ রাখে না, তাদের `pending` আগের মতো ডাকার জায়গায়।
 */
final class CounterDepositWait
{
    /** অপেক্ষার অবস্থা — বাসি নয় */
    public const AWAITING = [VoucherSigning::AWAITING];

    /** বাসি — তুলে নেওয়ার যোগ্য, অপেক্ষা নয় */
    public const STALE = [VoucherSigning::STALE];

    /** শেষ সিদ্ধান্ত যা এখনো এই কাগজের — অপেক্ষা, সই, বা "না" */
    public const STANDING = [VoucherSigning::AWAITING, VoucherSigning::SIGNED, VoucherSigning::REJECTED];

    public function __construct(
        private readonly VoucherApproval $signing,
        private readonly ApprovalEngine $approvals,
    ) {}

    /**
     * এই বিলগুলোর বিপরীতে লেখা ভাউচার — শাখার দেয়াল ছাড়া (বিলের নিজের কাগজ), কোম্পানির দেয়াল মডেলের।
     *
     * @param  list<int>  $invoiceIds
     * @return Collection<int, Voucher>
     */
    public function vouchersOf(array $invoiceIds, bool $draftsOnly = false): Collection
    {
        if ($invoiceIds === []) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        return Voucher::acrossBranches()
            ->where('against_type', SalesInvoice::drillSourceType())
            ->whereIn('against_id', $invoiceIds)
            ->when($draftsOnly, fn ($q) => $q->where('status', DocumentStatus::DRAFT))
            ->orderBy('id')
            ->get();
    }

    /**
     * প্রতিটা ভাউচারের সইয়ের অবস্থা — [[VoucherSigning]]-এর নাম, বা null।
     *
     * @param  Collection<int, Voucher>  $vouchers
     * @return array<int, ?string>
     */
    public function states(Collection $vouchers): array
    {
        return $vouchers->isEmpty() ? [] : $this->signing->signingOf(new \Illuminate\Database\Eloquent\Collection($vouchers->all()), false);
    }

    /**
     * যে ভাউচারের অবস্থা এগুলোর একটা, তার সবশেষ অনুরোধ — [[decide()]] যে সারি পড়ে সেটাই ([[ApprovalEngine::latestFor()]])।
     *
     * @param  Collection<int, Voucher>  $vouchers
     * @param  list<string>  $states
     * @param  array<int, ?string>|null  $known  আগে তোলা [[states()]] — আবার না গুনতে
     * @return Collection<int, Approval>
     */
    public function requests(Collection $vouchers, array $states, ?array $known = null): Collection
    {
        $state = $known ?? $this->states($vouchers);

        return $vouchers
            ->filter(fn (Voucher $v) => in_array($state[(int) $v->id] ?? null, $states, true))
            ->map(function (Voucher $v): ?Approval {
                $action = $this->signing->actionFor($v);

                return $action === null ? null : $this->approvals->latestFor($v, $action);
            })
            ->filter()
            ->values();
    }

    /**
     * কোম্পানির যে ভাউচারগুলো সত্যিই সইয়ের অপেক্ষায় (বাসি বাদ) — SQL-এর ছাঁকনির জন্য।
     *
     * @return list<int>
     */
    public function awaitingIds(): array
    {
        return $this->signing->waitingIds()['awaiting'];
    }
}
