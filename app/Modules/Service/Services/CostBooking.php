<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Service\Models\CommissionPayout;
use App\Modules\Service\Models\JobSublet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ২০৭, ২০৮ — সার্ভিসের খরচ খাতায়: বাইরের মেরামতকারীর খরচ ([[JobSublet]], ফেরতের সময় লেখা আসল খরচ) আর
 *   টেকনিশিয়ানের কমিশন ([[CommissionPayout]]) — দুটোই আগে কেবল সার্ভিসে লেখা থাকত, খাতায় যেত না।
 *   এখন টাকা দেওয়ার **খসড়া** ভাউচার (খরচের খাত ডেবিট, টাকার খাত ক্রেডিট); হিসাবরক্ষক ভাউচারের পর্দায় দেখে পাকা করেন।
 *   ⓘ একটা সারিতে একটাই; আগেরটা বাতিল হলে আবার। শাখা: কাজের (বাইরের মেরামত) বা টেকনিশিয়ানের (কমিশন)।
 */
final class CostBooking
{
    public const KINDS = ['sublet', 'payout'];

    public function __construct(private readonly VoucherService $vouchers) {}

    public static function state(?Voucher $voucher): string
    {
        return $voucher === null || $voucher->isCancelled() ? 'unbooked' : ($voucher->isPosted() ? 'posted' : 'draft');
    }

    public static function moneyAccount(int $id): ?Account
    {
        return Account::query()->whereKey($id)->whereIn('money_kind', Account::MONEY_KINDS)->where('is_group', false)->where('is_active', true)->first();
    }

    public static function expenseAccount(int $id): ?Account
    {
        return Account::query()->whereKey($id)->where('type', Account::EXPENSE)->where('is_group', false)->where('is_active', true)->first();
    }

    public function book(string $kind, int $id, Account $money, Account $expense): Voucher
    {
        return DB::transaction(function () use ($kind, $id, $money, $expense): Voucher {
            /** @var JobSublet|CommissionPayout $row */
            $row = ($kind === 'sublet' ? JobSublet::query() : CommissionPayout::query())->lockForUpdate()->findOrFail($id);
            [$amount, $branch, $narration] = $this->facts($kind, $row);
            if ($amount === null || bccomp($amount, '0', 4) <= 0) {
                throw ValidationException::withMessages(['ids' => __('service::validation.cost_book_nothing')]);
            }
            $old = $row->voucher_id === null ? null : Voucher::query()->find($row->voucher_id);
            if (self::state($old) !== 'unbooked') {
                throw ValidationException::withMessages(['ids' => __('service::validation.claim_book_twice', ['no' => (string) $old?->document_no])]);
            }
            $type = Voucher::PAYMENT;
            $voucher = $this->vouchers->create([
                'type' => $type, 'trx_date' => Carbon::today()->toDateString(), 'branch_id' => $branch,
                'narration' => mb_substr($narration, 0, 250),
            ], $this->vouchers->twoLineEntry(type: $type, fromAccountId: (int) $money->id, toAccountId: (int) $expense->id, amount: $amount));
            $row->forceFill(['voucher_id' => $voucher->id])->save();

            return $voucher;
        });
    }

    /** @return array{0: ?string, 1: ?int, 2: string} অঙ্ক, শাখা, বিবরণ */
    private function facts(string $kind, Model $row): array
    {
        if ($row instanceof JobSublet) {
            $job = \App\Modules\Service\Models\JobCard::acrossBranches()->find($row->job_card_id);

            return [$row->returned_at === null || $row->cost === null ? null : bcadd((string) $row->cost, '0', 4), $job?->branch_id === null ? null : (int) $job->branch_id,
                (string) __('service::message.sublet_book_narration', ['no' => (string) $job?->document_no, 'vendor' => (string) $row->vendor_name])];
        }
        /** @var CommissionPayout $row */
        $tech = \App\Modules\Service\Models\Technician::query()->withoutGlobalScopes()->find($row->technician_id);

        return [bcadd((string) $row->amount, '0', 4), $tech?->branch_id === null ? null : (int) $tech->branch_id,
            (string) __('service::message.payout_book_narration', ['name' => (string) $tech?->name(), 'from' => (string) $row->period_from?->format('d/m/Y'), 'to' => (string) $row->period_to?->format('d/m/Y')])];
    }
}
