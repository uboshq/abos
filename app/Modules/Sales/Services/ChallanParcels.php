<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Contracts\ParcelCouriers;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\DocumentStatus;
use App\Modules\Sales\Models\ChallanParcel;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ⭐ সাধারণ চালানের মাল কুরিয়ারে (মালিকের "গ", ২ জানুয়ারি ২০২৭) — কুরিয়ারের একই ইঞ্জিন ([[ParcelCouriers]]), চালানের নিজের পার্সেলের খাতা।
 *
 * ⓘ কোম্পানির সুইচ `sales.courier`, শুরুতে বন্ধ; কুরিয়ার বসানো না থাকলে কিছু দেখা যায় না।
 * ⛔ ডেলিভারিতে টাকা (COD) কর্মী অঙ্ক লিখে দেন না — কোন বিলের, সেটা বাছেন; অঙ্ক সেই বিলের তখনকার বাকি।
 * ⛔ সারি বসে কুরিয়ারকে ডাকার আগে (`sending`): উত্তর হারালে পরের বুকিং আগে মেলায়, একই মালের দুটো পার্সেল হয় না।
 * ⛔ webhook কেবল ডাক — ধাপ আসে কুরিয়ারের সার্ভার থেকে; শেষ ধাপ আর বদলায় না।
 * ⓘ পৌঁছালে COD-এর রসিদ কুরিয়ারের clearing খাতে, বিলের বিপরীতে; কুরিয়ার টাকা দিলে সেটেলমেন্ট মেলানো আগের পর্দায়।
 * ⓘ ফেরত আসা মাল বিক্রয়-ফেরতের নিজের পথে — এখানে মজুদ নড়ে না।
 */
final class ChallanParcels
{
    public const SWITCH = 'sales.courier';

    public const ASK_EVERY_HOURS = 3;

    public const ASK_DAYS = 60;

    public function __construct(
        private readonly ParcelCouriers $couriers,
        private readonly OnlineMoneyBooks $books,
        private readonly InvoicePayLinks $links,
        private readonly ChallanBills $bills,
        private readonly SettingsService $settings,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
    ) {}

    public function isOn(): bool
    {
        return (bool) $this->settings->get(self::SWITCH, false) && $this->couriers->choices() !== [];
    }

    /** @return Collection<int, ChallanParcel> */
    public function of(DeliveryChallan $challan): Collection
    {
        return ChallanParcel::query()->where('delivery_challan_id', $challan->id)->orderByDesc('id')->get();
    }

    /** পাতায় বুকিংয়ের ফর্ম দেখানো যায় কি */
    public function offeredFor(DeliveryChallan $challan): bool
    {
        return $this->isOn() && $challan->status === DocumentStatus::CONFIRMED && ! $this->busy($challan)
            && ! ($challan->sales_order_id !== null && $this->couriers->shipsOrderItself((int) $challan->sales_order_id));
    }

    /**
     * কুরিয়ারের ফর্মে আগে-ভরা প্রাপক — চালানের গ্রাহক আর মাল যাওয়ার ঠিকানা; মানুষ বদলাতে পারেন।
     *
     * @return array{name: string, phone: string, address: string, zone: ?int}
     */
    public function receiverFor(DeliveryChallan $challan): array
    {
        $customer = $challan->customer;

        return [
            'name' => (string) $customer?->name(), 'phone' => (string) $customer?->phone,
            'address' => (string) ($challan->ship_to ?: $customer?->address()),
            'zone' => $this->couriers->zoneFor($customer?->location?->name()),
        ];
    }

    /** @return Collection<int, SalesInvoice> যে বিলের বাকি কুরিয়ার তুলতে পারে */
    public function billsToCollect(DeliveryChallan $challan): Collection
    {
        return $this->bills->of($challan)->filter(fn (SalesInvoice $i) => $this->links->owes($i) && ! $this->billIsOut($i, $challan))->values();
    }

