<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Engines\Prepaid\PrepaidRefused;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Tip;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Core\Support\DocumentStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সেবা শেষে বিল (বিউটি B0, নমুনা ট্যাব ৫) — "শেষ ও বিল": সেবা + পণ্য + সার্ভিস চার্জ কাউন্টারে একটা ধরে রাখা বিল,
 *   টিপ আলাদা আদায়ের ভাউচারে (দোকানের আয় নয়)।
 *
 * ⓘ বিউটির নিজের খাতা নেই (B0 নিয়ম): বিল = Sales/POS, ভ্যাট পণ্যের কর থেকে কাউন্টার নিজে ধরে, ভাগে পরিশোধ (বিকাশ + ক্যাশ)
 *   কাউন্টারের মাল্টি-টেন্ডারে। ⓘ ছাড় এখানে নয় — কাউন্টারের ছাড়ের নিয়ম আর সই একই থাকে।
 * ⓘ প্যাকেজ বা ওয়ালেট থেকে কাটা (CRM-এর ভাগ): লাইনের দাম শূন্য, কাটা আগাম-ইঞ্জিনে ([[payFromPrepaid()]])।
 */
final class BeautyCheckout
{
    public const SERVICE_CHARGE_KEY = 'beauty.service_charge_code';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly PosService $pos,
        private readonly QueueEngine $queue,
    ) {}

    /**
     * @param  list<array{product_id: int|string, rate?: string|null, by?: string|null}>  $services
     * @param  list<array{product_id: int|string, qty?: string|null, rate?: string|null, by?: string|null}>  $products
     * @param  list<array{name: string, amount: string, professional_id?: int|null}>  $tips
     * @return array{invoice: SalesInvoice, tips: list<Tip>}
     */
    public function bill(QueueTicket $ticket, int $warehouseId, array $services, array $products = [], array $tips = [], ?int $moneyAccountId = null, ?int $customerId = null): array
    {
        $lines = [...$this->serviceLines($services, $ticket->professional_id !== null ? (int) $ticket->professional_id : null), ...$this->productLines($products)];
        if ($lines === []) {
            throw ValidationException::withMessages(['services' => __('beauty::foh.checkout.nothing')]);
        }
        $tips = $this->cleanTips($tips);
        $tipTotal = array_reduce($tips, fn (string $sum, array $t) => bcadd($sum, $t['amount'], 4), '0');
        if (bccomp($tipTotal, '0', 4) > 0 && $moneyAccountId === null) {
            throw ValidationException::withMessages(['money_account_id' => __('beauty::foh.checkout.tip_account')]);
        }

        return DB::transaction(function () use ($ticket, $warehouseId, $lines, $tips, $tipTotal, $moneyAccountId, $customerId): array {
            /** @var QueueTicket $locked */
            $locked = QueueTicket::query()->withoutGlobalScope('user-branch')->lockForUpdate()->findOrFail($ticket->id);
            if ($locked->state !== QueueTicket::SERVING || $locked->sales_invoice_id !== null) {
                throw ValidationException::withMessages(['state' => __('beauty::foh.queue.wrong_state', ['token' => $locked->token()])]);
            }

            [$invoice, $made] = $this->park($lines, $customerId ?? ($locked->customer_id === null ? null : (int) $locked->customer_id), $warehouseId,
                __('beauty::foh.checkout.narration', ['token' => $locked->token(), 'name' => (string) ($locked->name ?? '')]),
                (int) $locked->branch_id, $tips, $tipTotal, $moneyAccountId, $locked->token(), ['queue_ticket_id' => $locked->id]);

            $this->queue->finish((int) $locked->id, (int) $invoice->id);

            return ['invoice' => $invoice, 'tips' => $made];
        });
    }

    /**
     * ⭐ বুকিং থেকে বিল — "শেষ ও বিল": বুকিংয়ের সব লাইন নিজে বসে (সেবার পণ্য, বুকিংয়ের দাম, কে করলেন), সঙ্গে খুচরা পণ্য আর টিপ;
     *   বুকিং in_service → completed কেবল [[BookingFlow::move()]] দিয়ে, একই ট্রানজ্যাকশনে।
     *
     * @param  list<array{product_id: int|string, qty?: string|null, rate?: string|null, by?: string|null}>  $products
     * @param  list<array{name: string, amount: string, professional_id?: int|null}>  $tips
     * @param  array<int, string>  $prepaid  বুকিং-লাইনের id => "package:<id>" বা "wallet:<id>" — সেই সেবা আগাম থেকে ([[payFromPrepaid()]])
     * @return array{invoice: SalesInvoice, tips: list<Tip>}
     */
    public function billBooking(int $appointmentId, int $warehouseId, array $products = [], array $tips = [], ?int $moneyAccountId = null, array $prepaid = [], ?string $guest = null): array
    {
        $tips = $this->cleanTips($tips);
        $tipTotal = array_reduce($tips, fn (string $sum, array $t) => bcadd($sum, $t['amount'], 4), '0');
        if (bccomp($tipTotal, '0', 4) > 0 && $moneyAccountId === null) {
            throw ValidationException::withMessages(['money_account_id' => __('beauty::foh.checkout.tip_account')]);
        }

        return DB::transaction(function () use ($appointmentId, $warehouseId, $products, $tips, $tipTotal, $moneyAccountId, $prepaid, $guest): array {
            /** @var Appointment $booking */
            $booking = Appointment::query()->lockForUpdate()->findOrFail($appointmentId);
            // ⓘ কর্মী ফোনে "শেষ" দিলে বুকিং আগেই completed (B3) — তখনও বিল হয়, অবস্থা আর নড়ে না
            if (! in_array($booking->state, [BookingFlow::IN_SERVICE, BookingFlow::COMPLETED], true) || $booking->sales_invoice_id !== null) {
                throw ValidationException::withMessages(['state' => __('beauty::foh.checkout.booking_not_in_chair')]);
            }

            // ⭐ দলের বুকিং (abos-64): এখনো বিল-না-হওয়া লাইন; অতিথি বাছা থাকলে কেবল তাঁর — বাকিরা পরে নিজের বিলে
            $open = AppointmentLine::query()->where('appointment_id', $booking->id)->whereNull('sales_invoice_id')->orderBy('starts_at')->orderBy('id')->get();
            $mine = $guest === null ? $open : $open->filter(fn ($l) => (string) $l->guest_name === $guest)->values();
            if ($mine->isEmpty()) {
                throw ValidationException::withMessages(['guest' => __('beauty::foh.group.no_open_lines')]);
            }
            $lines = [];
            foreach ($mine as $l) {
                $service = Service::query()->find($l->service_id);
                $product = $service?->product_id === null ? null : Product::query()->find((int) $service->product_id);
                if ($product === null) {
                    throw ValidationException::withMessages(['services' => __('beauty::foh.checkout.service_without_product', ['service' => (string) $service?->name_en])]);
                }
                $rate = isset($prepaid[(int) $l->id]) ? $this->payFromPrepaid($prepaid[(int) $l->id], $booking, $l) : (string) $l->price;
                $lines[] = $this->line($product, '1', $rate, $l->professional_id, null, BillLine::SERVICE);
            }
            $lines = [...$lines, ...$this->productLines($products)];
            if ($lines === []) {
                throw ValidationException::withMessages(['services' => __('beauty::foh.checkout.nothing')]);
            }

            $last = $mine->count() === $open->count();
            if ($last && $booking->state === BookingFlow::IN_SERVICE) {
                app(BookingFlow::class)->move((int) $booking->id, BookingFlow::COMPLETED, auth()->id());
            }
            [$invoice, $made] = $this->park($lines, $booking->customer_id === null ? null : (int) $booking->customer_id, $warehouseId,
                __('beauty::foh.checkout.booking_narration', ['at' => \Illuminate\Support\Carbon::parse((string) $booking->starts_at)->format('d/m H:i')]),
                (int) $booking->branch_id, $tips, $tipTotal, $moneyAccountId, 'B-'.$booking->id, ['appointment_id' => $booking->id]);
            AppointmentLine::query()->whereIn('id', $mine->pluck('id'))->update(['sales_invoice_id' => $invoice->id]);
            if ($last) {
                $booking->forceFill(['sales_invoice_id' => $invoice->id])->save();
            }

            return ['invoice' => $invoice, 'tips' => $made, 'done' => $last];
        });
    }

    /**
     * ⭐ সেবাটা প্যাকেজ বা ওয়ালেট থেকে (মালিকের পরিকল্পনা ৫৪: "প্যাকেজ, সদস্যপদ, গিফট কার্ড, পয়েন্ট দিয়ে পরিশোধ") — কাটা কেবল
     *   [[PrepaidEngine::use()]] দিয়ে (দায় → আয়ের ভাউচার সেখানে), বিলের লাইন শূন্য দামে। একই বুকিং-লাইন দুবার কাটে না (চাবি `bwline:<id>`)।
     *
     * ⓘ কাটা এখানে, কাউন্টারের টাকা নেওয়ায় নয়: সেবা দেওয়া হয়ে গেছে, তাই আগাম-দায় তখনই আয় (IFRS 15 — কাজ শেষ হলে আয়)।
     *   ভুল কাটা ফেরে কেবল ইঞ্জিনের reverse() দিয়ে, উল্টো সারিতে।
     * ⓘ গিফট কার্ড আর পয়েন্ট এখানে নয় — ধরে রাখা বিল কাউন্টারে খুললে সেখানকার টেন্ডারেই কাটে, আর পয়েন্ট জমাও সেখানে (এক ইঞ্জিন)।
     *
     * @return string বিলের লাইনের দাম — সবসময় '0'
     */
    private function payFromPrepaid(string $pick, Appointment $booking, AppointmentLine $line): string
    {
        $field = 'prepaid.'.$line->id;
        if (preg_match('/^(package|wallet):(\d+)$/', $pick, $m) !== 1 || $booking->customer_id === null) {
            throw ValidationException::withMessages([$field => __('beauty::prepaid.pick_bad')]);
        }

        try {
            app(PrepaidEngine::class)->use($m[1], (int) $m[2], (int) $booking->customer_id, (int) $booking->branch_id, (int) $line->service_id,
                'bwline:'.$line->id, $m[1] === Holding::WALLET ? (string) $line->price : null, 'beauty_appointment_line', (int) $line->id, auth()->id());
        } catch (PrepaidRefused $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        return '0';
    }

    /**
     * কাউন্টারে ধরে রাখা বিল + টিপের ভাউচার আর সারি — দুই পথের (টোকেন, বুকিং) এক জোড়া।
     *
     * @param  list<array{product_id: int, qty: string, rate: string, narration: ?string}>  $lines
     * @param  list<array{name: string, amount: string, professional_id: ?int}>  $tips
     * @param  array<string, int>  $link
     * @return array{0: SalesInvoice, 1: list<Tip>}
     */
    private function park(array $lines, ?int $customerId, int $warehouseId, string $narration, int $branchId, array $tips, string $tipTotal, ?int $moneyAccountId, string $ref, array $link): array
    {
        $charge = $this->serviceCharge($lines);
        if ($charge !== null) {
            $lines[] = $charge;
        }
        $invoice = $this->pos->park(['customer_id' => $customerId, 'warehouse_id' => $warehouseId, 'narration' => $narration],
            array_map(fn (array $l): array => array_diff_key($l, ['professional_id' => 1, 'kind' => 1]), $lines));
        $this->recordWho($invoice, $lines, $branchId);

        $made = [];
        if (bccomp($tipTotal, '0', 4) > 0) {
            $voucher = $this->tipVoucher($branchId, (int) $moneyAccountId, $tipTotal, $ref);
            foreach ($tips as $t) {
                $made[] = Tip::query()->create([
                    ...$link, 'company_id' => CompanyContext::id(), 'branch_id' => $branchId,
                    'professional_id' => $t['professional_id'] ?? null, 'professional_name' => $t['name'], 'amount' => $t['amount'],
                    'sales_invoice_id' => $invoice->id, 'voucher_id' => $voucher->id, 'created_by' => auth()->id(),
                ]);
            }
        }

        return [$invoice, $made];
    }

    /**
     * সেবার লাইন — কেবল সেবা-পণ্য (মজুদ নড়ে না); দাম না দিলে পণ্যের বিক্রয় দর; "কে করলেন" লাইনের বর্ণনায় (কমিশন পরে এটাই পড়ে)।
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{product_id: int, qty: string, rate: string, narration: ?string}>
     */
    private function serviceLines(array $rows, ?int $tokenProfessional = null): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! filled($row['product_id'] ?? null)) {
                continue;
            }
            $product = Product::query()->active()->find((int) $row['product_id']);
            if ($product === null || ! $product->isService()) {
                throw ValidationException::withMessages(['services' => __('beauty::foh.checkout.not_a_service')]);
            }
            $out[] = $this->line($product, '1', $row['rate'] ?? null, $row['professional_id'] ?? $tokenProfessional, $row['by'] ?? null, BillLine::SERVICE);
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{product_id: int, qty: string, rate: string, narration: ?string}>
     */
    private function productLines(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! filled($row['product_id'] ?? null)) {
                continue;
            }
            $product = Product::query()->active()->find((int) $row['product_id']);
            if ($product === null) {
                throw ValidationException::withMessages(['products' => __('beauty::foh.checkout.no_product')]);
            }
            $qty = filled($row['qty'] ?? null) ? bcadd((string) $row['qty'], '0', 4) : '1.0000';
            if (bccomp($qty, '0', 4) <= 0) {
                throw ValidationException::withMessages(['products' => __('beauty::foh.checkout.qty_bad')]);
            }
            $out[] = $this->line($product, $qty, $row['rate'] ?? null, $row['professional_id'] ?? null, $row['by'] ?? null, BillLine::PRODUCT);
        }

        return $out;
    }

    /**
     * বিলের একটা লাইন — কর্মী বাছা থাকলে তাঁর id আর নাম দুটোই (নাম বর্ণনায়, id [[BillLine]]-এ — Commission পণ্যের কমিশন এখান থেকে ধরে)।
     *
     * @return array{product_id: int, qty: string, rate: string, narration: ?string, professional_id: ?int, kind: string}
     */
    private function line(Product $product, string $qty, mixed $rate, mixed $professionalId, mixed $by, string $kind): array
    {
        $professional = filled($professionalId) ? Professional::query()->find((int) $professionalId) : null;
        if (filled($professionalId) && $professional === null) {
            throw ValidationException::withMessages([$kind === BillLine::PRODUCT ? 'products' : 'services' => __('beauty::foh.checkout.no_professional')]);
        }
        $by = $professional?->display_name ?? $by;
        $rate = filled($rate) ? bcadd((string) $rate, '0', 4) : bcadd((string) ($product->sale_price ?? '0'), '0', 4);
        if (bccomp($rate, '0', 4) < 0) {
            throw ValidationException::withMessages(['services' => __('beauty::foh.checkout.rate_bad')]);
        }
        $by = filled($by) ? mb_substr(trim((string) $by), 0, 60) : null;

        return [
            'product_id' => (int) $product->id,
            'qty' => $qty,
            'rate' => $rate,
            'narration' => $by === null ? null : __('beauty::foh.checkout.by_line', ['name' => $by]),
            'professional_id' => $professional === null ? null : (int) $professional->id,
            'kind' => $kind,
        ];
    }

    /**
     * বিলের লাইন → কর্মী ([[BillLine]]) — কাউন্টার লাইনগুলো একই ক্রমে বসায় (line_no); পণ্য না মিললে লেখে না, ভুল কর্মীর নামে কমিশন যাওয়ার চেয়ে না-যাওয়া ভালো।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function recordWho(SalesInvoice $invoice, array $lines, int $branchId): void
    {
        $saved = $invoice->lines()->orderBy('line_no')->orderBy('id')->get(['id', 'product_id', 'line_no'])->values();
        foreach (array_values($lines) as $i => $l) {
            $row = $saved->get($i);
            if (($l['professional_id'] ?? null) === null || $row === null || (int) $row->product_id !== (int) $l['product_id']) {
                continue;
            }
            BillLine::query()->create([
                'branch_id' => $branchId, 'sales_invoice_id' => $invoice->id, 'sales_invoice_line_id' => $row->id, 'line_no' => (int) $row->line_no,
                'product_id' => (int) $l['product_id'], 'professional_id' => (int) $l['professional_id'], 'kind' => (string) $l['kind'],
            ]);
        }
    }

    /**
     * ⭐ সার্ভিস চার্জ — সেটিং `beauty.service_charge_percent` (০ = নেই), কেবল সেবার লাইনের ওপর; নিজের সেবা-পণ্যের লাইন,
     *   তাই ভ্যাট বসলে পণ্যের কর থেকে কাউন্টার নিজে ধরে।
     *
     * @param  list<array{product_id: int, qty: string, rate: string, narration: ?string}>  $lines
     * @return array{product_id: int, qty: string, rate: string, narration: ?string}|null
     */
    private function serviceCharge(array $lines): ?array
    {
        $percent = bcadd((string) $this->settings->get('beauty.service_charge_percent', '0'), '0', 4);
        if (bccomp($percent, '0', 4) <= 0) {
            return null;
        }
        $services = Product::query()->whereIn('id', array_column($lines, 'product_id'))->get()->filter->isService()->pluck('id')->all();
        $base = '0';
        foreach ($lines as $l) {
            if (in_array($l['product_id'], $services, true)) {
                $base = bcadd($base, bcmul($l['qty'], $l['rate'], 4), 4);
            }
        }
        $amount = bcdiv(bcmul($base, $percent, 4), '100', 4);
        if (bccomp($amount, '0', 4) <= 0) {
            return null;
        }

        return ['product_id' => (int) $this->chargeProduct()->id, 'qty' => '1', 'rate' => $amount,
            'narration' => __('beauty::foh.checkout.service_charge_line', ['percent' => rtrim(rtrim($percent, '0'), '.')]), 'professional_id' => null, 'kind' => 'charge'];
    }

    /** সার্ভিস চার্জের সেবা-পণ্য — সেটিংয়ের কোডে; না থাকলে "BW-SVCCHG" খুলে কোডটা সেটিংয়ে বসে (সার্ভিসের [[ServiceProducts]]-এর পথ) */
    public function chargeProduct(): Product
    {
        $code = trim((string) $this->settings->get(self::SERVICE_CHARGE_KEY, ''));
        $found = $code === '' ? null : Product::query()->where('code', $code)->first();
        if ($found !== null) {
            return $found;
        }

        return DB::transaction(function (): Product {
            Company::query()->whereKey(CompanyContext::id())->lockForUpdate()->first();
            for ($n = 1; ; $n++) {
                $code = $n === 1 ? 'BW-SVCCHG' : 'BW-SVCCHG-'.$n;
                $same = Product::query()->where('code', $code)->first();
                if ($same === null || $same->isService()) {
                    $product = $same ?? Product::query()->create([
                        'code' => $code, 'name_en' => 'Service charge', 'name_bn' => 'সার্ভিস চার্জ', 'is_service' => true,
                        'status' => DocumentStatus::CONFIRMED, 'is_active' => true, 'created_by' => auth()->id(),
                    ]);
                    $this->settings->set(self::SERVICE_CHARGE_KEY, $code);

                    return $product;
                }
            }
        });
    }

    /**
     * @param  list<array<string, mixed>>  $tips
     * @return list<array{name: string, amount: string, professional_id: ?int}>
     */
    private function cleanTips(array $tips): array
    {
        $out = [];
        foreach ($tips as $t) {
            $amount = filled($t['amount'] ?? null) ? bcadd((string) $t['amount'], '0', 4) : '0';
            if (bccomp($amount, '0', 4) <= 0) {
                continue;
            }
            $name = trim((string) ($t['name'] ?? ''));
            if ($name === '') {
                throw ValidationException::withMessages(['tips' => __('beauty::foh.checkout.tip_who')]);
            }
            $out[] = ['name' => mb_substr($name, 0, 80), 'amount' => $amount, 'professional_id' => filled($t['professional_id'] ?? null) ? (int) $t['professional_id'] : null];
        }

        return $out;
    }

    /** ⓘ টিপের আদায় — ডেবিট টাকার খাত / ক্রেডিট ২১৫৮; শাখার, আজকের, সাথে সাথে খাতায় (সার্ভিসের জামানতের একই পথ) */
    private function tipVoucher(int $branchId, int $moneyAccountId, string $amount, string $token): Voucher
    {
        $vouchers = app(VoucherService::class);
        if (! $vouchers->moneyAccounts()->contains('id', $moneyAccountId)) {
            throw ValidationException::withMessages(['money_account_id' => __('beauty::foh.checkout.tip_account')]);
        }

        return $vouchers->post($vouchers->create([
            'type' => Voucher::RECEIPT,
            'trx_date' => Carbon::now()->toDateString(),
            'branch_id' => $branchId,
            'narration' => __('beauty::foh.checkout.tip_narration', ['token' => $token]),
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $vouchers->twoLineEntry(type: Voucher::RECEIPT, fromAccountId: (int) StandardChart::accountFor(StandardChart::TIPS_PAYABLE)->id, toAccountId: $moneyAccountId, amount: $amount)));
    }
}
