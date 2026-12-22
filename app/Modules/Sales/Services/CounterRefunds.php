<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Engines\Approval\OwnerSelfApproval;
use App\Core\Services\NotificationService;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\MoneyAccountRule;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\CounterRefund;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ টাকা ফেরতের পথ আর তার অনুমোদন (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬)।
 *
 * ── পথ ───────────────────────────────────────────────────────────────
 *  · মাল ফেরতের টাকা যে পথে এসেছিল সে পথে: নগদ ড্রয়ার থেকে, কার্ড/MFS সেই উপায়ের খাত থেকে রেফারেন্সসহ। বিলের পথ আসে বিলের
 *    `tender_parts` থেকে (ফেরতটা নগদের ভাগ থেকে বাদ), না থাকলে (পুরনো বিল) বিলের আদায়ের ভাউচার থেকে ([[waysOf()]])।
 *  · কয়েক পথে দেওয়া বিল আংশিক ফেরত হলে কোন পথে কত — কাউন্টারের মানুষ বাছেন; না বাছলে আগে নগদ, তারপর বাকিগুলো ([[split()]])।
 *  · গ্রাহকের জমা নগদে ([[advanceCash()]]) — জমার বেশি নয়, কারণসহ।
 *  ⓘ খাতা: প্রতিটা ভাগ একটা পরিশোধ ভাউচার, ডেবিট পাওনা / ক্রেডিট টাকার খাত — কাউন্টারের আগের ফেরতের একই ছাঁচ।
 *
 * ── অনুমোদন (কেবল টাকা ফেরতে) ──────────────────────────────────────────
 *  ১. মালিক (super_admin বা business_admin) নিজে, আর `sales.refund.owner_self` চালু (ডিফল্ট চালু; ডিপোর ধরন বন্ধ করে) → সাথে সাথে,
 *     অডিটে self_approved।
 *  ২. সীমার ভিতরে (`sales.refund.staff_limit`, ডিফল্ট ০ = সীমা নেই) → নিজেই।
 *  ৩. কাউন্টারে আরেকজন মালিকের পিন ([[CounterPins::verify()]], নগদ জমা-তোলার সাক্ষীর একই পিন)।
 *  ৪. নইলে মালিকের কাছে অনুরোধ (ঘণ্টির খবর) — টাকা যায় তিনি ছাড়লে ([[approve()]])।
 *  ⛔ Managio-র বন্ধ অনুমোদনের ধারা (ApprovalEngine) এখানে ছোঁয়া হয় না।
 */
