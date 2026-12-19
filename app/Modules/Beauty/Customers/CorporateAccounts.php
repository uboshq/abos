<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Customers;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Beauty\Imports\ImportCells;
use App\Modules\Beauty\Models\CorporateAccount;
use App\Modules\Beauty\Models\CorporateCharge;
use App\Modules\Beauty\Models\CorporateMember;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কর্পোরেট বাকি (পরিকল্পনার সারি ৫৭; CO, ১৯ ডিসেম্বর ২০২৬) — একটা প্রতিষ্ঠান সেলুনে খাতা খোলে, তার কর্মীরা তার নামে সেবা নেন,
 *   মাসে একটা হিসাবের কাগজ।
 * ⓘ এক ইঞ্জিন: প্রতিষ্ঠান একজন সাধারণ গ্রাহক (Customer), আর কর্মীর বিউটি বিলটা Sales-এর বাকি-বিক্রি — বিলের গ্রাহক প্রতিষ্ঠান,
 *   পাওনা প্রতিষ্ঠানের নামে, বাকির সীমা আর আদায় Sales-এর নিজের নিয়মে ([[\App\Modules\Beauty\Services\BeautyCheckout::billBooking()]]
 *   → কাউন্টারে ক্যাশিয়ার টাকা না নিয়ে বিলটা নেন)। সেলুনের নিজের কোনো খাতা নেই — এখানে কেবল কে কার কর্মী আর কোন বিল কার সেবা।
 * ⓘ মাসের কাগজ = সেই মাসে প্রতিষ্ঠানের নামে যাওয়া পাকা বিলগুলো, কর্মী ধরে ([[statement()]]); টাকা নেওয়া Sales-এর আদায়ে।
 * ⛔ কর্মীপ্রতি মাসের সীমা (ফাঁকা = সীমা নেই) — বাতিল বা মোছা বিল বাদে, এই বিলসহ; ছাড়ালে বিল হয় না।
 */
final class CorporateAccounts
{
    public function open(Customer $company, ?string $limit, ?int $by): CorporateAccount
    {
        if (CorporateAccount::query()->where('customer_id', $company->id)->exists()) {
            throw ValidationException::withMessages(['customer' => __('beauty::corporate.already_open')]);
        }

        return CorporateAccount::query()->create(['customer_id' => $company->id, 'member_monthly_limit' => $this->limit($limit),
            'is_active' => true, 'created_by' => $by]);
    }

    public function update(CorporateAccount $account, ?string $limit, bool $active): void
    {
        $account->forceFill(['member_monthly_limit' => $this->limit($limit), 'is_active' => $active])->save();
    }

    /** কর্মী — ফোন দিয়ে; নতুন হলে গ্রাহক হয়ে যান ([[CustomerByPhone]]); এক অতিথি এক প্রতিষ্ঠানেই */
    public function addMember(CorporateAccount $account, string $phone, ?string $name, ?int $by): CorporateMember
    {
        if (! ImportCells::phoneLooksRight($phone)) {
            throw ValidationException::withMessages(['phone' => __('beauty::corporate.phone_bad')]);
        }
        $guestId = ImportCells::customerByPhone($phone)?->id
            ?? app(CustomerByPhone::class)->forPhone((int) CompanyContext::id(), $phone, $name, (int) CompanyContext::branchId());
        if ((int) $guestId === (int) $account->customer_id) {
            throw ValidationException::withMessages(['phone' => __('beauty::corporate.member_is_company')]);
        }

        $had = CorporateMember::query()->where('customer_id', $guestId)->first();
        if ($had !== null && (int) $had->corporate_account_id !== (int) $account->id && $had->is_active) {
            throw ValidationException::withMessages(['phone' => __('beauty::corporate.member_elsewhere')]);
        }
        if ($had !== null) {
            $had->forceFill(['corporate_account_id' => $account->id, 'is_active' => true])->save();

            return $had;
        }

        return CorporateMember::query()->create(['corporate_account_id' => $account->id, 'customer_id' => $guestId, 'is_active' => true, 'created_by' => $by]);
    }

    public function removeMember(CorporateMember $member): void
    {
        $member->forceFill(['is_active' => false])->save();
    }

    /**
     * অতিথি কোনো চালু প্রতিষ্ঠানের চালু কর্মী কিনা — ডেস্কের "প্রতিষ্ঠানের নামে" ঘরের জন্য।
     *
     * @return array{account: CorporateAccount, member: CorporateMember, company: string}|null
     */
    public function memberOf(?int $guestId): ?array
    {
        if ($guestId === null) {
            return null;
        }
        $member = CorporateMember::query()->where('customer_id', $guestId)->where('is_active', true)->first();
        $account = $member === null ? null : CorporateAccount::query()->whereKey($member->corporate_account_id)->where('is_active', true)->first();
        if ($account === null) {
            return null;
        }
        $company = Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->find((int) $account->customer_id);

        return $company === null ? null : ['account' => $account, 'member' => $member, 'company' => $company->name()];
    }

