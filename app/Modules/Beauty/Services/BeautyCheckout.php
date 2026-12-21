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
use App\Core\Engines\Prepaid\Contracts\PrepaidStore;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Engines\Prepaid\PrepaidRefused;
use App\Modules\Beauty\Booking\StaffTierPrice;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Tip;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Services\PosService;
use App\Core\Support\DocumentStatus;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সেবা শেষে বিল (বিউটি B0, নমুনা ট্যাব ৫) — "শেষ ও বিল": সেবা + পণ্য + সার্ভিস চার্জ কাউন্টারে একটা ধরে রাখা বিল,
 *   টিপ আলাদা আদায়ের ভাউচারে (দোকানের আয় নয়)।
 *
 * ⓘ বিউটির নিজের খাতা নেই (B0 নিয়ম): বিল = Sales/POS, ভ্যাট পণ্যের কর থেকে কাউন্টার নিজে ধরে, ভাগে পরিশোধ (বিকাশ + ক্যাশ)
 *   কাউন্টারের মাল্টি-টেন্ডারে। ⓘ ছাড় এখানে নয় — কাউন্টারের ছাড়ের নিয়ম আর সই একই থাকে।
 * ⓘ প্যাকেজ বা ওয়ালেট থেকে কাটা (CRM-এর ভাগ): লাইনের দাম শূন্য, কাটা আগাম-ইঞ্জিনে ([[checkPrepaid()]], কাটা [[settle()]]-এ)।
 */
final class BeautyCheckout
{
    public const SERVICE_CHARGE_KEY = 'beauty.service_charge_code';

