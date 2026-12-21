<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সেবা শেষে বিল (বিউটি B0, নমুনা ট্যাব ৫) — ফর্ম পড়ে [[BeautyCheckout]]-কে দেয়; বিল কাউন্টারে ধরে রাখা থাকে।
 * ⓘ সেবার ঘরে কেবল সেবা-পণ্য; খুচরা পণ্য কোড বা বারকোডে (দোকানে হাজার পণ্য, তালিকা নয়)।
 */
final class CheckoutController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function create(Request $request, QueueTicket $ticket): View
    {
        return view('beauty::foh.checkout.form', [
            'menu' => $this->menu->forUser($request->user()),
            'ticket' => $ticket,
            'booking' => null,
            // ⭐ ওয়াক-ইন অতিথি কোনো প্রতিষ্ঠানের কর্মী — বিলটা প্রতিষ্ঠানের নামে যেতে পারে (পরিকল্পনা ৫৭)
            'corporate' => app(\App\Modules\Beauty\Customers\CorporateAccounts::class)->memberOf($ticket->customer_id === null ? null : (int) $ticket->customer_id),
            // ⭐ হোটেলের স্পা — শাখায় PMS চালু থাকলে "রুমে চার্জ" (পরিকল্পনার সারি 95)
            'roomLink' => app(\App\Modules\Beauty\Pms\RoomCharges::class)->forBranch((int) $ticket->branch_id),
            ...$this->lists(),
        ]);
    }

    /** ⭐ বুকিং থেকে বিল — সেবার লাইন বুকিং থেকেই আসে, এখানে কেবল বাড়তি পণ্য আর টিপ */
    public function createBooking(Request $request, \App\Modules\Beauty\Models\Appointment $appointment): View
    {
        // ⛔ বুকিংয়ে শাখার scope নেই — অন্য শাখার বুকিং (প্রিপেইডের হিসাবসহ) ৪০৪ (Tab3-এর review)
        \App\Modules\Beauty\Support\BranchWall::guard($request->user(), $appointment->branch_id);
        return view('beauty::foh.checkout.form', [
            'menu' => $this->menu->forUser($request->user()),
            'ticket' => null,
            'booking' => $appointment,
            // ⓘ দলের বুকিং: কেবল বিল-না-হওয়া লাইন, অতিথির নামসহ; অতিথি বাছলে কেবল তাঁর বিল ([[BeautyCheckout::billBooking()]])
            'bookingLines' => \App\Modules\Beauty\Models\AppointmentLine::query()->where('appointment_id', $appointment->id)->whereNull('sales_invoice_id')->orderBy('starts_at')->orderBy('id')->get()
                ->map(fn ($l) => ['id' => (int) $l->id, 'public_id' => (string) $l->public_id, 'shares' => $l->shares(), 'service' => self::serviceName(\App\Modules\Beauty\Models\Service::query()->find($l->service_id)), 'price' => (string) $l->price,
                    'guest' => $l->guest_name !== null ? (string) $l->guest_name : null, 'prepaid' => $this->prepaidFor($appointment, $l)])->all(),
            'records' => \App\Modules\Beauty\VisitRecord\BeautyVisitRecordStore::forLines(
                \App\Modules\Beauty\Models\AppointmentLine::query()->where('appointment_id', $appointment->id)->whereNull('sales_invoice_id')->pluck('id')->map(fn ($id) => (int) $id)->all(),
                $appointment->customer_id !== null ? (int) $appointment->customer_id : null,
                // ⓘ মুখের চার্ট স্বাস্থ্যের তথ্য — ডেস্কে কেবল চার্টের চাবিধারী দেখেন (সারি 97)
                (bool) $request->user()?->can('beauty.clinical.chart')),
            'guests' => \App\Modules\Beauty\Models\AppointmentLine::query()->where('appointment_id', $appointment->id)->whereNull('sales_invoice_id')
                ->whereNotNull('guest_name')->orderBy('id')->pluck('guest_name')->unique()->values()->all(),
            'pros' => \App\Modules\Beauty\Models\Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all(),
            'balances' => $appointment->customer_id === null ? null : app(\App\Core\Engines\Prepaid\PrepaidEngine::class)->balances((int) $appointment->customer_id),
            // ⭐ প্যাকেজে পণ্য বাকি থাকলে পণ্যের লাইনে "প্যাকেজ থেকে" ([[BeautyCheckout::productPrepaid()]])
            'productPrepaid' => $this->productPackages($appointment),
            // ⚠️ এই বুকিংয়ের নিশ্চিত বিলে আটকে থাকা প্যাকেজ কাটা বা টিপ — "আবার চালাও"
            'stuck' => app(BeautyCheckout::class)->stuck(null, (int) $appointment->id),
            // ⭐ অতিথি কোনো প্রতিষ্ঠানের কর্মী — বিলটা প্রতিষ্ঠানের নামে যেতে পারে (পরিকল্পনা ৫৭)
            'corporate' => app(\App\Modules\Beauty\Customers\CorporateAccounts::class)->memberOf($appointment->customer_id === null ? null : (int) $appointment->customer_id),
            'roomLink' => app(\App\Modules\Beauty\Pms\RoomCharges::class)->forBranch((int) $appointment->branch_id),
            ...$this->lists(),
        ]);
    }

    public function storeBooking(Request $request, \App\Modules\Beauty\Models\Appointment $appointment, BeautyCheckout $checkout): RedirectResponse
    {
        \App\Modules\Beauty\Support\BranchWall::guard($request->user(), $appointment->branch_id);
        [$data, $products] = $this->read($request, (int) $appointment->branch_id);
        if ($products instanceof RedirectResponse) {
            return $products;
        }
        $prepaid = $request->validate(['prepaid' => ['array', 'max:12'], 'prepaid.*' => ['nullable', 'string', 'regex:/^(package|wallet):\d+$/']])['prepaid'] ?? [];
        $guest = $request->validate(['guest' => ['nullable', 'string', 'max:80']])['guest'] ?? null;
        $toCompany = (bool) ($request->validate(['to_company' => ['nullable', 'boolean']])['to_company'] ?? false);
        $made = $checkout->billBooking((int) $appointment->id, (int) $data['warehouse_id'], $products, array_values($data['tips'] ?? []),
            isset($data['money_account_id']) ? (int) $data['money_account_id'] : null, array_filter($prepaid, fn ($v) => filled($v)), filled($guest) ? (string) $guest : null, $toCompany, $this->room($request));

        // ⓘ দলের বাকি অতিথিরা এখনো বিলের বাইরে — একই পাতায় ফেরা, পরের জনের বিল
        if (! ($made['done'] ?? true)) {
            return redirect()->route('beauty.checkout.booking', $appointment->public_id)->with('status', __('beauty::foh.group.billed_part', ['no' => $made['invoice']->document_no, 'guest' => (string) $guest]))
                ->with('beauty_receipt', route('beauty.checkout.receipt', $made['invoice']->id));
        }

        return redirect()->route('beauty.today')->with('status', __('beauty::foh.checkout.billed', ['no' => $made['invoice']->document_no]))
            ->with('beauty_receipt', route('beauty.checkout.receipt', $made['invoice']->id));
    }

    /**
     * ⭐ এক সেবায় দুই-তিন কর্মী (যেমন রং: একজন মূল, একজন সহকারী) — ভাগ শতাংশে, যোগফল ঠিক ১০০; কমিশন এখান থেকেই ভাগ হয়।
     * ⛔ বিল হয়ে যাওয়া লাইনে আর বদল নয় — কমিশন তখন লেখা হয়ে গেছে।
     */
    public function saveShares(Request $request, \App\Modules\Beauty\Models\Appointment $appointment, \App\Modules\Beauty\Models\AppointmentLine $line): RedirectResponse
    {
        \App\Modules\Beauty\Support\BranchWall::guard($request->user(), $appointment->branch_id);
        abort_unless((int) $line->appointment_id === (int) $appointment->id && $line->sales_invoice_id === null, 404);

        $data = $request->validate([
            'share' => ['required', 'array', 'max:3'],
            'share.*.professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', \App\Core\Support\CompanyContext::id())->where('active', true)],
            'share.*.percent' => ['nullable', 'required_with:share.*.professional_id', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
        ]);

        $shares = [];
        foreach ($data['share'] as $i => $row) {
            if (filled($row['professional_id'] ?? null)) {
                $shares[] = ['professional_id' => (int) $row['professional_id'], 'share_percent' => (string) $row['percent'], 'role' => $i === 0 ? 'main' : 'assistant'];
            }
        }

        try {
            $line->setShares($shares);
        } catch (\InvalidArgumentException) {
            return back()->withErrors(['share_'.$line->public_id => __('beauty::foh.shares.bad')]);
        }

        return back()->with('status', __('beauty::foh.shares.saved'));
    }

    /**
     * এই সেবায় যে আগাম চলে — নিজের বা পরিবারের প্যাকেজ (এই সেবা বাকি আছে) আর ওয়ালেট (জের দামের সমান বা বেশি); চূড়ান্ত দেয়াল ইঞ্জিনে।
     *
     * @return array<string, string> "kind:id" => লেবেল
     */
    private function prepaidFor(\App\Modules\Beauty\Models\Appointment $booking, \App\Modules\Beauty\Models\AppointmentLine $line): array
    {
        if ($booking->customer_id === null) {
            return [];
        }
        $store = app(\App\Core\Engines\Prepaid\Contracts\PrepaidStore::class);
        $out = [];
        foreach ($store->holdingsFor((int) $booking->customer_id) as $h) {
            $fits = match ($h->kind) {
                \App\Core\Engines\Prepaid\Holding::PACKAGE => $h->unitsLeft > 0 && $store->covers($h, (int) $line->service_id),
                \App\Core\Engines\Prepaid\Holding::WALLET => bccomp($h->left(), (string) $line->price, 4) >= 0,
                default => false,
            };
            if ($fits && ! $h->expiredOn(\Carbon\CarbonImmutable::today())) {
                $out[$h->kind.':'.$h->id] = __('beauty::guest.kind.'.$h->kind).' · '.($h->label ?? '#'.$h->id).' · '.\App\Core\Support\Money::format($h->left());
            }
        }

        return $out;
    }

    /**
     * অতিথির (বা পরিবারের) চালু প্যাকেজ যাতে কোনো পণ্য-সারি বাকি — লেবেলে বাকি পণ্যগুলো; কোন পণ্য চলে তার চূড়ান্ত দেয়াল ইঞ্জিনে।
     *
     * @return array<string, string> "package:id" => লেবেল
     */
    private function productPackages(\App\Modules\Beauty\Models\Appointment $booking): array
    {
        if ($booking->customer_id === null) {
            return [];
        }
        $out = [];
        foreach (app(\App\Core\Engines\Prepaid\Contracts\PrepaidStore::class)->holdingsFor((int) $booking->customer_id) as $h) {
            if ($h->kind !== \App\Core\Engines\Prepaid\Holding::PACKAGE || $h->unitsLeft <= 0 || $h->expiredOn(\Carbon\CarbonImmutable::today())) {
                continue;
            }
            $left = [];
            foreach ((array) \App\Modules\Beauty\Models\Package::query()->whereKey($h->id)->first()?->lines as $key => $n) {
                if (str_starts_with((string) $key, 'p') && (int) $n > 0) {
                    $left[] = (string) Product::query()->find((int) substr((string) $key, 1))?->name().' ×'.(int) $n;
                }
            }
            if ($left !== []) {
                $out['package:'.$h->id] = ($h->label ?? '#'.$h->id).' · '.implode(', ', $left);
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function lists(): array
    {
        return [
            'services' => Product::query()->active()->where('is_service', true)->orderBy('name_en')->get()
                ->mapWithKeys(fn (Product $p) => [$p->id => $p->name().' · ৳'.\App\Core\Support\Money::format((string) $p->sale_price)])->all(),
            'professionals' => \App\Modules\Beauty\Models\Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all(),
            'warehouses' => Warehouse::query()->orderByDesc('is_default')->orderBy('name_en')->get()->mapWithKeys(fn (Warehouse $w) => [$w->id => (string) $w->drillLabel()])->all(), // ⓘ গুদামে `name` ঘর নেই (ডেমোতে 500)
            'accounts' => app(VoucherService::class)->moneyAccounts()->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name()])->all(),
        ];
    }

    /**
     * ⭐ "আবার চালাও" — নিশ্চিত বিলে আটকে থাকা প্যাকেজ কাটা আর টিপের ভাউচার ([[BeautyCheckout::retry()]]; চাবির কারণে দুবার নয়)।
     * ⛔ কেবল নিজের কোম্পানির, দেখা শাখার, আর যে বিলে সত্যিই কিছু আটকে আছে — নইলে 404।
     */
    public function settleAgain(Request $request, int $invoice, BeautyCheckout $checkout): RedirectResponse
    {
        $bill = \App\Modules\Sales\Models\SalesInvoice::query()->withoutGlobalScopes()->where('company_id', \App\Core\Support\CompanyContext::id())
            ->whereNull('deleted_at')->find($invoice);
        abort_if($bill === null, 404);
        \App\Modules\Beauty\Support\BranchWall::guard($request->user(), $bill->branch_id);
        $stuck = \App\Modules\Beauty\Models\AppointmentLine::query()->where('sales_invoice_id', $bill->id)->whereNotNull('settle_failed_reason')->exists()
            || \App\Modules\Beauty\Models\BillLine::query()->where('sales_invoice_id', $bill->id)->whereNotNull('settle_failed_reason')->exists()
            || \App\Modules\Beauty\Models\Tip::unposted()->where('sales_invoice_id', $bill->id)->whereNull('voucher_id')->whereNotNull('post_failed_reason')->exists();
        abort_unless($stuck, 404);

        $out = $checkout->retry((int) $bill->id);

        return back()->with($out['failed'] > 0 ? 'settle_error' : 'status', $out['failed'] > 0
            ? __('beauty::foh.settle.still_stuck', ['no' => $bill->document_no])
            : __('beauty::foh.settle.done', ['no' => $bill->document_no]));
    }

    public function store(Request $request, QueueTicket $ticket, BeautyCheckout $checkout): RedirectResponse
    {
        [$data, $products] = $this->read($request, (int) $ticket->branch_id);
        if ($products instanceof RedirectResponse) {
            return $products;
        }
        $toCompany = (bool) ($request->validate(['to_company' => ['nullable', 'boolean']])['to_company'] ?? false);
        $made = $checkout->bill($ticket, (int) $data['warehouse_id'], array_values($data['services'] ?? []), $products,
            array_values($data['tips'] ?? []), isset($data['money_account_id']) ? (int) $data['money_account_id'] : null, toCompany: $toCompany, room: $this->room($request));

        return redirect()->route('beauty.queue.index')->with('status', __('beauty::foh.checkout.billed', ['no' => $made['invoice']->document_no]))
            ->with('beauty_receipt', route('beauty.checkout.receipt', $made['invoice']->id));
    }

    /**
     * ⭐ "রুমে চার্জ" টিক দেওয়া থাকলে রুম আর অতিথির নাম ([[\App\Modules\Beauty\Pms\RoomCharges::prepare()]]; সারি 95)
     *
     * @return array{room_no: string, guest_name: string}|null
     */
    private function room(Request $request): ?array
    {
        $data = $request->validate([
            'room_charge' => ['nullable', 'boolean'],
            'room_no' => ['nullable', 'required_if_accepted:room_charge', 'string', 'max:20'],
            'guest_name' => ['nullable', 'required_if_accepted:room_charge', 'string', 'max:120'],
        ]);

        return (bool) ($data['room_charge'] ?? false) ? ['room_no' => (string) $data['room_no'], 'guest_name' => (string) $data['guest_name']] : null;
    }

    /**
     * ফর্ম পড়া — খুচরা পণ্য কোড বা বারকোডে; না মিললে ফর্মে ফেরত।
     *
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>|RedirectResponse}
     */
    private function read(Request $request, int $branchId): array
    {
        $data = $request->validate([
            // ⛔ গুদাম কেবল এই শাখার; হাতে লেখা দর ০ নয় — বিনা দামে দিতে চাইলে ছাড়ের পথ (Tab3-এর review, ১৯ ডিসেম্বর)
            'warehouse_id' => ['required', 'integer', Rule::in(Warehouse::query()->where('branch_id', $branchId)->pluck('id')->all())],
            'services' => ['array', 'max:12'],
            'services.*.product_id' => ['nullable', 'integer'],
            'services.*.rate' => ['nullable', 'numeric', 'gt:0'],
            'services.*.by' => ['nullable', 'string', 'max:60'],
            'services.*.professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', \App\Core\Support\CompanyContext::id())],
            'products' => ['array', 'max:12'],
            'products.*.code' => ['nullable', 'string', 'max:64'],
            'products.*.qty' => ['nullable', 'numeric', 'gt:0'],
            'products.*.rate' => ['nullable', 'numeric', 'gt:0'],
            'products.*.by' => ['nullable', 'string', 'max:60'],
            'products.*.professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', \App\Core\Support\CompanyContext::id())],
            'products.*.prepaid' => ['nullable', 'string', 'regex:/^package:\d+$/'],
            'tips' => ['array', 'max:6'],
            'tips.*.name' => ['nullable', 'string', 'max:80'],
            'tips.*.professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', \App\Core\Support\CompanyContext::id())],
            'tips.*.amount' => ['nullable', 'numeric', 'min:0'],
            'money_account_id' => ['nullable', 'integer'],
        ]);

        // ⓘ কোড বা বারকোড → পণ্য; না মিললে ফর্মেই থামে
        $products = [];
        foreach ($data['products'] ?? [] as $i => $row) {
            $code = trim((string) ($row['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $product = Product::query()->where(fn ($q) => $q->where('code', $code)->orWhere('barcode', $code))->first();
            if ($product === null) {
                return [$data, back()->withInput()->withErrors(["products.$i.code" => __('beauty::foh.checkout.no_product')])];
            }
            $products[] = ['product_id' => $product->id, 'qty' => $row['qty'] ?? null, 'rate' => $row['rate'] ?? null, 'by' => $row['by'] ?? null, 'professional_id' => $row['professional_id'] ?? null,
                'prepaid' => $row['prepaid'] ?? null];
        }

        return [$data, $products];
    }

    /** the service's name in the reader's language - the bill page showed "Blow-dry" on a Bengali screen (demo walk, 19 Dec 2026) */
    private static function serviceName(?\App\Modules\Beauty\Models\Service $service): string
    {
        if ($service === null) {
            return '';
        }

        return (string) (app()->getLocale() === 'bn' && filled($service->name_bn) ? $service->name_bn : $service->name_en);
    }
}