    /** কর্মীর এই মাসে প্রতিষ্ঠানের নামে কত — বাতিল বা মোছা বিল বাদে (ধরে রাখা বিলও গোনা: সীমা আগেই আটকায়) */
    public function usedThisMonth(CorporateAccount $account, int $guestId, CarbonImmutable $day): string
    {
        $sum = DB::table('bw_corporate_charges as c')->join('sal_invoices as i', 'i.id', '=', 'c.sales_invoice_id')
            ->where('c.company_id', CompanyContext::id())->where('i.company_id', CompanyContext::id())
            ->where('c.corporate_account_id', $account->id)->where('c.member_customer_id', $guestId)
            ->where('i.status', '!=', DocumentStatus::CANCELLED)->whereNull('i.deleted_at')
            ->whereBetween('i.trx_date', [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()])
            ->sum('i.total');

        return bcadd((string) $sum, '0', 4);
    }

    /** বিলটা প্রতিষ্ঠানের নামে লেখা — সীমা দেখে; ছাড়ালে থামে (ডাকা হয় বিলের লেনদেনের ভেতরে, তাই বিলও ফেরে) */
    public function charge(CorporateAccount $account, int $guestId, SalesInvoice $invoice, ?int $appointmentId, CarbonImmutable $day): CorporateCharge
    {
        if ($account->member_monthly_limit !== null) {
            $after = bcadd($this->usedThisMonth($account, $guestId, $day), (string) $invoice->total, 4);
            if (bccomp($after, (string) $account->member_monthly_limit, 4) > 0) {
                throw ValidationException::withMessages(['to_company' => __('beauty::corporate.over_limit', [
                    'limit' => \App\Core\Support\Money::format((string) $account->member_monthly_limit),
                ])]);
            }
        }

        return CorporateCharge::query()->create(['corporate_account_id' => $account->id, 'member_customer_id' => $guestId,
            'sales_invoice_id' => $invoice->id, 'appointment_id' => $appointmentId, 'created_by' => auth()->id()]);
    }

    /**
     * মাসের কাগজ — সেই মাসে প্রতিষ্ঠানের নামে যাওয়া পাকা বিল, তারিখ ধরে; কর্মী ধরে যোগ।
     *
     * @return array{rows: list<array{day: string, no: string, invoice_id: int, member: string, total: string}>, members: array<string, string>, total: string, waiting: int, waiting_bills: list<array{invoice_id: int, no: string}>}
     */
    public function statement(CorporateAccount $account, CarbonImmutable $month): array
    {
        $company = (int) CompanyContext::id();
        $base = fn () => DB::table('bw_corporate_charges as c')->join('sal_invoices as i', 'i.id', '=', 'c.sales_invoice_id')
            ->where('c.company_id', $company)->where('i.company_id', $company)->where('c.corporate_account_id', $account->id)
            ->whereNull('i.deleted_at')
            ->whereBetween('i.trx_date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()]);

        $found = $base()->whereIn('i.status', DocumentStatus::POSTED)->orderBy('i.trx_date')->orderBy('i.id')
            ->get(['i.id', 'i.trx_date', 'i.document_no', 'i.total', 'c.member_customer_id']);
        $names = Customer::query()->withoutGlobalScopes()->where('company_id', $company)
            ->whereIn('id', $found->pluck('member_customer_id')->unique()->all())->get()->mapWithKeys(fn (Customer $c) => [(int) $c->id => $c->name()]);

        $rows = [];
        $members = [];
        $total = '0.0000';
        foreach ($found as $r) {
            $name = (string) ($names[(int) $r->member_customer_id] ?? '—');
            $amount = bcadd((string) $r->total, '0', 4);
            $rows[] = ['day' => substr((string) $r->trx_date, 0, 10), 'no' => (string) $r->document_no, 'invoice_id' => (int) $r->id, 'member' => $name, 'total' => $amount];
            $members[$name] = bcadd($members[$name] ?? '0', $amount, 4);
            $total = bcadd($total, $amount, 4);
        }

        // ⓘ অপেক্ষার বিলগুলোর নম্বরও — ডেমোতে DRF-0007 কাউন্টারের তালিকা থেকে সরে গিয়ে খুঁজে পাওয়া যাচ্ছিল না; কাগজের পাতা এখন নাম ধরে দেখায়
        $waiting = $base()->where('i.status', DocumentStatus::DRAFT)->orderBy('i.id')->get(['i.id', 'i.document_no'])
            ->map(fn ($r) => ['invoice_id' => (int) $r->id, 'no' => (string) $r->document_no])->all();

        return ['rows' => $rows, 'members' => $members, 'total' => $total, 'waiting' => count($waiting), 'waiting_bills' => $waiting];
    }

    private function limit(?string $limit): ?string
    {
        $limit = trim((string) $limit);

        return $limit === '' ? null : bcadd($limit, '0', 4);
    }
}