    /** ⓘ সারির ভেতরের চিহ্ন — দামটা বিউটির ইঞ্জিনের, কারণসহ; Sales-এ যায় না, কেবল [[park()]]-এ মাফের তালিকা হয় */
    private const PRICED = '_priced_by';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly PosService $pos,
        private readonly QueueEngine $queue,
    ) {}

    /**
     * @param  list<array{product_id: int|string, rate?: string|null, by?: string|null}>  $services
     * @param  list<array{product_id: int|string, qty?: string|null, rate?: string|null, by?: string|null}>  $products
     * @param  list<array{name: string, amount: string, professional_id?: int|null}>  $tips
     * @param  bool  $toCompany  ⭐ ওয়াক-ইন কর্মীর বিল তাঁর প্রতিষ্ঠানের নামে — Sales-এর বাকি-বিক্রি (পরিকল্পনা ৫৭; [[\App\Modules\Beauty\Customers\CorporateAccounts]])
     * @return array{invoice: SalesInvoice, tips: list<Tip>}
     */
    public function bill(QueueTicket $ticket, int $warehouseId, array $services, array $products = [], array $tips = [], ?int $moneyAccountId = null, ?int $customerId = null, bool $toCompany = false, ?array $room = null): array
    {
        $lines = [...$this->serviceLines($services, $ticket->professional_id !== null ? (int) $ticket->professional_id : null, (int) $ticket->branch_id), ...$this->productLines($products)];
        if ($lines === []) {
            throw ValidationException::withMessages(['services' => __('beauty::foh.checkout.nothing')]);
        }
        $tips = $this->cleanTips($tips);
        $tipTotal = array_reduce($tips, fn (string $sum, array $t) => bcadd($sum, $t['amount'], 4), '0');
        if (bccomp($tipTotal, '0', 4) > 0 && $moneyAccountId === null) {
            throw ValidationException::withMessages(['money_account_id' => __('beauty::foh.checkout.tip_account')]);
        }

        return DB::transaction(function () use ($ticket, $warehouseId, $lines, $tips, $tipTotal, $moneyAccountId, $customerId, $toCompany, $room): array {
            /** @var QueueTicket $locked */
            $locked = QueueTicket::query()->withoutGlobalScope('user-branch')->lockForUpdate()->findOrFail($ticket->id);
            if ($locked->state !== QueueTicket::SERVING || $locked->sales_invoice_id !== null) {
                throw ValidationException::withMessages(['state' => __('beauty::foh.queue.wrong_state', ['token' => $locked->token()])]);
            }

            // ⭐ বুকিং ছাড়া আসা সদস্যও ফ্রি সেশন আর ছাড় পান (CO, ১৯ ডিসেম্বর ২০২৬; [[MembershipBenefits]])
            $guestId = $customerId ?? ($locked->customer_id === null ? null : (int) $locked->customer_id);
            $benefits = [];
            if ($guestId !== null) {
                $today = BranchClock::today((int) $locked->branch_id);
                $freeHere = [];
                foreach ($lines as $i => $l) {
                    $serviceId = ($l['kind'] ?? null) === BillLine::SERVICE ? Service::query()->where('product_id', $l['product_id'])->value('id') : null;
                    if ($serviceId === null) {
                        continue;
                    }
                    $member = app(MembershipBenefits::class)->priceOf((int) $serviceId, (string) $l['rate'], $guestId, $today, 0, $freeHere[(int) $serviceId] ?? 0);
                    if ($member['kind'] === null) {
                        continue;
                    }
                    if ($member['kind'] === \App\Modules\Beauty\Models\MembershipBenefitUse::FREE) {
                        $freeHere[(int) $serviceId] = ($freeHere[(int) $serviceId] ?? 0) + 1;
                    }
                    $lines[$i]['rate'] = $member['rate'];
                    $lines[$i][self::PRICED] = __('beauty::prepaid.priced_member');
                    $lines[$i]['narration'] = trim(($l['narration'] ?? '').' '.($member['kind'] === \App\Modules\Beauty\Models\MembershipBenefitUse::FREE
                        ? __('beauty::prepaid.member_free') : __('beauty::prepaid.member_off', ['percent' => $member['percent']])));
                    $benefits[] = [$member, (int) $serviceId];
                }
            }

            // ⭐ সদস্যের পণ্যে ছাড় — সেবার ছাড়ের থেকে আলাদা হার ([[memberProducts()]])
            if ($guestId !== null) {
                $lines = $this->memberProducts($lines, $guestId, (int) $locked->branch_id);
            }

            // ⭐ প্রতিষ্ঠানের নামে — বিলের গ্রাহক প্রতিষ্ঠান, বর্ণনায় কর্মী (বুকিংয়ের বিলের একই পথ)
            $corporate = null;
            $narration = __('beauty::foh.checkout.narration', ['token' => $locked->token(), 'name' => (string) ($locked->name ?? '')]);
            if ($toCompany) {
                $corporate = app(\App\Modules\Beauty\Customers\CorporateAccounts::class)->memberOf($guestId);
                if ($corporate === null) {
                    throw ValidationException::withMessages(['to_company' => __('beauty::corporate.not_member')]);
                }
                $narration .= ' · '.__('beauty::corporate.narration', ['name' => (string) \App\Modules\Customer\Models\Customer::query()->whereKey($guestId)->first()?->name()]);
            }
            $roomTo = $this->roomTo($room, $toCompany, (int) $locked->branch_id, $narration);

            [$invoice, $made] = $this->park($lines, $roomTo !== null ? $roomTo['customer_id'] : ($corporate !== null ? (int) $corporate['account']->customer_id : $guestId), $warehouseId,
                $narration, (int) $locked->branch_id, $tips, $tipTotal, $moneyAccountId, $locked->token(), ['queue_ticket_id' => $locked->id]);
            if ($roomTo !== null) {
                app(\App\Modules\Beauty\Pms\RoomCharges::class)->record($roomTo['link'], $invoice, $roomTo['room'], $roomTo['guest'], null);
            }
            if ($corporate !== null) {
                app(\App\Modules\Beauty\Customers\CorporateAccounts::class)->charge($corporate['account'], (int) $guestId, $invoice->fresh() ?? $invoice,
                    null, BranchClock::today((int) $locked->branch_id));
            }
            foreach ($benefits as [$member, $serviceId]) {
                app(MembershipBenefits::class)->recordWalkIn((int) $locked->id, $member, (int) $invoice->id, $serviceId);
            }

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
     * @param  array<int, string>  $prepaid  বুকিং-লাইনের id => "package:<id>" বা "wallet:<id>" — সেই সেবা আগাম থেকে ([[checkPrepaid()]], কাটা [[settle()]]-এ)
     * @param  bool  $toCompany  ⭐ কর্মীর বিল তাঁর প্রতিষ্ঠানের নামে — Sales-এর বাকি-বিক্রি (পরিকল্পনা ৫৭; [[\App\Modules\Beauty\Customers\CorporateAccounts]])
     * @return array{invoice: SalesInvoice, tips: list<Tip>}
     */
    public function billBooking(int $appointmentId, int $warehouseId, array $products = [], array $tips = [], ?int $moneyAccountId = null, array $prepaid = [], ?string $guest = null, bool $toCompany = false, ?array $room = null): array
    {
        $tips = $this->cleanTips($tips);
        $tipTotal = array_reduce($tips, fn (string $sum, array $t) => bcadd($sum, $t['amount'], 4), '0');
        if (bccomp($tipTotal, '0', 4) > 0 && $moneyAccountId === null) {
            throw ValidationException::withMessages(['money_account_id' => __('beauty::foh.checkout.tip_account')]);
        }

        return DB::transaction(function () use ($appointmentId, $warehouseId, $products, $tips, $tipTotal, $moneyAccountId, $prepaid, $guest, $toCompany, $room): array {
            /** @var Appointment $booking */
            $booking = Appointment::query()->lockForUpdate()->findOrFail($appointmentId);
            $this->freeDeadDrafts($booking);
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
            $benefits = [];
            foreach ($mine as $l) {
                $service = Service::query()->find($l->service_id);
                $product = $service?->product_id === null ? null : Product::query()->find((int) $service->product_id);
                if ($product === null) {
                    throw ValidationException::withMessages(['services' => __('beauty::foh.checkout.service_without_product', ['service' => (string) $service?->name_en])]);
                }
                // ⭐ সদস্যের সুবিধা — আগাম থেকে না দিলে: ফ্রি সেশন বা ছাড় (পরিকল্পনা §৭-১০; [[MembershipBenefits]])
                $member = null;
                $pricedBy = null;
                if (isset($prepaid[(int) $l->id])) {
                    $rate = $this->checkPrepaid($prepaid[(int) $l->id], $booking, $l);
                    $pricedBy = __('beauty::prepaid.priced_'.(str_starts_with((string) $prepaid[(int) $l->id], 'wallet:') ? 'wallet' : 'package'));
                } elseif ($booking->customer_id !== null) {
                    $member = app(MembershipBenefits::class)->priceFor($l, (int) $booking->customer_id, BranchClock::today((int) $booking->branch_id));
                    $rate = $member['rate'];
                } else {
                    $rate = (string) $l->price;
                }
                // ⭐ সুবিধা না খাটলে — বুকিংয়ের দাম ইঞ্জিনের (তালিকা, স্তর, শেষ-মুহূর্তের অফার) হলে তবেই মাফ; হাতে লেখা বা অজানা নয়
                if ($pricedBy === null && ($member['kind'] ?? null) === null && bccomp($rate, (string) $l->price, 4) === 0) {
                    $pricedBy = $this->bookedPriceReason($booking, $l);
                }
                $row = $this->line($product, '1', $rate, $l->professional_id, null, BillLine::SERVICE);
                if ($pricedBy !== null) {
                    $row[self::PRICED] = $pricedBy;
                }
                if (($member['kind'] ?? null) !== null) {
                    $row[self::PRICED] = __('beauty::prepaid.priced_member');
                    $row['narration'] = trim(($row['narration'] ?? '').' '.($member['kind'] === \App\Modules\Beauty\Models\MembershipBenefitUse::FREE
                        ? __('beauty::prepaid.member_free') : __('beauty::prepaid.member_off', ['percent' => $member['percent']])));
                    $benefits[(int) $l->id] = [$member, (int) $l->service_id];
                }
                $lines[] = [...$row, 'appointment_line_id' => (int) $l->id];
            }
            $lines = $this->productPrepaid([...$lines, ...$this->productLines($products, true)], $booking);
            if ($booking->customer_id !== null) {
                $lines = $this->memberProducts($lines, (int) $booking->customer_id, (int) $booking->branch_id);
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['services' => __('beauty::foh.checkout.nothing')]);
            }

            // ⭐ প্রতিষ্ঠানের নামে — বিলের গ্রাহক প্রতিষ্ঠান, বর্ণনায় কর্মীর নাম; সদস্যের সুবিধা কর্মীর নিজের ঘর থেকেই (উপরে)
            $corporate = null;
            if ($toCompany) {
                $corporate = app(\App\Modules\Beauty\Customers\CorporateAccounts::class)->memberOf($booking->customer_id === null ? null : (int) $booking->customer_id);
                if ($corporate === null) {
                    throw ValidationException::withMessages(['to_company' => __('beauty::corporate.not_member')]);
                }
            }

            // ⭐ রেফারেলের স্বাগত কুপন (পরিকল্পনা ৪৫) — প্রথম বিলে, প্রথম পুরো-দামের সেবার লাইনে; প্রতিষ্ঠানের নামের বিলে নয়
            $welcome = $corporate === null && $room === null ? $this->welcomeOn($lines, $booking, $warehouseId, $prepaid, $benefits) : null;
            if ($welcome !== null) {
                $lines = $welcome['lines'];
            }

            $last = $mine->count() === $open->count();
            if ($last && $booking->state === BookingFlow::IN_SERVICE) {
                app(BookingFlow::class)->move((int) $booking->id, BookingFlow::COMPLETED, auth()->id());
            }
            // ⛔ বুকিংয়ের সময় UTC দেয়াল-ঘড়ি — বর্ণনায় শাখার সময় (ডেমোতে 11টার বুকিং "05:00" লিখত)
            $narration = __('beauty::foh.checkout.booking_narration', ['at' => \Carbon\CarbonImmutable::parse((string) $booking->getRawOriginal('starts_at'), 'UTC')
                ->setTimezone(\App\Modules\Beauty\Support\BranchClock::zone((int) $booking->branch_id))->format('d/m H:i')]);
            if ($corporate !== null) {
                $narration .= ' · '.__('beauty::corporate.narration', ['name' => (string) \App\Modules\Customer\Models\Customer::query()->whereKey($booking->customer_id)->first()?->name()]);
            }
            $roomTo = $this->roomTo($room, $toCompany, (int) $booking->branch_id, $narration);
            [$invoice, $made] = $this->park($lines, $roomTo !== null ? $roomTo['customer_id'] : ($corporate !== null ? (int) $corporate['account']->customer_id : ($booking->customer_id === null ? null : (int) $booking->customer_id)), $warehouseId,
                $narration, (int) $booking->branch_id, $tips, $tipTotal, $moneyAccountId, 'B-'.$booking->id, ['appointment_id' => $booking->id]);
            if ($roomTo !== null) {
                app(\App\Modules\Beauty\Pms\RoomCharges::class)->record($roomTo['link'], $invoice, $roomTo['room'], $roomTo['guest'], (int) $booking->id);
            }
            if ($welcome !== null) {
                $this->seatWelcome($welcome, $invoice);
            }
            if ($corporate !== null) {
                app(\App\Modules\Beauty\Customers\CorporateAccounts::class)->charge($corporate['account'], (int) $booking->customer_id, $invoice->fresh() ?? $invoice,
                    (int) $booking->id, BranchClock::today((int) $booking->branch_id));
            }
            AppointmentLine::query()->whereIn('id', $mine->pluck('id'))->update(['sales_invoice_id' => $invoice->id, 'prepaid_pick' => null]);
            foreach ($benefits as $lineId => [$member, $serviceId]) {
                app(MembershipBenefits::class)->record($lineId, $member, (int) $invoice->id, $serviceId);
            }
            // ⓘ বাছা প্যাকেজ/ওয়ালেট কেবল লেখা — কাটা বিল নিশ্চিত হলে ([[settle()]])
            foreach ($mine as $l) {
                if (isset($prepaid[(int) $l->id])) {
                    AppointmentLine::query()->whereKey($l->id)->update(['prepaid_pick' => (string) $prepaid[(int) $l->id]]);
                }
            }
            if ($last) {
                $booking->forceFill(['sales_invoice_id' => $invoice->id])->save();
            }

            return ['invoice' => $invoice, 'tips' => $made, 'done' => $last];
        });
    }

    /**
     * ⭐ সেবাটা প্যাকেজ বা ওয়ালেট থেকে (মালিকের পরিকল্পনা ৫৪) — এখানে কেবল যাচাই, কাটা নয়।
     *
     * ⛔ ধরে রাখা বিলে কাটলে ক্যাশিয়ার বিলটা ফেলে দিলে প্যাকেজ/ওয়ালেট ফিরত না (Tab3-এর review, ১৯ ডিসেম্বর ২০২৬)। তাই:
     *   - [[PrepaidEngine::use()]] এখানে চলে একটা ফিরিয়ে-নেওয়া savepoint-এ — ইঞ্জিনের সব নিয়ম (মেয়াদ, শাখা, সেবা, ব্যালান্স) যাচাই হয়,
     *     কিছুই থাকে না;
     *   - একই প্যাকেজ/ওয়ালেট আরেকটা বেঁচে থাকা ধরে রাখা বিলে বাছা থাকলে না — নিশ্চিতের সময় দুজনের একজন খালি হাতে ফিরত;
     *   - আসল কাটা বিল নিশ্চিত হলে [[settle()]]-এ, একই চাবি `bwline:<id>` (দুবার নয়)।
     * ⓘ গিফট কার্ড আর পয়েন্ট এখানে নয় — কাউন্টারের টেন্ডারেই কাটে।
     *
     * @return string বিলের লাইনের দাম — সবসময় '0'
     */
    private function checkPrepaid(string $pick, Appointment $booking, AppointmentLine $line): string
    {
        $field = 'prepaid.'.$line->id;
        if (preg_match('/^(package|wallet):(\d+)$/', $pick, $m) !== 1 || $booking->customer_id === null) {
            throw ValidationException::withMessages([$field => __('beauty::prepaid.pick_bad')]);
        }
        // ⓘ আগে প্যাকেজ/ওয়ালেটের তালা, তারপর খোঁজা — দুই ক্যাশিয়ার একসাথে একই প্যাকেজ বাছলে দ্বিতীয়জন প্রথমজনের বাছা দেখে (Tab2-এর review)
        try {
            app(PrepaidStore::class)->lockHolding($m[1], (int) $m[2]);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages([$field => __('beauty::prepaid.pick_bad')]);
        }
        if ($this->pickedElsewhere($pick, (int) $line->id)) {
            throw ValidationException::withMessages([$field => __('beauty::prepaid.pick_held')]);
        }

        $level = DB::transactionLevel();
        $refused = null;
        DB::beginTransaction();
        try {
            $this->usePrepaid($m[1], (int) $m[2], $booking, $line);
        } catch (PrepaidRefused $e) {
            $refused = $e;
        } finally {
            while (DB::transactionLevel() > $level) {
                DB::rollBack();
            }
        }
        if ($refused !== null) {
            throw ValidationException::withMessages([$field => $refused->getMessage()]);
        }

        return '0';
    }

    /**
     * ⓘ একই প্যাকেজ/ওয়ালেট আরেকটা বিলে বাছা আর এখনো কাটা হয়নি — নিশ্চিত-না-হওয়া যেকোনো অবস্থার বিল (খসড়া, সইয়ের অপেক্ষা বা পরে আসা
     *   নতুন কোনো অবস্থা: বাতিল আর নিশ্চিত বাদে সবই), আর নিশ্চিত বিল যার কাটা আটকে আছে (settle_failed_reason, "আবার চালাও"-এর অপেক্ষায়)।
     *   কেবল নিজের কোম্পানির বিল।
     */
    private function pickedElsewhere(string $pick, int $lineId): bool
    {
        $bills = fn () => SalesInvoice::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('deleted_at');
        $held = $bills()->whereNotIn('status', [...DocumentStatus::POSTED, DocumentStatus::CANCELLED])->select('id');
        $posted = $bills()->whereIn('status', DocumentStatus::POSTED)->select('id');

        // ⓘ প্যাকেজের পণ্য-সারিও ([[productPrepaid()]]) — বিলের পণ্যের লাইনে বাছা, এখনো না-কাটা
        $open = fn ($q) => $q->where(fn ($q) => $q->whereIn('sales_invoice_id', $held)
            ->orWhere(fn ($q) => $q->whereNotNull('settle_failed_reason')->whereIn('sales_invoice_id', $posted)));

        return AppointmentLine::query()->where('prepaid_pick', $pick)->whereKeyNot($lineId)->where($open)->exists()
            || BillLine::query()->where('prepaid_pick', $pick)->whereNull('appointment_line_id')->where($open)->exists();
    }

    private function usePrepaid(string $kind, int $holdingId, Appointment $booking, AppointmentLine $line): int
    {
        return app(PrepaidEngine::class)->use($kind, $holdingId, (int) $booking->customer_id, (int) $booking->branch_id, (int) $line->service_id,
            'bwline:'.$line->id, $kind === Holding::WALLET ? (string) $line->price : null, 'beauty_appointment_line', (int) $line->id, auth()->id());
    }

    /**
     * ⭐ বিল নিশ্চিত হলো ([[\App\Modules\Beauty\Listeners\SettleTheSalonBillWhenItIsConfirmed]]) — এখন প্যাকেজ/ওয়ালেট কাটা আর টিপের
     *   আদায়ের ভাউচার। দুটোই একবারই (চাবি `bwline:<id>`; টিপের voucher_id বসলে আর নয়)। ধরে রাখা বিল ফেলে দিলে এখানে কখনো আসে না,
     *   তাই খাতায় কিছুই থাকে না।
     * ⛔ কাটার আগে বিলের লাইন মেলানো (Tab2-এর review, CO 19 ডিসেম্বর): বুকিং-লাইনের [[BillLine]] ধরে বিলের লাইনটা থাকতে হবে আর তার
     *   amount শূন্য হতে হবে — কাউন্টারে লাইনটা মুছে বা দাম বসিয়ে নিশ্চিত করলে গ্রাহক টাকাও দিলেন, প্যাকেজও কাটত।
     * ⛔ না মিললে বা ইঞ্জিন না দিলে কাটা হয় না, কারণটা লাইনে থাকে (settle_failed_reason); টিপের ভাউচার না বসলে কারণ টিপের সারিতে
     *   (post_failed_reason)। বিলের পাতা আর আজকের পাতায় দেখায়, "আবার চালাও" ([[retry()]]) — চাবির কারণে দুবার কাটে না।
     * ⓘ সব প্যাকেজের লাইন এক লেনদেনে, প্রতিটা নিজের savepoint-এ (একটা আটকালে বাকিগুলো কাটে, আটকানোটার কারণ লেখা থাকে)।
     *
     * @return array{prepaid: int, tips: int, failed: int}
     */
    public function settle(int $invoiceId): array
    {
        $out = ['prepaid' => 0, 'tips' => 0, 'failed' => 0];
        $invoice = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->find($invoiceId);
        if ($invoice === null || ! in_array($invoice->status, DocumentStatus::POSTED, true)) {
            return $out;
        }
        BillLine::rebind($invoiceId); // ⓘ কাউন্টার লাইন নতুন করে লিখে থাকলে — আগে বাঁধা (idempotent)

        DB::transaction(function () use ($invoiceId, &$out): void {
            $store = app(PrepaidStore::class);
            foreach (AppointmentLine::query()->where('sales_invoice_id', $invoiceId)->whereNotNull('prepaid_pick')->orderBy('id')->lockForUpdate()->get() as $line) {
                if ($store->findUse('bwline:'.$line->id) !== null) {
                    if ($line->settle_failed_reason !== null) {
                        $line->forceFill(['settle_failed_reason' => null])->save();
                    }

                    continue;
                }
                $m = [];
                $reason = $this->lineMismatch($invoiceId, $line);
                $booking = $reason === null ? Appointment::query()->find($line->appointment_id) : null;
                if ($reason === null && ($booking === null || $booking->customer_id === null || preg_match('/^(package|wallet):(\d+)$/', (string) $line->prepaid_pick, $m) !== 1)) {
                    $reason = __('beauty::prepaid.settle_bad_pick');
                }
                if ($reason === null && $booking !== null && count($m) === 3) {
                    try {
                        DB::transaction(fn (): int => $this->usePrepaid($m[1], (int) $m[2], $booking, $line));
                        $out['prepaid']++;
                    } catch (PrepaidRefused $e) {
                        $reason = $e->getMessage();
                    } catch (\Throwable $e) {
                        report($e);
                        $reason = __('beauty::prepaid.settle_failed');
                    }
                }
                $line->forceFill(['settle_failed_reason' => $reason === null ? null : mb_substr($reason, 0, 255)])->save();
                $out['failed'] += $reason === null ? 0 : 1;
            }

            // ⭐ প্যাকেজের পণ্য-সারি — বিলের পণ্যের লাইন ধরে, এককপ্রতি একটা ব্যবহার (চাবি `bwbill:<সারি>:<k>`); সব একক একসাথে, নয়তো একটাও না
            foreach (BillLine::query()->where('sales_invoice_id', $invoiceId)->whereNull('appointment_line_id')->whereNotNull('prepaid_pick')->orderBy('id')->lockForUpdate()->get() as $row) {
                $units = max(1, (int) $row->prepaid_units);
                if ($store->findUse('bwbill:'.$row->id.':'.$units) !== null) {
                    if ($row->settle_failed_reason !== null) {
                        $row->forceFill(['settle_failed_reason' => null])->save();
                    }

                    continue;
                }
                $m = [];
                $reason = $this->productLineMismatch($invoiceId, $row, $units);
                $guest = $reason === null ? $this->guestOf($invoiceId) : null;
                if ($reason === null && ($guest === null || preg_match('/^package:(\d+)$/', (string) $row->prepaid_pick, $m) !== 1)) {
                    $reason = __('beauty::prepaid.settle_bad_pick');
                }
                if ($reason === null && $guest !== null && count($m) === 2) {
                    try {
                        DB::transaction(function () use ($m, $guest, $row, $units): void {
                            for ($k = 1; $k <= $units; $k++) {
                                $this->useProductPrepaid((int) $m[1], $guest['customer_id'], $guest['branch_id'], (int) $row->product_id,
                                    'bwbill:'.$row->id.':'.$k, 'beauty_bill_line', (int) $row->id);
                            }
                        });
                        $out['prepaid']++;
                    } catch (PrepaidRefused $e) {
                        $reason = $e->getMessage();
                    } catch (\Throwable $e) {
                        report($e);
                        $reason = __('beauty::prepaid.settle_failed');
                    }
                }
                $row->forceFill(['settle_failed_reason' => $reason === null ? null : mb_substr($reason, 0, 255)])->save();
                $out['failed'] += $reason === null ? 0 : 1;
            }
        });

        $tips = Tip::unposted()->where('sales_invoice_id', $invoiceId)->whereNull('voucher_id')->whereNotNull('money_account_id')->get();
        foreach ($tips->groupBy(fn (Tip $t) => $t->branch_id.'|'.$t->money_account_id) as $group) {
            $ids = $group->pluck('id')->all();
            try {
                $out['tips'] += DB::transaction(function () use ($ids, $invoice): int {
                    $locked = Tip::unposted()->whereKey($ids)->whereNull('voucher_id')->lockForUpdate()->get();
                    if ($locked->isEmpty()) {
                        return 0;
                    }
                    $first = $locked->first();
                    $voucher = $this->postTips((int) $first->branch_id, (int) $first->money_account_id,
                        \App\Core\Support\Money::sumOf($locked->all(), fn (Tip $t) => (string) $t->amount), (string) ($first->tip_ref ?? $invoice->document_no));
                    Tip::unposted()->whereKey($locked->pluck('id'))->update([
                        'voucher_id' => $voucher->id, 'posted_on' => Carbon::parse($voucher->trx_date)->toDateString(), 'post_failed_reason' => null,
                    ]);

                    return $locked->count();
                });
            } catch (\Throwable $e) {
                report($e);
                $reason = $e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : __('beauty::foh.checkout.tip_post_failed');
                Tip::unposted()->whereKey($ids)->whereNull('voucher_id')->update(['post_failed_reason' => mb_substr($reason, 0, 255)]);
                $out['failed']++;
            }
        }

        return $out;
    }

    /**
     * ⭐ "আবার চালাও" — বিলের পাতা বা আজকের পাতা থেকে: আটকে থাকা কাটা আর টিপ আবার; চাবির কারণে আগে হওয়াটা আর হয় না।
     *   নতুন কিছু কাটলে সেই বিলের কমিশন আবার ([[\App\Modules\Beauty\Commission\BeautyCommissionFeed::invoice()]] — কাটা-না-হওয়া
     *   প্যাকেজের লাইন আগে বাদ ছিল, এখন সেশনের মূল্যে বসে; আগে বসা সারি দুবার নয়)।
     *
     * @return array{prepaid: int, tips: int, failed: int}
     */
    public function retry(int $invoiceId): array
    {
        $out = $this->settle($invoiceId);
        if ($out['prepaid'] > 0) {
            $invoice = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->find($invoiceId);
            if ($invoice !== null) {
                try {
                    app(\App\Modules\Beauty\Commission\BeautyCommissionFeed::class)->invoice($invoice);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $out;
    }

    /**
     * ⭐ নিশ্চিত বিলে যা আটকে আছে — প্যাকেজ/ওয়ালেট কাটা হয়নি বা টিপের ভাউচার বসেনি; বিল ধরে, কারণসহ (বিলের পাতা আর আজকের পাতার সতর্কবার্তা)।
     *   শাখা দিলে সেই শাখার, বুকিং দিলে সেই বুকিংয়ের বিলগুলোর।
     *
     * @return list<array{invoice_id: int, no: string, items: list<array{what: string, reason: string}>}>
     */
    public function stuck(?int $branchId = null, ?int $appointmentId = null): array
    {
        $bookings = Appointment::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($appointmentId !== null, fn ($q) => $q->whereKey($appointmentId))->select('id');
        $lines = AppointmentLine::query()->whereNotNull('settle_failed_reason')->whereNotNull('sales_invoice_id')->whereIn('appointment_id', $bookings)
            ->orderByDesc('id')->limit(30)->get(['id', 'service_id', 'sales_invoice_id', 'settle_failed_reason']);
        $tips = Tip::unposted()->whereNotNull('post_failed_reason')->whereNull('voucher_id')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($appointmentId !== null, fn ($q) => $q->whereIn('sales_invoice_id', AppointmentLine::query()->where('appointment_id', $appointmentId)->whereNotNull('sales_invoice_id')->select('sales_invoice_id')))
            ->orderByDesc('id')->limit(30)->get(['id', 'sales_invoice_id', 'professional_name', 'amount', 'post_failed_reason']);

        $billLines = BillLine::query()->whereNotNull('settle_failed_reason')->whereNull('appointment_line_id')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($appointmentId !== null, fn ($q) => $q->whereIn('sales_invoice_id', AppointmentLine::query()->where('appointment_id', $appointmentId)->whereNotNull('sales_invoice_id')->select('sales_invoice_id')))
            ->orderByDesc('id')->limit(30)->get(['id', 'product_id', 'sales_invoice_id', 'settle_failed_reason']);

        $out = [];
        foreach ($lines as $l) {
            $out[(int) $l->sales_invoice_id][] = ['what' => (string) Service::query()->find($l->service_id)?->name_en, 'reason' => (string) $l->settle_failed_reason];
        }
        foreach ($billLines as $b) {
            $out[(int) $b->sales_invoice_id][] = ['what' => (string) Product::query()->find($b->product_id)?->name(), 'reason' => (string) $b->settle_failed_reason];
        }
        foreach ($tips as $t) {
            $out[(int) $t->sales_invoice_id][] = ['what' => __('beauty::foh.settle.tip', ['name' => (string) $t->professional_name, 'amount' => \App\Core\Support\Money::format((string) $t->amount)]),
                'reason' => (string) $t->post_failed_reason];
        }
        $numbers = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereKey(array_keys($out))->pluck('document_no', 'id');

        return collect($out)->map(fn (array $items, int $id): array => ['invoice_id' => $id, 'no' => (string) ($numbers[$id] ?? $id), 'items' => $items])->values()->all();
    }

    /** কাটা কেন আটকাল — বিলের লাইন নেই বা তার দাম শূন্য নয়; মিললে null */
    private function lineMismatch(int $invoiceId, AppointmentLine $line): ?string
    {
        $lineId = BillLine::query()->where('sales_invoice_id', $invoiceId)->where('appointment_line_id', $line->id)->value('sales_invoice_line_id');
        $billLine = $lineId === null ? null : SalesInvoiceLine::query()->where('sales_invoice_id', $invoiceId)->find((int) $lineId);
        if ($billLine === null) {
            return __('beauty::prepaid.settle_line_gone');
        }
        if (bccomp(bcadd((string) $billLine->amount, '0', 4), '0', 4) !== 0) {
            return __('beauty::prepaid.settle_line_priced', ['amount' => \App\Core\Support\Money::format((string) $billLine->amount)]);
        }

        return null;
    }

    /**
     * ⓘ ক্যাশিয়ার ধরে রাখা বিল ফেলে দিলে (মোছা বা বাতিল) বুকিংয়ের লাইন আর সেই বিলে বাঁধা থাকে না — আবার বিল করা যায়;
     *   সেই বিলের না-বসা টিপের সারিও যায় (খাতায় কিছু বসেনি, তাই ফেরানোর কিছু নেই)।
     */
    /**
     * ⭐ রেফারেলের স্বাগত কুপন — অতিথির না-বসা কুপন থাকলে ([[\App\Modules\Beauty\Customers\GuestReferrals::unusedWelcome()]]) প্রথম
     *   পুরো-দামের সেবার লাইনে ইঞ্জিনের অঙ্কে দাম কমে (সদস্যের ছাড়ের মতো — বিলের ছাড়ের অনুমোদনে যায় না); কুপনের ব্যবহার বিল রাখার পরে
     *   ([[seatWelcome()]])। প্রচার বন্ধ, অফার না খাটলে বা অঙ্ক দামের বেশি হলে কিছুই নয়।
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<int, string>  $prepaid
     * @param  array<int, mixed>  $benefits
     * @return array{lines: list<array<string, mixed>>, index: int, worth: string, context: array<string, mixed>, welcome: \App\Modules\Beauty\Models\ReferralWelcome}|null
     */
    private function welcomeOn(array $lines, Appointment $booking, int $warehouseId, array $prepaid, array $benefits): ?array
    {
        $offers = app(\App\Core\Contracts\SalesOffers::class);
        $welcome = $booking->customer_id === null ? null : app(\App\Modules\Beauty\Customers\GuestReferrals::class)->unusedWelcome((int) $booking->customer_id);
        if ($welcome === null || ! $offers->enabled() || ! class_exists(\App\Modules\Sales\Services\CounterOffers::class)) {
            return null;
        }
        $guest = \App\Modules\Customer\Models\Customer::query()->find((int) $booking->customer_id);
        foreach ($lines as $i => $row) {
            $lineId = (int) ($row['appointment_line_id'] ?? 0);
            if ($lineId === 0 || isset($prepaid[$lineId]) || isset($benefits[$lineId])) {
                continue;
            }
            $product = Product::query()->find((int) $row['product_id']);
            if ($product === null) {
                continue;
            }
            $context = app(\App\Modules\Sales\Services\CounterOffers::class)->contextFor($guest, (int) $booking->branch_id, $warehouseId, $product, '1', (string) $row['rate']);
            $context['coupon_promotion_ids'] = [(int) $welcome->promotion_id];
            $hit = collect($offers->suggest($context)['eligible'] ?? [])->first(fn (array $r) => (int) $r['id'] === (int) $welcome->promotion_id && ! empty($r['billable']));
            $worth = $hit === null ? '0' : bcadd((string) $hit['worth'], '0', 4);
            if (bccomp($worth, '0', 4) <= 0 || bccomp($worth, (string) $row['rate'], 4) > 0) {
                continue;
            }
            $lines[$i]['rate'] = bcsub((string) $row['rate'], $worth, 4);
            $lines[$i][self::PRICED] = __('beauty::prepaid.priced_welcome');
            $lines[$i]['narration'] = trim(($row['narration'] ?? '').' '.__('beauty::guest.referral.welcome_narration', ['code' => $welcome->code]));

            return ['lines' => $lines, 'index' => $i, 'worth' => $worth, 'context' => $context, 'welcome' => $welcome];
        }

        return null;
    }

    /**
     * স্বাগত কুপনের ব্যবহার লেখা — প্রচারের কুপন-ডেস্কে (একবার, কার নামে, মেয়াদ সব সেখানে), বিলের সেই লাইনে; অঙ্ক না মিললে থামা।
     *
     * @param  array{index: int, worth: string, context: array<string, mixed>, welcome: \App\Modules\Beauty\Models\ReferralWelcome}  $welcome
     */
    private function seatWelcome(array $welcome, SalesInvoice $invoice): void
    {
        $lineId = (int) ($invoice->lines()->orderBy('id')->pluck('id')->values()[$welcome['index']] ?? 0);
        $seated = app(\App\Core\Contracts\SalesOffers::class)->redeemCoupon((string) $welcome['welcome']->code, $welcome['context'],
            SalesInvoice::drillSourceType(), (int) $invoice->id, $lineId);
        if (bccomp($seated, $welcome['worth'], 4) !== 0) {
            throw ValidationException::withMessages(['services' => __('sales::offers.changed_while_billing')]);
        }
        $welcome['welcome']->forceFill(['sales_invoice_id' => $invoice->id])->save();
    }

    /**
     * ⭐ সদস্যের পণ্যে ছাড় — পণ্যের লাইনে, সদস্যপদের `product_discount_percent` হারে; বর্ণনায় লেখা থাকে।
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function memberProducts(array $lines, int $guestId, int $branchId): array
    {
        $today = BranchClock::today($branchId);
        foreach ($lines as $i => $l) {
            if (($l['kind'] ?? null) !== BillLine::PRODUCT || ($l['prepaid'] ?? null) !== null) {
                continue;
            }
            $member = app(MembershipBenefits::class)->productPriceOf((string) $l['rate'], $guestId, $today);
            if ($member['percent'] === null) {
                continue;
            }
            $lines[$i]['rate'] = $member['rate'];
            $lines[$i][self::PRICED] = __('beauty::prepaid.priced_member');
            $lines[$i]['narration'] = trim(($l['narration'] ?? '').' '.__('beauty::prepaid.member_off', ['percent' => $member['percent']]));
        }

        return $lines;
    }

    /** বুকিংয়ের লাইনের দাম ইঞ্জিনের হলে তার কারণ ([[StaffTierPrice::sourceOf()]], [[\App\Modules\Beauty\Services\Digital\LastMinuteOffers]]); নইলে null */
    private function bookedPriceReason(Appointment $booking, AppointmentLine $line): ?string
    {
        $source = (string) ($line->price_source ?? '');
        if (! in_array($source, ['list', 'tier'], true)) {
            return null;
        }

        return __($booking->last_minute_percent !== null ? 'beauty::prepaid.priced_offer' : 'beauty::prepaid.priced_'.$source);
    }

    private function freeDeadDrafts(Appointment $booking): void
    {
        $ids = AppointmentLine::query()->where('appointment_id', $booking->id)->whereNotNull('sales_invoice_id')->pluck('sales_invoice_id')
            ->push($booking->sales_invoice_id)->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }
        $alive = SalesInvoice::query()->withoutGlobalScopes()->whereKey($ids)->whereNull('deleted_at')->where('status', '!=', DocumentStatus::CANCELLED)->pluck('id')
            ->map(fn ($id) => (int) $id);
        $dead = $ids->diff($alive)->values()->all();
        if ($dead === []) {
            return;
        }
        AppointmentLine::query()->where('appointment_id', $booking->id)->whereIn('sales_invoice_id', $dead)->update(['sales_invoice_id' => null, 'prepaid_pick' => null]);
        Tip::unposted()->whereIn('sales_invoice_id', $dead)->whereNull('voucher_id')->delete();
        // ⓘ মরা বিলের স্বাগত কুপন ফেরে — অফারের ব্যবহার উল্টে, অতিথির কুপন আবার না-বসা (পরিকল্পনা ৪৫)
        foreach (\App\Modules\Beauty\Models\ReferralWelcome::query()->whereIn('sales_invoice_id', $dead)->get() as $w) {
            app(\App\Core\Contracts\SalesOffers::class)->reverseAll(SalesInvoice::drillSourceType(), (int) $w->sales_invoice_id);
            $w->forceFill(['sales_invoice_id' => null])->save();
        }
        if (in_array((int) $booking->sales_invoice_id, $dead, true)) {
            $booking->forceFill(['sales_invoice_id' => null])->save();
        }
    }

    /**
     * কাউন্টারে ধরে রাখা বিল + টিপের ভাউচার আর সারি — দুই পথের (টোকেন, বুকিং) এক জোড়া।
     *
     * @param  list<array{product_id: int, qty: string, rate: string, narration: ?string}>  $lines
     * @param  list<array{name: string, amount: string, professional_id: ?int}>  $tips
     * @param  array<string, int>  $link
     * @return array{0: SalesInvoice, 1: list<Tip>}
     */
    /**
     * ⭐ হোটেলের স্পা — বিল রুমে (পরিকল্পনার সারি 95; [[\App\Modules\Beauty\Pms\RoomCharges]]): বিলের গ্রাহক হোটেল (টাকা হোটেলের
     *   পাওনায়, নগদ নয়), বর্ণনায় রুম আর অতিথি। ⛔ প্রতিষ্ঠানের নামে আর রুমে একসাথে নয় — একটা বিলের একজনই দেনাদার।
     *
     * @param  array{room_no?: string|null, guest_name?: string|null}|null  $room
     * @return array{link: \App\Modules\Beauty\Models\PmsLink, customer_id: int, room: string, guest: string}|null
     */
    private function roomTo(?array $room, bool $toCompany, int $branchId, string &$narration): ?array
    {
        if ($room === null) {
            return null;
        }
        if ($toCompany) {
            throw ValidationException::withMessages(['room_no' => __('beauty::pms.not_both')]);
        }
        $to = app(\App\Modules\Beauty\Pms\RoomCharges::class)->prepare($branchId, (string) ($room['room_no'] ?? ''), (string) ($room['guest_name'] ?? ''));
        $narration .= ' · '.__('beauty::pms.narration', ['room' => $to['room'], 'guest' => $to['guest']]);

        return $to;
    }

    private function park(array $lines, ?int $customerId, int $warehouseId, string $narration, int $branchId, array $tips, string $tipTotal, ?int $moneyAccountId, string $ref, array $link): array
    {
        $charge = $this->serviceCharge($lines);
        if ($charge !== null) {
            $lines[] = $charge;
        }
        // ⭐ দাম বিউটির ইঞ্জিনের যে সারিগুলোর — কেবল সেগুলো বিক্রির দাম-নিয়মের মাফ পায়, এই ডাকের ভেতরেই ([[BeautyPricedBills::vouching()]])
        $vouched = [];
        foreach ($lines as $l) {
            if (filled($l[self::PRICED] ?? null)) {
                $vouched[] = ['product_id' => (int) $l['product_id'], 'rate' => (string) $l['rate'], 'reason' => (string) $l[self::PRICED]];
            }
        }
        $invoice = BeautyPricedBills::vouching($vouched, fn () => $this->pos->park(['customer_id' => $customerId, 'warehouse_id' => $warehouseId, 'narration' => $narration],
            array_map(fn (array $l): array => array_diff_key($l, ['professional_id' => 1, 'kind' => 1, 'appointment_line_id' => 1, self::PRICED => 1]), $lines)));
        $this->recordWho($invoice, $lines, $branchId);

        $made = [];
        if (bccomp($tipTotal, '0', 4) > 0) {
            // ⛔ টিপের ভাউচার এখানে নয় — বিল নিশ্চিত হলে ([[settle()]]); ধরে রাখা বিল ফেলে দিলে খাতায় কিছুই থাকে না
            $this->mustBeMoneyAccount((int) $moneyAccountId);
            foreach ($tips as $t) {
                $made[] = Tip::query()->create([
                    ...$link, 'company_id' => CompanyContext::id(), 'branch_id' => $branchId,
                    'professional_id' => $t['professional_id'] ?? null, 'professional_name' => $t['name'], 'amount' => $t['amount'],
                    'sales_invoice_id' => $invoice->id, 'voucher_id' => null, 'money_account_id' => $moneyAccountId, 'tip_ref' => mb_substr($ref, 0, 40),
                    'created_by' => auth()->id(),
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
    private function serviceLines(array $rows, ?int $tokenProfessional = null, ?int $branchId = null): array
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
            $pro = $row['professional_id'] ?? $tokenProfessional;
            $rate = $row['rate'] ?? null;
            $tier = false;
            // ⭐ সারি 50: হাতে দাম না লিখলে — যিনি করলেন তাঁর স্তরের দাম (বুকিংয়ের মতোই [[StaffTierPrice]]);
            //    স্তরের সারি দাম না বদলালে আগের মতো পণ্যের দাম
            if (! filled($rate) && filled($pro)) {
                $serviceId = Service::query()->where('product_id', $product->id)->value('id');
                if ($serviceId !== null) {
                    $rate = app(StaffTierPrice::class)->onlyIfTierChangesIt((int) $serviceId, $branchId, (int) $pro);
                    $tier = filled($rate);
                }
            }
            $line = $this->line($product, '1', $rate, $pro, $row['by'] ?? null, BillLine::SERVICE);
            // ⓘ স্তরের দাম ইঞ্জিনের — হাতে লেখা দাম নয়, তাই কেবল এটাই দাম-নিয়মের মাফ পায় ([[park()]])
            $out[] = $tier ? [...$line, self::PRICED => __('beauty::prepaid.priced_tier')] : $line;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{product_id: int, qty: string, rate: string, narration: ?string}>
     */
    private function productLines(array $rows, bool $prepaidToo = false): array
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
            $line = $this->line($product, $qty, $row['rate'] ?? null, $row['professional_id'] ?? null, $row['by'] ?? null, BillLine::PRODUCT);
            // ⓘ প্যাকেজ থেকে — কেবল বুকিংয়ের বিলে (গ্রাহক চেনা); টোকেনের বিলে বাছা থাকলেও ফেলে দেওয়া
            if ($prepaidToo && filled($row['prepaid'] ?? null)) {
                $line['prepaid'] = (string) $row['prepaid'];
            }
            $out[] = $line;
        }

        return $out;
    }

    /**
     * ⭐ প্যাকেজের পণ্য-সারি (CO ১৯ ডিসেম্বর: "প্যাকেজে পণ্য থাকলে বিলে সেটাও কাটা চাই") — বিলের পণ্যের লাইনে "প্যাকেজ থেকে" বাছা থাকলে:
     *   - একক পূর্ণসংখ্যা (প্যাকেজে "শ্যাম্পু ×২" — আধা নয়), গ্রাহক চেনা, প্যাকেজটা আরেকটা না-কাটা বিলে বাছা নয়;
     *   - সেবার মতোই ইঞ্জিনের সব নিয়ম ফিরিয়ে-নেওয়া savepoint-এ যাচাই ([[checkPrepaid()]]), এই বিলের সব পণ্য-লাইন একসাথে
     *     (একই প্যাকেজের দুই লাইন মিলে বাকির বেশি হলে এখানেই থামে);
     *   - লাইন শূন্য দামে, বর্ণনায় "প্যাকেজ থেকে"; মাল গুদাম থেকে বিলের সাথেই যায়, প্যাকেজ কাটে বিল নিশ্চিত হলে ([[settle()]])।
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function productPrepaid(array $lines, Appointment $booking): array
    {
        $picks = [];
        foreach ($lines as $i => $l) {
            if (($l['prepaid'] ?? null) === null) {
                continue;
            }
            $m = [];
            if ($booking->customer_id === null || preg_match('/^package:(\d+)$/', (string) $l['prepaid'], $m) !== 1) {
                throw ValidationException::withMessages(['products' => __('beauty::prepaid.product_pick_bad')]);
            }
            $units = (int) $l['qty'];
            if ($units < 1 || bccomp((string) $l['qty'], (string) $units, 4) !== 0) {
                throw ValidationException::withMessages(['products' => __('beauty::prepaid.product_qty_whole')]);
            }
            try {
                app(PrepaidStore::class)->lockHolding(Holding::PACKAGE, (int) $m[1]);
            } catch (ModelNotFoundException) {
                throw ValidationException::withMessages(['products' => __('beauty::prepaid.product_pick_bad')]);
            }
            if ($this->pickedElsewhere((string) $l['prepaid'], 0)) {
                throw ValidationException::withMessages(['products' => __('beauty::prepaid.pick_held')]);
            }
            $picks[$i] = [(int) $m[1], $units];
        }
        if ($picks === []) {
            return $lines;
        }

        $level = DB::transactionLevel();
        $refused = null;
        DB::beginTransaction();
        try {
            foreach ($picks as $i => [$holdingId, $units]) {
                for ($k = 1; $k <= $units; $k++) {
                    $this->useProductPrepaid($holdingId, (int) $booking->customer_id, (int) $booking->branch_id, (int) $lines[$i]['product_id'],
                        'bwcheck:'.$booking->id.':'.$i.':'.$k, null, null);
                }
            }
        } catch (PrepaidRefused $e) {
            $refused = $e;
        } finally {
            while (DB::transactionLevel() > $level) {
                DB::rollBack();
            }
        }
        if ($refused !== null) {
            throw ValidationException::withMessages(['products' => $refused->getMessage()]);
        }

        foreach ($picks as $i => [, $units]) {
            $lines[$i]['rate'] = '0.0000';
            $lines[$i][self::PRICED] = __('beauty::prepaid.priced_package');
            $lines[$i]['prepaid_units'] = $units;
            $lines[$i]['narration'] = trim(($lines[$i]['narration'] ?? '').' '.__('beauty::prepaid.from_package'));
        }

        return $lines;
    }

    private function useProductPrepaid(int $holdingId, int $customerId, int $branchId, int $productId, string $key, ?string $sourceType, ?int $sourceId): int
    {
        return app(PrepaidEngine::class)->use(Holding::PACKAGE, $holdingId, $customerId, $branchId, null, $key, null, $sourceType, $sourceId,
            auth()->id(), null, $productId);
    }

    /** পণ্যের লাইনের কাটা কেন আটকাল — বিলে লাইনটা নেই, দাম বসেছে, বা পরিমাণ বদলেছে; মিললে null */
    private function productLineMismatch(int $invoiceId, BillLine $row, int $units): ?string
    {
        $billLine = $row->sales_invoice_line_id === null ? null : SalesInvoiceLine::query()->where('sales_invoice_id', $invoiceId)->find((int) $row->sales_invoice_line_id);
        if ($billLine === null) {
            return __('beauty::prepaid.settle_product_gone');
        }
        if (bccomp(bcadd((string) $billLine->amount, '0', 4), '0', 4) !== 0) {
            return __('beauty::prepaid.settle_product_priced', ['amount' => \App\Core\Support\Money::format((string) $billLine->amount)]);
        }
        if (bccomp(bcadd((string) $billLine->qty, '0', 4), (string) $units, 4) !== 0) {
            return __('beauty::prepaid.settle_product_qty', ['units' => $units]);
        }

        return null;
    }

    /**
     * বিলের অতিথি আর শাখা — বিলটা যে বুকিংয়ের (প্রতিষ্ঠানের নামের বিলেও প্যাকেজ অতিথির নিজের)।
     *
     * @return array{customer_id: int, branch_id: int}|null
     */
    private function guestOf(int $invoiceId): ?array
    {
        $appointmentId = AppointmentLine::query()->where('sales_invoice_id', $invoiceId)->value('appointment_id');
        $booking = $appointmentId === null ? null : Appointment::query()->find((int) $appointmentId);

        return $booking === null || $booking->customer_id === null ? null
            : ['customer_id' => (int) $booking->customer_id, 'branch_id' => (int) $booking->branch_id];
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
            // ⓘ বুকিংয়ের লাইন কর্মী ছাড়াও সারি পায় — প্যাকেজের লাইন নিশ্চিতের সময় এখান দিয়েই মেলে ([[settle()]])
            if ((($l['professional_id'] ?? null) === null && ($l['appointment_line_id'] ?? null) === null && ($l['prepaid'] ?? null) === null) || $row === null || (int) $row->product_id !== (int) $l['product_id']) {
                continue;
            }
            BillLine::query()->create([
                'branch_id' => $branchId, 'sales_invoice_id' => $invoice->id, 'sales_invoice_line_id' => $row->id, 'line_no' => (int) $row->line_no,
                'product_id' => (int) $l['product_id'], 'professional_id' => ($l['professional_id'] ?? null) === null ? null : (int) $l['professional_id'],
                'kind' => (string) $l['kind'], 'appointment_line_id' => ($l['appointment_line_id'] ?? null) === null ? null : (int) $l['appointment_line_id'],
                // ⓘ প্যাকেজের পণ্য-সারি — কাটা বিল নিশ্চিত হলে ([[settle()]])
                'prepaid_pick' => ($l['prepaid'] ?? null) === null ? null : (string) $l['prepaid'],
                'prepaid_units' => ($l['prepaid'] ?? null) === null ? null : (int) ($l['prepaid_units'] ?? 1),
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
            // ⓘ তালিকা থেকে বাছা কর্মী হলে নাম তাঁর নিজের — হাতে লেখার দরকার নেই
            if ($name === '' && filled($t['professional_id'] ?? null)) {
                $name = (string) \App\Modules\Beauty\Models\Professional::query()->whereKey((int) $t['professional_id'])->value('display_name');
            }
            if ($name === '') {
                throw ValidationException::withMessages(['tips' => __('beauty::foh.checkout.tip_who')]);
            }
            $out[] = ['name' => mb_substr($name, 0, 80), 'amount' => $amount, 'professional_id' => filled($t['professional_id'] ?? null) ? (int) $t['professional_id'] : null];
        }

        return $out;
    }

    private function mustBeMoneyAccount(int $moneyAccountId): void
    {
        if (! app(VoucherService::class)->moneyAccounts()->contains('id', $moneyAccountId)) {
            throw ValidationException::withMessages(['money_account_id' => __('beauty::foh.checkout.tip_account')]);
        }
    }

    /**
     * ⓘ টিপের আদায় — ডেবিট টাকার খাত / ক্রেডিট ২১৫৮; শাখার, বিল নিশ্চিতের দিনের (সার্ভিসের জামানতের একই পথ)।
     * ⛔ খাত আবার যাচাই — বিল ধরে রাখার পরে খাতটা বন্ধ হতে পারে; তখন ভাউচার নয়, কারণ টিপে ([[settle()]])।
     */
    private function postTips(int $branchId, int $moneyAccountId, string $amount, string $token): Voucher
    {
        $this->mustBeMoneyAccount($moneyAccountId);
        $vouchers = app(VoucherService::class);

        return $vouchers->post($vouchers->create([
            'type' => Voucher::RECEIPT,
            'trx_date' => Carbon::now()->toDateString(),
            'branch_id' => $branchId,
            'narration' => __('beauty::foh.checkout.tip_narration', ['token' => $token]),
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $vouchers->twoLineEntry(type: Voucher::RECEIPT, fromAccountId: (int) StandardChart::accountFor(StandardChart::TIPS_PAYABLE)->id, toAccountId: $moneyAccountId, amount: $amount)));
    }
}