    /** @param array{courier_id: int, zone_id?: ?int, cod_invoice_id?: ?int, parcel_name: string, parcel_phone: string, parcel_address: string, weight_grams: int, parcel_note?: ?string} $data */
    public function book(DeliveryChallan $challan, array $data, bool $notThere = false): ChallanParcel
    {
        $lock = Cache::lock('sales.parcel.'.$challan->id, 180);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['courier_id' => __('sales::parcel.refuse.busy')]);
        }

        try {
            $challan = DeliveryChallan::query()->findOrFail($challan->id);
            $courier = $this->assertShippable($challan, (int) $data['courier_id']);
            $this->settleUnsure($challan, $notThere);
            [$bill, $cod] = $this->cod($challan, $data['cod_invoice_id'] ?? null);
            $tries = ChallanParcel::query()->where('delivery_challan_id', $challan->id)->count();

            $parcel = ChallanParcel::query()->forceCreate([
                'company_id' => $challan->company_id,
                'delivery_challan_id' => $challan->id,
                'cod_invoice_id' => $bill?->id,
                'courier_id' => $courier['id'],
                'courier' => $courier['courier'],
                'our_ref' => $challan->document_no.($tries > 0 ? '-'.($tries + 1) : ''),
                'status' => ChallanParcel::SENDING,
                'ship_name' => $data['parcel_name'],
                'ship_phone' => $data['parcel_phone'],
                'ship_address' => $data['parcel_address'],
                'cod_amount' => $cod,
                'weight_grams' => max(1, (int) $data['weight_grams']),
                'created_by' => auth()->id(),
            ]);

            // ⓘ কুরিয়ারের সাথে কথা লেনদেনের বাইরে — ধীর নেটওয়ার্ক সারি আটকে রাখে না
            try {
                $booked = $this->couriers->book($courier['id'], [
                    'invoice' => $parcel->our_ref,
                    'name' => $parcel->ship_name,
                    'phone' => $parcel->ship_phone,
                    'address' => (string) $data['parcel_address'],
                    'cod' => $cod,
                    'weight_grams' => max(1, (int) $data['weight_grams']),
                    'note' => $data['parcel_note'] ?? null,
                    'items' => $challan->lines()->count(),
                ], $data['zone_id'] ?? null);
            } catch (ValidationException $e) {
                // ⓘ কুরিয়ারের পরিষ্কার "না" — পার্সেল হয়নি
                $parcel->update(['status' => ChallanParcel::FAILED, 'said' => mb_substr((string) collect($e->errors())->flatten()->first(), 0, 191)]);

                throw $e;
            }

            if ($booked['unsure']) {
                throw ValidationException::withMessages(['courier_id' => __('sales::parcel.refuse.unsure', ['no' => $parcel->our_ref])]);
            }

            $parcel->update(['status' => ChallanParcel::BOOKED, 'consignment_id' => $booked['consignment'], 'tracking_code' => $booked['tracking'], 'courier_fee' => $booked['fee']]);

            return $parcel;
        } finally {
            $lock->release();
        }
    }

    /** উত্তর হারানো বুকিং পোর্টালে পাওয়া গেছে — কর্মী তার নম্বর লেখেন */
    public function recordNumber(ChallanParcel $parcel, string $number): ChallanParcel
    {
        return DB::transaction(function () use ($parcel, $number): ChallanParcel {
            $row = ChallanParcel::query()->lockForUpdate()->findOrFail($parcel->id);

            if ($row->status !== ChallanParcel::SENDING) {
                throw ValidationException::withMessages(['tracking' => __('sales::parcel.refuse.not_waiting')]);
            }

            if (ChallanParcel::query()->where('courier_id', $row->courier_id)->where('consignment_id', $number)->exists()) {
                throw ValidationException::withMessages(['tracking' => __('sales::parcel.refuse.number_used')]);
            }

            $row->update(['status' => ChallanParcel::BOOKED, 'consignment_id' => $number, 'tracking_code' => $number]);

            return $row;
        });
    }

    public function cancel(ChallanParcel $parcel): ChallanParcel
    {
        if ($parcel->status !== ChallanParcel::BOOKED) {
            throw ValidationException::withMessages(['courier_id' => __('sales::parcel.refuse.already_moving')]);
        }

        if (! $this->couriers->askToCancel($parcel->courier_id, (string) $parcel->consignment_id, $parcel->tracking_code)) {
            throw ValidationException::withMessages(['courier_id' => __('sales::parcel.refuse.cancel_in_portal')]);
        }

        return $this->apply($parcel, ['status' => ChallanParcel::CANCELLED, 'said' => null, 'fee' => null]);
    }

    /** কুরিয়ারের সার্ভারে ধাপ জিজ্ঞেস — কর্মীর "দেখুন", webhook আর রোজকার কাজ সবই এখানে */
    public function refresh(ChallanParcel $parcel): ChallanParcel
    {
        if (! $parcel->isMoving()) {
            return $parcel;
        }

        try {
            $told = $this->couriers->track($parcel->courier_id, (string) $parcel->consignment_id, $parcel->tracking_code);
        } catch (Throwable $e) {
            report($e);
            $told = ['status' => null, 'said' => null, 'fee' => null];
        }

        return $this->apply($parcel, $told);
    }

    public function heard(int $courierId, string $consignment): ?ChallanParcel
    {
        $parcel = ChallanParcel::query()->where('courier_id', $courierId)->where('consignment_id', $consignment)->first();

        return $parcel === null ? null : $this->refresh($parcel);
    }

    /** @return array{0: int, 1: int} কয়টা জিজ্ঞেস, কয়টার ধাপ বদলাল */
    public function refreshDue(int $limit = 150): array
    {
        $rows = ChallanParcel::query()->whereIn('status', ChallanParcel::MOVING)->where('created_at', '>', now()->subDays(self::ASK_DAYS))
            ->whereRaw('COALESCE(checked_at, created_at) <= ?', [now()->subHours(self::ASK_EVERY_HOURS)])
            ->orderByRaw('COALESCE(checked_at, created_at)')->limit($limit)->get();
        $moved = 0;

        foreach ($rows as $row) {
            $moved += $this->refresh($row)->status !== $row->status ? 1 : 0;
        }

        // ⓘ টাকা উঠেছে অথচ তখন খাতা নেয়নি — কারণ সারলে নিজেই ওঠে
        ChallanParcel::query()->where('collected', '>', 0)->whereNull('cod_voucher_id')->orderBy('id')->limit($limit)->get()
            ->each(fn (ChallanParcel $row) => $this->bookCod($row));

        return [$rows->count(), $moved];
    }

    /** আংশিক পৌঁছানো — কুরিয়ার কত তুলেছে কর্মী লেখেন, একবারই, COD-এর বেশি নয় */
    public function recordCollected(ChallanParcel $parcel, string $amount): ChallanParcel
    {
        $fresh = DB::transaction(function () use ($parcel, $amount): ChallanParcel {
            $row = ChallanParcel::query()->lockForUpdate()->findOrFail($parcel->id);

            if ($row->status !== ChallanParcel::PARTIAL || bccomp($row->collected, '0', 4) > 0) {
                throw ValidationException::withMessages(['collected' => __('sales::parcel.refuse.not_partial')]);
            }

            if (bccomp($amount, '0', 4) <= 0 || bccomp($amount, $row->cod_amount, 4) > 0) {
                throw ValidationException::withMessages(['collected' => __('sales::parcel.refuse.collected_range', ['max' => $row->cod_amount])]);
            }

            $row->update(['collected' => $amount]);

            return $row;
        });
        $this->bookCod($fresh);

        return $fresh->fresh() ?? $fresh;
    }

    /** ⛔ কুরিয়ারের হাতে মাল রেখে চালান বাতিল নয় — আগে পার্সেল বাতিল বা ফেরত */
    public function assertNothingOut(DeliveryChallan $challan): void
    {
        $out = ChallanParcel::query()->where('delivery_challan_id', $challan->id)
            ->whereIn('status', [ChallanParcel::SENDING, ...ChallanParcel::MOVING])->value('our_ref');

        if ($out !== null) {
            throw ValidationException::withMessages(['status' => __('sales::parcel.refuse.challan_is_out', ['no' => $out])]);
        }
    }

    /** @param array{status: ?string, said: ?string, fee: ?string} $told */
    private function apply(ChallanParcel $parcel, array $told): ChallanParcel
    {
        [$row, $changed] = DB::transaction(function () use ($parcel, $told): array {
            $row = ChallanParcel::query()->lockForUpdate()->findOrFail($parcel->id);
            $next = $told['status'];
            $row->checked_at = now();
            $row->courier_fee = $told['fee'] ?? $row->courier_fee;
            $changed = $next !== null && $next !== $row->status && $row->isMoving() && in_array($next, ChallanParcel::STEPS, true);

            if ($changed) {
                $row->status = (string) $next;
                $row->said = $told['said'] === null ? null : mb_substr($told['said'], 0, 191);
                $row->delivered_at = in_array($next, [ChallanParcel::DELIVERED, ChallanParcel::PARTIAL], true) ? now() : null;
                // ⓘ পুরো পৌঁছালে COD-এর পুরো অঙ্ক উঠেছে; আংশিকে কর্মী লেখেন
                $row->collected = $next === ChallanParcel::DELIVERED ? $row->cod_amount : $row->collected;
            }

            $row->save();

            return [$row, $changed];
        });

        if ($changed) {
            $this->bookCod($row);
            $this->tellTheStage($row);
        }

        return $row->fresh() ?? $row;
    }

    /** COD-এর রসিদ, একবারই; ব্যর্থ হলে কারণ পার্সেলে থাকে আর পরের রোজকার কাজে আবার চেষ্টা */
    public function bookCod(ChallanParcel $parcel): void
    {
        if ($parcel->cod_voucher_id !== null || bccomp($parcel->collected, '0', 4) <= 0 || ! $this->booksAreOn()) {
            return;
        }

        try {
            DB::transaction(function () use ($parcel): void {
                $row = ChallanParcel::query()->lockForUpdate()->findOrFail($parcel->id);

                if ($row->cod_voucher_id !== null) {
                    return;
                }

                $money = $this->couriers->moneyAccount($row->courier_id);

                if ($money === null) {
                    throw ValidationException::withMessages(['courier_id' => __('sales::parcel.refuse.no_money_account')]);
                }

                // ⓘ খাতটা কুরিয়ার-ইঞ্জিন আগেই যাচাই করেছে ([[ParcelCouriers::moneyAccount()]])
                $invoice = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', $row->company_id)->lockForUpdate()->findOrFail($row->cod_invoice_id);
                // ⓘ পথে থাকতে বিল অন্যভাবে শোধ হলে তোলা টাকা গ্রাহকের অগ্রিম
                $fits = in_array($invoice->status, DocumentStatus::POSTED, true) && bccomp($invoice->dueAmount(), $row->collected, 2) >= 0;

                $voucher = $this->books->receipt([
                    'trx_date' => ($row->delivered_at ?? now())->toDateString(),
                    'branch_id' => $invoice->branch_id,
                    'party_type' => 'customer',
                    'party_id' => $invoice->customer_id,
                    'instrument' => $money['instrument'],
                    'instrument_no' => $row->consignment_id,
                ] + ($fits ? ['against_type' => SalesInvoice::drillSourceType(), 'against_id' => $invoice->id] : []),
                    $money['account_id'], $row->collected,
                    __('sales::parcel.narration', ['no' => $invoice->document_no, 'courier' => $row->courier, 'ref' => $row->consignment_id]));

                $row->update(['cod_voucher_id' => $voucher->getKey(), 'books_note' => null]);
            });
        } catch (Throwable $e) {
            report($e);
            ChallanParcel::query()->whereKey($parcel->id)->update(['books_note' => mb_substr('books: '.$e->getMessage(), 0, 255)]);
        }
    }

    /** ⓘ কুরিয়ার পৌঁছে দিলে ডেলিভারির ধাপও বলে — কেবল যেখানে হাতে বসানো যেত; না গেলে পার্সেলের খবরই থাকে */
    private function tellTheStage(ChallanParcel $parcel): void
    {
        if ($parcel->status !== ChallanParcel::DELIVERED) {
            return;
        }

        try {
            $challan = DeliveryChallan::query()->withoutGlobalScopes()->where('company_id', $parcel->company_id)->findOrFail($parcel->delivery_challan_id);
            $stages = app(DeliveryStageService::class);

            if (in_array(DeliveryStage::DELIVERED, $stages->manualChoices($challan), true)) {
                $stages->move($challan, DeliveryStage::DELIVERED, ['receiver_name' => $parcel->ship_name, 'receiver_phone' => $parcel->ship_phone,
                    'note' => __('sales::parcel.stage_note', ['courier' => $parcel->courier, 'no' => $parcel->consignment_id])]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array{id: int, courier: string, name: string, cancels: bool} */
    private function assertShippable(DeliveryChallan $challan, int $courierId): array
    {
        $courier = $this->isOn() ? collect($this->couriers->choices())->firstWhere('id', $courierId) : null;
        $why = match (true) {
            $courier === null => 'off',
            $challan->status !== DocumentStatus::CONFIRMED => 'not_confirmed',
            $challan->sales_order_id !== null && $this->couriers->shipsOrderItself((int) $challan->sales_order_id) => 'online_order',
            $this->busy($challan) => 'already_booked',
            default => null,
        };

        if ($courier === null || $why !== null) {
            throw ValidationException::withMessages(['courier_id' => __('sales::parcel.refuse.'.$why)]);
        }

        return $courier;
    }

    /** ⓘ উত্তর-না-আসা সারি এখানে নয় — ওটা মেলানোর পথ ফর্মেই ([[settleUnsure()]]) */
    private function busy(DeliveryChallan $challan): bool
    {
        return ChallanParcel::query()->where('delivery_challan_id', $challan->id)
            ->whereNotIn('status', [ChallanParcel::SENDING, ...ChallanParcel::SEND_AGAIN])->exists();
    }

    private function settleUnsure(DeliveryChallan $challan, bool $notThere): void
    {
        foreach (ChallanParcel::query()->where('delivery_challan_id', $challan->id)->where('status', ChallanParcel::SENDING)->get() as $row) {
            $there = $this->couriers->has($row->courier_id, $row->our_ref);

            // ⛔ কুরিয়ার "আছে" বললে কর্মীর কথাতেও আবার পাঠানো নয়
            if ($there === true || ($there === null && ! $notThere)) {
                throw ValidationException::withMessages(['courier_id' => __('sales::parcel.refuse.'.($there === true ? 'already_there' : 'look_first'), ['no' => $row->our_ref])]);
            }

            $row->update(['status' => ChallanParcel::FAILED, 'said' => null]);
        }
    }

    /** @return array{0: ?SalesInvoice, 1: string} */
    private function cod(DeliveryChallan $challan, ?int $invoiceId): array
    {
        if ($invoiceId === null) {
            return [null, '0'];
        }

        $bill = $this->billsToCollect($challan)->firstWhere('id', $invoiceId);

        if (! $bill instanceof SalesInvoice) {
            throw ValidationException::withMessages(['cod_invoice_id' => __('sales::parcel.refuse.no_such_due')]);
        }

        return [$bill, $this->links->payable($bill)];
    }

    /** এই বিলের টাকা আরেক পার্সেল তুলতে গেছে — দুবার চাওয়া নয় */
    private function billIsOut(SalesInvoice $invoice, DeliveryChallan $challan): bool
    {
        return ChallanParcel::query()->where('cod_invoice_id', $invoice->id)
            ->where(fn ($q) => $q->whereIn('status', ChallanParcel::MOVING)
                // ⓘ অন্য চালানের উত্তর-না-আসা পার্সেলও হয়তো পথে; এই চালানেরটা বুকিংয়ের আগেই মেলানো হয়
                ->orWhere(fn ($w) => $w->where('status', ChallanParcel::SENDING)->where('delivery_challan_id', '!=', $challan->id))
                ->orWhere(fn ($w) => $w->where('collected', '>', 0)->whereNull('cod_voucher_id')))->exists();
    }

    private function booksAreOn(): bool
    {
        $module = $this->modules->get('accounts');

        return $module !== null && $this->switches->moduleIsOn($this->settings, $module) && $this->books->isAvailable();
    }
}