final class CounterRefunds
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly VoucherService $vouchers,
        private readonly CashTillService $tills,
        private readonly CounterPins $pins,
    ) {}

    // ── পথ ───────────────────────────────────────────────────────────────

    /**
     * বিলের টাকা কোন পথে কত এসেছিল, আর তার কতটা এখনো ফেরত যেতে পারে।
     *
     * @return list<array{method_id: int|null, label: string, paid: string, room: string}>
     */
    public function waysOf(SalesInvoice $invoice): array
    {
        $paid = $this->paidWays($invoice);
        $used = $this->usedWays((int) $invoice->id);
        $methods = PaymentMethod::query()->whereKey(array_filter(array_keys($paid)))->get()->keyBy('id');

        $out = [];
        foreach ($paid as $key => $amount) {
            $id = $key === 0 ? null : (int) $key;
            $room = bcsub($amount, $used[$key] ?? '0', 4);
            $out[] = [
                'method_id' => $id,
                'label' => $this->label($id === null ? null : $methods->get($id)),
                'paid' => $amount,
                'room' => bccomp($room, '0', 4) > 0 ? $room : '0.0000',
            ];
        }

        // ⓘ নগদ আগে — ডিফল্ট ভাগ এই ক্রমেই
        usort($out, fn (array $a, array $b) => ($a['method_id'] === null ? 0 : 1) <=> ($b['method_id'] === null ? 0 : 1));

        return $out;
    }

    /**
     * ফেরতের টাকা পথে পথে। বাছা ভাগ থাকলে সেটাই (প্রতিটা পথের বাকির ভিতরে, যোগ = ফেরত); নাহলে আগে নগদ, তারপর বাকিগুলো;
     * পথে না কুলালে বাকিটা নগদে (পুরনো ফেরতের মতোই ড্রয়ার থেকে)।
     *
     * @param  list<array<string, mixed>>  $chosen
     * @return list<array{method_id: int|null, amount: string, reference: string|null}>
     */
    public function split(SalesInvoice $invoice, string $amount, array $chosen = []): array
    {
        $ways = $this->waysOf($invoice);
        $chosen = array_values(array_filter($chosen, fn ($r) => is_array($r) && trim((string) ($r['amount'] ?? '')) !== ''));

        if ($chosen !== []) {
            return $this->checkedChoice($ways, $amount, $chosen);
        }

        $left = $amount;
        $parts = [];
        foreach ($ways as $way) {
            if (bccomp($left, '0', 4) <= 0) {
                break;
            }
            $take = bccomp($way['room'], $left, 4) < 0 ? $way['room'] : $left;
            if (bccomp($take, '0', 4) > 0) {
                $parts[] = ['method_id' => $way['method_id'], 'amount' => $take, 'reference' => null];
                $left = bcsub($left, $take, 4);
            }
        }

        if (bccomp($left, '0', 4) > 0) {
            $parts = $this->addCash($parts, $left);
        }

        return $parts;
    }

    // ── অনুমোদন ──────────────────────────────────────────────────────────

    /** মালিক — কোম্পানির super_admin বা business_admin */
    public function isOwner(User $user, ?int $companyId = null): bool
    {
        $companyId ??= (int) CompanyContext::id();

        if (in_array((int) $user->id, app(OwnerSelfApproval::class)->ownersOf($companyId), true)) {
            return true;
        }

        return DB::table('model_has_roles as mr')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->where('r.name', PermissionSyncer::ADMIN_ROLE)
            ->where('mr.model_type', (new User)->getMorphClass())
            ->where('mr.model_id', $user->id)
            ->where(fn ($q) => $q->where('r.company_id', $companyId)
                ->orWhere(fn ($q) => $q->whereNull('r.company_id')->where('mr.company_id', $companyId)))
            ->exists();
    }

    /**
     * কাউন্টারে যাঁদের পিন চলে — এই কোম্পানির মালিকেরা, আমি ছাড়া (দুই জনের নিয়ম)।
     *
     * @return list<array{id: int, name: string}>
     */
    public function approversFor(User $me): array
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->whereKeyNot($me->id)
            ->where('is_active', true)
            ->orderBy('name')->get(['id', 'name'])
            ->filter(fn (User $u) => $this->isOwner($u))
            ->map(fn (User $u) => ['id' => (int) $u->id, 'name' => (string) $u->name])
            ->values()->all();
    }

    /**
     * পিন দেখা — ⛔ লেনদেনের বাইরে ডাকুন (ভুলের গোনা থেকে যায়)। পিন না দিলে null; দিলে যাঁর পিন তাঁর id।
     */
    public function checkedApprover(User $me, mixed $approverId, mixed $pin): ?int
    {
        $pin = trim((string) $pin);
        if ($pin === '' || ! filled($approverId)) {
            return null;
        }

        $approver = User::query()->find((int) $approverId);
        if ($approver === null || (int) $approver->id === (int) $me->id || ! $this->isOwner($approver)) {
            throw ValidationException::withMessages(['approver_id' => __('sales::refund.approver_not_owner')]);
        }

        $this->pins->verify((int) $approver->id, $pin, 'approver_pin');

        return (int) $approver->id;
    }

    /**
     * কীভাবে ছাড়া — null মানে মালিকের কাছে অনুরোধ যাবে।
     *
     * @return array{approval: string, approved_by: int}|null
     */
    public function decide(User $me, string $amount, ?int $pinApprover): ?array
    {
        if ((bool) $this->settings->get('sales.refund.owner_self', true) && $this->isOwner($me)) {
            return ['approval' => CounterRefund::SELF_APPROVED, 'approved_by' => (int) $me->id];
        }

        $limit = Money::of((string) ($this->settings->get('sales.refund.staff_limit', 0) ?? 0));
        if (bccomp($limit, '0', 4) > 0 && bccomp($amount, $limit, 4) <= 0) {
            return ['approval' => CounterRefund::WITHIN_LIMIT, 'approved_by' => (int) $me->id];
        }

        if ($pinApprover !== null) {
            return ['approval' => CounterRefund::OWNER_PIN, 'approved_by' => $pinApprover];
        }

        return null;
    }

    // ── করা ──────────────────────────────────────────────────────────────

    /**
     * মাল ফেরতের টাকা — ছাড়া থাকলে এখনই, নইলে অপেক্ষায় আর মালিকের ঘণ্টিতে খবর। ⓘ ফেরতের লেনদেনের ভিতর থেকে ডাকা হয়।
     *
     * @param  list<array<string, mixed>>  $chosen
     */
    public function forReturn(SalesReturn $return, SalesInvoice $invoice, string $amount, array $chosen, ?int $pinApprover): CounterRefund
    {
        $parts = $this->split($invoice, $amount, $chosen);
        $this->assertReferences($parts);

        return $this->open([
            'customer_id' => $return->customer_id,
            'sales_invoice_id' => $invoice->id,
            'sales_return_id' => $return->id,
            'branch_id' => $return->branch_id ?? $invoice->branch_id,
            'kind' => CounterRefund::RETURN,
            'amount' => $amount,
            'parts' => $parts,
            'reason' => null,
        ], $pinApprover);
    }

    /** গ্রাহকের জমা নগদে — জমার বেশি নয়, কারণ লাগে */
    public function advanceCash(Customer $customer, string $amount, string $reason, ?int $pinApprover): CounterRefund
    {
        $amount = $this->positive($amount);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('sales::refund.reason_needed')]);
        }

        return DB::transaction(function () use ($customer, $amount, $reason, $pinApprover): CounterRefund {
            $this->assertWithinAdvance($customer, $amount, lock: true);

            return $this->open([
                'customer_id' => $customer->id,
                'branch_id' => CompanyContext::branchId(),
                'kind' => CounterRefund::ADVANCE,
                'amount' => $amount,
                'parts' => [['method_id' => null, 'amount' => $amount, 'reference' => null]],
                'reason' => $reason,
            ], $pinApprover);
        });
    }

    /** মালিক অনুরোধটা ছাড়লেন — এখন টাকা যায়, যিনি চেয়েছিলেন তাঁর ড্রয়ার থেকে */
    public function approve(CounterRefund $refund, User $owner): CounterRefund
    {
        $this->assertCanDecide($refund, $owner);

        return DB::transaction(function () use ($refund, $owner): CounterRefund {
            $refund = CounterRefund::acrossBranches()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! $refund->isWaiting()) {
                throw ValidationException::withMessages(['refund' => __('sales::refund.not_waiting')]);
            }
            if ($refund->kind === CounterRefund::ADVANCE) {
                $this->assertWithinAdvance(Customer::query()->findOrFail($refund->customer_id), (string) $refund->amount, lock: true);
            }

            $refund->forceFill(['approval' => CounterRefund::REQUEST, 'approved_by' => $owner->id, 'decided_at' => now()])->save();
            $this->pay($refund);
            $refund->auditAction('refund_approved', __('sales::refund.audit_approved', ['amount' => Money::format((string) $refund->amount)]));

            return $refund;
        });
    }

    public function reject(CounterRefund $refund, User $owner, string $why): CounterRefund
    {
        $this->assertCanDecide($refund, $owner);
        if (! $refund->isWaiting()) {
            throw ValidationException::withMessages(['refund' => __('sales::refund.not_waiting')]);
        }

        $refund->forceFill(['status' => CounterRefund::REJECTED, 'approved_by' => $owner->id, 'decided_at' => now(), 'reason' => trim(($refund->reason ?? '').' · '.$why, ' ·')])->save();
        $refund->auditAction('refund_rejected', $why);

        return $refund;
    }

    /**
     * আজ কে কত ফেরত দিল — দিন বন্ধের পাতা।
     *
     * @return Collection<int, CounterRefund>
     */
    public function onDay(string $date, ?int $branchId = null): Collection
    {
        return CounterRefund::query()
            ->with(['asker:id,name', 'approver:id,name', 'customer'])
            ->whereDate('created_at', $date)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('id')
            ->get();
    }

    /** যিনি চাইলেন তাঁর নিজের সক্রিয় টিল — না থাকলে প্রধান টিল ([[PosService]]-এর একই নিয়ম) */
    public function tillOf(int $userId): int
    {
        $own = $userId > 0
            ? CashTill::query()->active()->heldBy($userId)->orderByDesc('is_primary')->orderBy('id')->value('account_id')
            : null;

        return (int) ($own ?? $this->tills->ensurePrimaryTill()->account_id);
    }

    // ── ভিতরের ───────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $values */
    private function open(array $values, ?int $pinApprover): CounterRefund
    {
        $me = auth()->user();
        if (! $me instanceof User) {
            throw ValidationException::withMessages(['refund' => __('sales::refund.not_waiting')]);
        }

        $decision = $this->decide($me, (string) $values['amount'], $pinApprover);

        $refund = CounterRefund::query()->create($values + [
            'company_id' => CompanyContext::id(),
            'status' => CounterRefund::WAITING,
            'approval' => $decision['approval'] ?? null,
            'approved_by' => $decision['approved_by'] ?? null,
            'decided_at' => $decision !== null ? now() : null,
            'asked_by' => $me->id,
        ]);

        if ($decision === null) {
            $this->tellOwners($refund, $me);

            return $refund;
        }

        $this->pay($refund);
        // each way the refund was let through has its own written name in the audit book
        $action = match ($decision['approval']) {
            CounterRefund::SELF_APPROVED => 'refund_self_approved',
            CounterRefund::OWNER_PIN => 'refund_owner_pin',
            default => 'refund_within_limit',
        };
        $refund->auditAction($action, __('sales::refund.audit_'.$decision['approval'], ['amount' => Money::format((string) $refund->amount)]));

        return $refund;
    }

    private function pay(CounterRefund $refund): void
    {
        $receivable = (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id;
        $methods = PaymentMethod::query()->whereKey(array_filter(array_column((array) $refund->parts, 'method_id')))->get()->keyBy('id');
        $narration = $refund->sales_return_id !== null
            ? __('sales::message.pos_refund_narration', ['no' => (string) SalesReturn::query()->whereKey($refund->sales_return_id)->value('document_no')])
            : __('sales::refund.narration_advance', ['reason' => (string) $refund->reason]);

        $ids = [];
        foreach ((array) $refund->parts as $part) {
            $method = filled($part['method_id'] ?? null) ? $methods->get((int) $part['method_id']) : null;
            $account = $method !== null && filled($method->account_id) ? (int) $method->account_id : $this->tillOf((int) $refund->asked_by);
            app(MoneyAccountRule::class)->assert($account, false, 'refund_parts');

            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::PAYMENT,
                'trx_date' => now()->toDateString(),
                'branch_id' => $refund->branch_id,
                'party_type' => 'customer',
                'party_id' => $refund->customer_id,
                'instrument' => $method?->code ?? 'cash',
                'instrument_no' => $part['reference'] ?? null,
                'narration' => $narration,
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::PAYMENT,
                fromAccountId: $account,
                toAccountId: $receivable,
                amount: (string) $part['amount'],
            )));
            $ids[] = (int) $voucher->id;
        }

        $refund->forceFill(['status' => CounterRefund::PAID, 'voucher_ids' => $ids])->save();
    }

    private function tellOwners(CounterRefund $refund, User $me): void
    {
        $owners = User::query()->whereKey(array_column($this->approversFor($me), 'id'))->get();
        if ($owners->isEmpty()) {
            return;
        }

        app(NotificationService::class)->sendMany(
            $owners,
            'sales.refund_waiting',
            __('sales::refund.notice_title', ['amount' => Money::format((string) $refund->amount)]),
            __('sales::refund.notice_body', ['name' => (string) $me->name, 'customer' => (string) (Customer::query()->find($refund->customer_id)?->name() ?? '')]),
            route('sales.refund.show', $refund),
            key: 'sales:refund_waiting:'.$refund->id,
            about: $refund,
        );
    }

    private function assertCanDecide(CounterRefund $refund, User $owner): void
    {
        if (! $this->isOwner($owner) || (int) $refund->asked_by === (int) $owner->id) {
            throw ValidationException::withMessages(['refund' => __('sales::refund.approver_not_owner')]);
        }
    }

    private function assertWithinAdvance(Customer $customer, string $amount, bool $lock): void
    {
        $row = $lock ? Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail() : $customer;
        $have = bcsub('0', $row->outstanding(), 4);
        // ⓘ অপেক্ষায় থাকা অন্য জমা-ফেরতও এই জমা থেকেই যাবে
        // ⓘ গ্রাহকের জমা সব শাখার — অন্য শাখায় অপেক্ষার ফেরত না গুনলে একই জমা দুবার ফেরত যেত
        $waiting = (string) CounterRefund::acrossBranches()->where('customer_id', $customer->id)->where('kind', CounterRefund::ADVANCE)
            ->where('status', CounterRefund::WAITING)->sum('amount');
        $free = bcsub($have, $waiting ?: '0', 4);

        if (bccomp($amount, $free, 4) > 0) {
            throw ValidationException::withMessages(['amount' => __('sales::refund.over_advance', ['have' => Money::format(bccomp($free, '0', 4) > 0 ? $free : '0')])]);
        }
    }

    /** @param  list<array{method_id: int|null, amount: string, reference: string|null}>  $parts */
    private function assertReferences(array $parts): void
    {
        $methods = PaymentMethod::query()->whereKey(array_filter(array_column($parts, 'method_id')))->get()->keyBy('id');
        foreach ($parts as $part) {
            $method = $part['method_id'] !== null ? $methods->get($part['method_id']) : null;
            if ($method !== null && (bool) $method->needs_reference && trim((string) $part['reference']) === '') {
                throw ValidationException::withMessages(['refund_parts' => __('sales::refund.reference_needed', ['method' => $this->label($method)])]);
            }
        }
    }

    /**
     * @param  list<array{method_id: int|null, label: string, paid: string, room: string}>  $ways
     * @param  list<array<string, mixed>>  $chosen
     * @return list<array{method_id: int|null, amount: string, reference: string|null}>
     */
    private function checkedChoice(array $ways, string $amount, array $chosen): array
    {
        $room = [];
        foreach ($ways as $way) {
            $room[(int) ($way['method_id'] ?? 0)] = $way['room'];
        }

        $parts = [];
        $sum = '0';
        foreach ($chosen as $row) {
            $key = (int) ($row['method_id'] ?? 0);
            $part = Money::of((string) $row['amount']);
            if (bccomp($part, '0', 4) <= 0) {
                continue;
            }
            // ⓘ নগদে সবসময় চলে (পুরনো ফেরতের মতো ড্রয়ার থেকে); অন্য পথ কেবল তার বাকির ভিতরে
            if ($key !== 0 && (! isset($room[$key]) || bccomp($part, $room[$key], 4) > 0)) {
                throw ValidationException::withMessages(['refund_parts' => __('sales::refund.over_way')]);
            }
            $parts[] = ['method_id' => $key === 0 ? null : $key, 'amount' => $part, 'reference' => filled($row['reference'] ?? null) ? trim((string) $row['reference']) : null];
            $sum = bcadd($sum, $part, 4);
        }

        if (bccomp($sum, $amount, 4) !== 0) {
            throw ValidationException::withMessages(['refund_parts' => __('sales::refund.parts_dont_add_up', ['amount' => Money::format($amount)])]);
        }

        return $parts;
    }

    /**
     * @param  list<array{method_id: int|null, amount: string, reference: string|null}>  $parts
     * @return list<array{method_id: int|null, amount: string, reference: string|null}>
     */
    private function addCash(array $parts, string $amount): array
    {
        foreach ($parts as $i => $part) {
            if ($part['method_id'] === null) {
                $parts[$i]['amount'] = bcadd($part['amount'], $amount, 4);

                return $parts;
            }
        }
        array_unshift($parts, ['method_id' => null, 'amount' => $amount, 'reference' => null]);

        return $parts;
    }

    /**
     * পথ ধরে এসেছিল কত — key 0 = নগদ। বিলের `tender_parts` (নগদের ভাগ থেকে ফেরত বাদ), না থাকলে আদায়ের ভাউচার।
     *
     * @return array<int, string>
     */
    private function paidWays(SalesInvoice $invoice): array
    {
        $extra = $invoice->extra()->first();
        $parts = array_values(array_filter((array) ($extra?->tender_parts ?? []), 'is_array'));

        if ($parts !== []) {
            $methods = PaymentMethod::query()->whereKey(array_filter(array_map(fn (array $p) => (int) ($p['method_id'] ?? 0), $parts)))->get()->keyBy('id');
            $change = (string) ($extra->change_given ?? '0');
            $out = [];
            foreach ($parts as $p) {
                $method = filled($p['method_id'] ?? null) ? $methods->get((int) $p['method_id']) : null;
                // ⓘ খাতহীন নগদ উপায় = ড্রয়ার, তাই নগদের ঘরে ([[PaymentMethod::isCashKind()]])
                $key = $method === null || ($method->isCashKind() && ! filled($method->account_id)) ? 0 : (int) $method->id;
                $amount = Money::of((string) ($p['amount'] ?? '0'));
                if (($method === null || $method->isCashKind()) && bccomp($change, '0', 4) > 0) {
                    $off = bccomp($change, $amount, 4) > 0 ? $amount : $change;
                    $amount = bcsub($amount, $off, 4);
                    $change = bcsub($change, $off, 4);
                }
                $out[$key] = bcadd($out[$key] ?? '0', $amount, 4);
            }

            return array_filter($out, fn (string $a) => bccomp($a, '0', 4) > 0);
        }

        $out = [];
        foreach ($invoice->receiptVouchers()->where('status', '!=', DocumentStatus::CANCELLED)->get(['id', 'instrument', 'amount']) as $voucher) {
            $code = (string) ($voucher->instrument ?? '');
            $method = $code !== '' && $code !== 'cash' ? PaymentMethod::query()->where('code', $code)->first() : null;
            $key = $method === null || ($method->isCashKind() && ! filled($method->account_id)) ? 0 : (int) $method->id;
            $out[$key] = bcadd($out[$key] ?? '0', (string) $voucher->amount, 4);
        }

        return $out;
    }

    /** @return array<int, string> এই বিলে কোন পথে আগে কত ফেরত গেছে বা অপেক্ষায় */
    private function usedWays(int $invoiceId): array
    {
        $used = [];
        // ⓘ বিলটা হাতে; অন্য শাখার কাউন্টারে দেওয়া ফেরতও এই বিলেরই
        foreach (CounterRefund::acrossBranches()->where('sales_invoice_id', $invoiceId)->whereIn('status', [CounterRefund::PAID, CounterRefund::WAITING])->get(['parts']) as $row) {
            foreach ((array) $row->parts as $p) {
                $key = (int) ($p['method_id'] ?? 0);
                $used[$key] = bcadd($used[$key] ?? '0', (string) ($p['amount'] ?? '0'), 4);
            }
        }

        return $used;
    }

    private function label(?PaymentMethod $method): string
    {
        if ($method === null) {
            return (string) __('sales::field.cash');
        }

        return (string) (app()->getLocale() === 'bn' && filled($method->name_bn) ? $method->name_bn : $method->name_en);
    }

    private function positive(string $amount): string
    {
        $amount = trim($amount);
        if (preg_match('/^\d+(\.\d{1,2})?$/', $amount) !== 1 || bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages(['amount' => __('sales::refund.amount_bad')]);
        }

        return Money::round($amount, 4);
    }
}
