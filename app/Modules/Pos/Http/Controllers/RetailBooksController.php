<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Core\Support\PhoneInput;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Models\AuditTrail;
use App\Models\PartyMessage;
use App\Models\User;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Services\StockFacts;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\CounterEmi;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\InvoiceExtra;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\ShiftMovement;
use App\Modules\Sales\Services\CounterVat;
use App\Modules\Sales\Support\SalesOrderStatus;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * ⭐ রিটেইলের খাতা-দেখার পাতা — মেনুর "শীঘ্রই" সারিগুলোর প্রথম দল (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই লেখা যেগুলো, করে ফেলো")।
 *
 * ⓘ সব পাতা কেবল পড়ে — বিক্রি, শিফট, ড্রয়ার আর মজুদের যে সারি আগে থেকেই খাতায় আছে। নতুন কিছু লেখে না, তাই হিসাবের নিয়ম
 *   বদলায় না। এক ছাঁচ ([[pos::book]]): শিরোনাম, ছোট কথা, তারিখের ছাঁকনি, ঘর আর সারি।
 * ⓘ নজরদারির পাতা (বাতিল, ক্যাশের গরমিল, ক্যাশিয়ার) সেটিং-এর চাবিতে — ক্যাশিয়ার নিজের গরমিল নিজে দেখবেন না।
 */
final class RetailBooksController
{
    private const LIMIT = 300;

    public function __construct(private readonly MenuBuilder $menu) {}

    /** বিক্রির রসিদ — পাকা বিল, নতুনটা আগে; রসিদ আবার ছাপা যায় */
    public function receipts(Request $request): View
    {
        $paper = (string) app(SettingsService::class)->get('pos.receipt.paper', PaperSize::THERMAL_80);
        [$from, $to] = $this->range($request);
        // ⭐ খুচরা/পাইকারি — বিক্রির ধরনের রিপোর্টের অঙ্ক থেকে আসে ([[SaleKindReports]]); দাগ না থাকা বিল খুচরা
        $kind = in_array($request->query('kind'), ['retail', InvoiceExtra::WHOLESALE], true) ? PhoneInput::text($request, 'kind') : null;
        $wholesale = fn ($q) => $q->select(DB::raw(1))->from('sal_invoice_extras as e')
            ->whereColumn('e.invoice_id', 'sal_invoices.id')->where('e.sale_kind', InvoiceExtra::WHOLESALE);
        $rows = SalesInvoice::query()->with('customer')->whereIn('status', DocumentStatus::POSTED)
            ->whereBetween('trx_date', [$from, $to])
            ->when($kind === InvoiceExtra::WHOLESALE, fn ($q) => $q->whereExists($wholesale))
            ->when($kind === 'retail', fn ($q) => $q->whereNotExists($wholesale))
            ->latest('id')->tap($this->bar('trx_date', 'total', ['document_no', 'customer']))->limit(self::LIMIT)->get()
            ->map(fn (SalesInvoice $i) => [
                ['text' => $i->document_no, 'href' => route('sales.invoice.show', $i)],
                $i->trx_date?->format('d-m-Y'),
                $i->customer?->name(),
                ['text' => $this->money($i->total), 'num' => true],
                // ⓘ কাউন্টারের নিজের রসিদের কাগজে (৮০mm ডিফল্ট) — A4 নয়
                ['text' => __('pos::books.print'), 'href' => route('sales.print.invoice', ['invoice' => $i->id, 'paper' => $paper]), 'blank' => true],
            ]);

        return $this->page($request, 'receipts', ['no', 'date', 'customer', 'total', ''], $rows, $from, $to);
    }

    /**
     * ⭐ ই-রসিদ — কোন বিল গ্রাহককে WhatsApp/SMS-এ পাঠানো হয়েছে, কোনটা হয়নি (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই" সারিগুলো শেষ করো)।
     * ⓘ পাঠানো হয় বিলের পাতার পুরনো পথেই — গোপন লিংক, ৩০ দিনে নিজে মরে ([[PaperShareController]]); এখানে কেবল খাতা আর "পাঠান"।
     */
    public function eReceipts(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $bills = SalesInvoice::query()->with('customer')->whereIn('status', DocumentStatus::POSTED)
            ->whereBetween('trx_date', [$from, $to])->latest('id')->tap($this->bar('trx_date', 'total', ['document_no', 'customer']))->limit(self::LIMIT)->get();
        $sent = PartyMessage::query()->where('document_type', 'sales_invoice')->whereIn('document_id', $bills->pluck('id'))
            ->orderBy('id')->get(['document_id', 'channel', 'status', 'phone', 'created_at'])->groupBy('document_id');
        $rows = $bills->map(function (SalesInvoice $i) use ($sent) {
            $last = $sent->get($i->id)?->last();
            $phone = (string) ($i->customer?->phone ?? '');

            return [
                ['text' => $i->document_no, 'href' => route('sales.invoice.show', $i)],
                $i->trx_date?->format('d-m-Y'),
                $i->customer?->name(),
                $phone !== '' ? $phone : '—',
                ['text' => $this->money($i->total), 'num' => true],
                $last === null
                    ? ['text' => __('pos::books.ereceipt.not_sent'), 'tone' => 'warn']
                    : ['text' => __('pos::books.ereceipt.state.'.$last->status).' · '.strtoupper((string) $last->channel).' · '.$last->created_at?->format('d-m H:i').($sent->get($i->id)->count() > 1 ? ' (×'.$sent->get($i->id)->count().')' : ''), 'tone' => $last->status === PartyMessage::FAILED ? 'bad' : 'ok'],
                ['text' => __('pos::books.ereceipt.send'), 'href' => route('sales.invoice.show', $i)],
            ];
        });

        return $this->page($request, 'e_receipts', ['no', 'date', 'customer', 'phone', 'total', 'sent', ''], $rows, $from, $to);
    }

    /** ⭐ কিস্তি (EMI) — কাউন্টারে কার্ডের EMI-তে বেচা বিল: কোন ব্যাংক/কার্ড, কত মাস, দোকানের চার্জ (১৮ ডিসেম্বর ২০২৬; [[CounterEmiService]]) */
    public function installments(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $rows = CounterEmi::query()->with(['invoice.customer', 'plan'])
            ->whereHas('invoice', fn ($q) => $q->whereBetween('trx_date', [$from, $to])->whereIn('status', DocumentStatus::POSTED)->whereNull('cancelled_at'))
            ->latest('id')->tap($this->bar(null, 'amount', ['invoice', 'invoice.customer']))->limit(self::LIMIT)->get()
            ->map(fn ($e) => [
                ['text' => $e->invoice?->document_no ?? '—', 'href' => $e->invoice ? route('sales.invoice.show', $e->invoice) : null],
                $e->invoice?->trx_date?->format('d-m-Y'),
                $e->invoice?->customer?->name(),
                PaymentMethod::query()->whereKey($e->payment_method_id)->first()?->name() ?? '—',
                ['text' => (string) $e->months, 'num' => true],
                ['text' => $this->money($e->amount), 'num' => true],
                ['text' => rtrim(rtrim((string) $e->merchant_rate, '0'), '.').'%', 'num' => true],
                ['text' => $this->money($e->charge), 'num' => true, 'tone' => 'muted'],
            ]);

        return $this->page($request, 'installments', ['no', 'date', 'customer', 'card', 'months', 'total', 'rate', 'charge'], $rows, $from, $to,
            ['href' => route('pos.emi_plans'), 'text' => __('pos::books.emi_plans')]);
    }

    /**
     * ⭐ ট্যাক্স-ফ্রি ও কূটনৈতিক বিক্রি (১৮ ডিসেম্বর ২০২৬) — ভ্যাটমুক্ত পাকা বিল, কারণ আর কাগজের নম্বরসহ।
     * ⓘ রাজস্ব কর্মকর্তার "কেন ভ্যাট নেননি" প্রশ্নের উত্তর এক পাতায়; কাগজ ছাড়া কূটনৈতিক/পর্যটক/রপ্তানি লালে।
     */
    public function taxFree(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $paper = CounterVat::REASONS_WITH_PAPER;
        $rows = SalesInvoice::query()->with('customer')
            ->whereNotNull('vat_exempt_reason')->whereNull('cancelled_at')
            ->whereBetween('trx_date', [$from, $to])->latest('id')->tap($this->bar('trx_date', 'total', ['document_no', 'customer', 'vat_exempt_ref']))->limit(self::LIMIT)->get()
            ->map(fn ($i) => [
                ['text' => $i->document_no ?? '—', 'href' => route('sales.invoice.show', $i)],
                $i->trx_date?->format('d-m-Y'),
                $i->customer?->name(),
                __('sales::field.vat_exempt_why.'.$i->vat_exempt_reason),
                ['text' => $i->vat_exempt_ref ?? '—', 'tone' => $i->vat_exempt_ref === null && in_array($i->vat_exempt_reason, $paper, true) ? 'bad' : null],
                ['text' => $this->money($i->total), 'num' => true],
            ]);

        return $this->page($request, 'tax_free', ['no', 'date', 'customer', 'reason', 'paper', 'total'], $rows, $from, $to);
    }

    /** ⭐ লেঅ্যাওয়ে — মাল তুলে রাখা আদেশ, অগ্রিম কিস্তিতে (১৮ ডিসেম্বর ২০২৬; বিক্রয় আদেশেরই এক ধরন, মাল ধরে রাখে) */
    public function layaway(Request $request): View
    {
        return $this->orders($request, SalesOrderStatus::SOURCE_LAYAWAY, 'layaway');
    }

    /** ⭐ প্রি-অর্ডার — মাল আসার আগেই অগ্রিম নিয়ে আদেশ */
    public function preorders(Request $request): View
    {
        return $this->orders($request, SalesOrderStatus::SOURCE_PREORDER, 'preorders');
    }

    private function orders(Request $request, string $source, string $page): View
    {
        [$from, $to] = $this->range($request);
        $orders = SalesOrder::query()->with('customer')->where('source', $source)
            ->whereBetween('trx_date', [$from, $to])->latest('id')->tap($this->bar('trx_date', 'total', ['document_no', 'customer']))->limit(self::LIMIT)->get();
        $rows = $orders->map(function ($o) {
            $owed = $o->customer?->outstanding() ?? '0';
            $advance = bccomp($owed, '0', 4) < 0 ? bcsub('0', $owed, 4) : '0';

            return [
                ['text' => $o->document_no, 'href' => route('sales.order.show', $o)],
                $o->trx_date?->format('d-m-Y'),
                $o->customer?->name(),
                ['text' => $this->money($o->total), 'num' => true],
                ['text' => $this->money($advance), 'num' => true, 'tone' => bccomp($advance, '0', 4) > 0 ? 'ok' : 'muted'],
                SalesOrderStatus::label((string) $o->status),
            ];
        });

        return $this->page($request, $page, ['no', 'date', 'customer', 'total', 'advance', 'status'], $rows, $from, $to,
            ['href' => route('sales.order.create', ['source' => $source]), 'text' => __('pos::books.new_'.$page)]);
    }

    /** রাখা বিল — কাউন্টারে ধরে রাখা, ক্রেতা ফিরলে কাউন্টার থেকেই খোলে */
    public function held(Request $request): View
    {
        $rows = SalesInvoice::query()->with('customer')->whereNotNull('parked_at')->where('status', DocumentStatus::DRAFT)
            ->tap(Standard::on(dates: 'parked_at', of: ['customer_id'], by: 'created_by', dateLabel: __('pos::books.col.held_at'), money: 'total', find: ['document_no', 'customer']))
            ->oldest('parked_at')->limit(self::LIMIT)->get()
            ->map(fn (SalesInvoice $i) => [
                $i->document_no,
                $i->parked_at?->format('d-m-Y H:i').' · '.$i->parked_at?->diffForHumans(),
                $i->customer?->name(),
                ['text' => $this->money($i->total), 'num' => true],
            ]);

        return $this->page($request, 'held_bills', ['no', 'held_at', 'customer', 'total'], $rows, null, null,
            ['href' => route('sales.pos.index', ['counter' => 1]), 'text' => __('pos::books.open_counter')]);
    }

    /** বাতিল বিলের খাতা — কে, কখন, কেন */
    public function voids(Request $request): View
    {
        $this->control($request);
        [$from, $to] = $this->range($request);
        $bills = SalesInvoice::query()->with('customer')->whereNotNull('cancelled_at')
            ->whereBetween('cancelled_at', [$from.' 00:00:00', $to.' 23:59:59'])->latest('cancelled_at')->tap($this->bar('cancelled_at', 'total', ['document_no', 'cancel_reason']))->limit(self::LIMIT)->get();
        $names = $this->names($bills->pluck('cancelled_by'));
        $rows = $bills->map(fn (SalesInvoice $i) => [
            ['text' => $i->document_no, 'href' => route('sales.invoice.show', $i)],
            $i->cancelled_at?->format('d-m-Y H:i'),
            $names[$i->cancelled_by] ?? null,
            ['text' => $this->money($i->total), 'num' => true],
            $i->cancel_reason,
        ]);

        return $this->page($request, 'void_audit', ['no', 'cancelled_at', 'by', 'total', 'reason'], $rows, $from, $to);
    }

    /** ক্যাশের গরমিল — বন্ধ শিফটে গোনা বনাম খাতার হিসাব */
    public function variance(Request $request): View
    {
        $this->control($request);
        [$from, $to] = $this->range($request);
        $rows = CounterShift::query()->with(['till', 'user'])->whereNotNull('closed_at')
            ->whereBetween('closed_at', [$from.' 00:00:00', $to.' 23:59:59'])->latest('closed_at')->tap($this->bar('closed_at', null, ['till', 'user']))->limit(self::LIMIT)->get()
            ->map(function (CounterShift $s) {
                $diff = bcsub((string) ($s->closing_counted ?? '0'), (string) ($s->closing_expected ?? '0'), 4);

                return [
                    $s->till?->name(),
                    $s->user?->name,
                    $s->opened_at?->format('d-m H:i').' → '.$s->closed_at?->format('d-m H:i'),
                    ['text' => $this->money($s->closing_expected), 'num' => true],
                    ['text' => $this->money($s->closing_counted), 'num' => true],
                    ['text' => $this->money($diff), 'num' => true, 'tone' => bccomp($diff, '0', 4) === 0 ? 'ok' : (bccomp($diff, '0', 4) < 0 ? 'bad' : 'warn')],
                ];
            });

        return $this->page($request, 'cash_variance', ['till', 'cashier', 'shift', 'expected', 'counted', 'difference'], $rows, $from, $to);
    }

    /** ক্যাশ ইন/আউট — ড্রয়ার থেকে তোলা আর ব্যাংকে জমা, সাক্ষীসহ */
    public function moves(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $moves = ShiftMovement::query()->with(['shift.till', 'witness'])
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->latest('id')->tap($this->bar('created_at', 'amount', ['reference', 'shift.till']))->limit(self::LIMIT)->get();
        $names = $this->names($moves->pluck('created_by'));
        $rows = $moves->map(fn (ShiftMovement $m) => [
            $m->created_at?->format('d-m-Y H:i'),
            $m->shift?->till?->name(),
            __('pos::books.move.'.$m->kind),
            ['text' => $this->money($m->amount), 'num' => true],
            $m->reference,
            $names[$m->created_by] ?? null,
            $m->witness?->name,
        ]);

        return $this->page($request, 'cash_in_out', ['when', 'till', 'kind', 'amount', 'reference', 'by', 'witness'], $rows, $from, $to);
    }

    /** ক্যাশিয়ার — কে কত শিফট চালালেন, মোট গরমিল */
    public function cashiers(Request $request): View
    {
        $this->control($request);
        [$from, $to] = $this->range($request);
        $rows = CounterShift::query()->with('user')->whereBetween('opened_at', [$from.' 00:00:00', $to.' 23:59:59'])->get()
            ->groupBy('user_id')->map(function ($shifts) {
                $diff = $shifts->whereNotNull('closed_at')->reduce(fn (string $sum, CounterShift $s) => bcadd($sum,
                    bcsub((string) ($s->closing_counted ?? '0'), (string) ($s->closing_expected ?? '0'), 4), 4), '0');
                // ⓘ খোলা থেকে বন্ধ; এখনো খোলা শিফট এই মুহূর্ত পর্যন্ত (মালিক, ৩১ ডিসেম্বর ২০২৬)
                $minutes = (int) $shifts->sum(fn (CounterShift $s) => $s->opened_at === null ? 0 : (int) abs($s->opened_at->diffInMinutes($s->closed_at ?? now())));

                return [
                    $shifts->first()->user?->name,
                    ['text' => (string) $shifts->count(), 'num' => true],
                    ['text' => sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60), 'num' => true],
                    ['text' => (string) $shifts->whereNull('closed_at')->count(), 'num' => true],
                    $shifts->max('opened_at')?->format('d-m-Y H:i'),
                    ['text' => $this->money($diff), 'num' => true, 'tone' => bccomp($diff, '0', 4) === 0 ? 'ok' : 'bad'],
                ];
            })->values();

        return $this->page($request, 'cashiers', ['cashier', 'shifts', 'hours', 'open_now', 'last_shift', 'difference'], $rows, $from, $to);
    }

    /** কাউন্টার ও রেজিস্টার — প্রতিটা ক্যাশ ড্রয়ার, এখন খোলা কিনা, কে চালাচ্ছেন */
    public function registers(Request $request): View
    {
        $open = CounterShift::query()->open()->with('user')->get()->keyBy('cash_till_id');
        $rows = CashTill::query()->with('branch')->tap(Standard::on(active: 'is_active', branch: 'branch_id', by: 'created_by', find: ['code', 'name_en', 'name_bn']))->orderBy('code')->get()
            ->map(fn (CashTill $t) => [
                $t->code,
                $t->name(),
                $t->branch?->name(),
                $open->has($t->id)
                    ? ['text' => __('pos::books.open_by', ['name' => $open[$t->id]->user?->name, 'since' => $open[$t->id]->opened_at?->format('H:i')]), 'tone' => 'ok']
                    : ['text' => __('pos::books.closed'), 'tone' => 'muted'],
                ['text' => $this->money($t->limit_amount), 'num' => true],
            ]);

        return $this->page($request, 'registers', ['code', 'name', 'branch', 'state', 'limit'], $rows);
    }

    /** রিঅর্ডার — সীমার নিচে নামা পণ্য আর কত আনতে হবে ([[StockFacts::belowReorderRows()]]) */
    public function reorder(Request $request): View
    {
        // ⓘ সারি হিসাব থেকে আসে, কোয়েরি থেকে নয় — ঘরটা এখানেই ছাঁকে
        Standard::offer(Facets::flag('gone', (string) __('pos::books.reorder_gone')));
        $rows = app(StockFacts::class)->belowReorderRows(self::LIMIT)
            ->when($request->boolean('gone'), fn ($all) => $all->filter(fn (array $r) => bccomp($r['available'], '0', 4) <= 0)->values())
            ->map(fn (array $r) => [
                $r['name'],
                ['text' => $this->qty($r['available']).' '.$r['unit'], 'num' => true, 'tone' => bccomp($r['available'], '0', 4) <= 0 ? 'bad' : 'warn'],
                ['text' => $this->qty($r['level']), 'num' => true],
                ['text' => $this->qty($r['order']).' '.$r['unit'], 'num' => true],
            ]);

        return $this->page($request, 'reorder', ['product', 'have', 'level', 'to_order'], $rows, null, null,
            ['href' => route('pos.purchase'), 'text' => __('pos::books.buy_now')]);
    }

    /** ⓘ কাউন্টারের স্পর্শকাতর কাজ — খাতায় যেগুলো আলাদা করে লেখা হয় ([[auditAction()]]) */
    private const SENSITIVE = ['pos_line_voided', 'drawer_opened', 'cancelled_by_cxl', 'cancelled', 'shift_opened_with_pin', 'buy_back_taken', 'trade_in_taken'];

    /** ম্যানেজারের অনুমতি ও ব্যতিক্রম — সারি বাতিল, বিক্রি ছাড়া ড্রয়ার খোলা, বিল বাতিল, পিনে শিফট খোলা; কে, কখন, কেন */
    public function overrides(Request $request): View
    {
        $this->control($request);
        [$from, $to] = $this->range($request);
        $events = AuditTrail::query()->whereIn('action', self::SENSITIVE)
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->latest('id')->tap($this->bar('created_at', null, ['document_no', 'label', 'reason']))->limit(self::LIMIT)->get();
        $names = $this->names($events->pluck('user_id'));
        $rows = $events->map(fn (AuditTrail $e) => [
            $e->created_at?->format('d-m-Y H:i'),
            ['text' => __('pos::books.event.'.$e->action), 'tone' => in_array($e->action, ['cancelled', 'cancelled_by_cxl', 'pos_line_voided'], true) ? 'warn' : null],
            $e->document_no ?: $e->label,
            $names[$e->user_id] ?? null,
            $e->reason,
        ]);

        return $this->page($request, 'manager_override', ['when', 'kind', 'document', 'by', 'reason'], $rows, $from, $to);
    }

    /**
     * ক্ষতি ঠেকানো — ক্যাশিয়ার ধরে ঝুঁকির সংকেত: সারি বাতিল, বিক্রি ছাড়া ড্রয়ার, বিল বাতিল, ক্যাশে কম।
     * ⓘ দোকানের গড়ের দ্বিগুণের বেশি হলে লাল — আন্তর্জাতিক "exception-based reporting"-এর রীতি।
     */
    public function loss(Request $request): View
    {
        $this->control($request);
        [$from, $to] = $this->range($request);
        $events = AuditTrail::query()->whereIn('action', ['pos_line_voided', 'drawer_opened', 'cancelled', 'cancelled_by_cxl'])
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->get(['user_id', 'action']);
        $short = CounterShift::query()->whereNotNull('closed_at')->whereBetween('closed_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->whereColumn('closing_counted', '<', 'closing_expected')->get(['user_id', 'closing_counted', 'closing_expected']);
        $users = $events->pluck('user_id')->merge($short->pluck('user_id'))->filter()->unique();
        $names = $this->names($users);
        $count = fn (int $user, array $actions): int => $events->where('user_id', $user)->whereIn('action', $actions)->count();
        $table = $users->map(fn ($u) => [
            'user' => (int) $u,
            'voids' => $count((int) $u, ['pos_line_voided']),
            'drawer' => $count((int) $u, ['drawer_opened']),
            'cancels' => $count((int) $u, ['cancelled', 'cancelled_by_cxl']),
            'short' => $short->where('user_id', $u)->reduce(fn (string $s, CounterShift $x) => bcadd($s, bcsub((string) $x->closing_expected, (string) $x->closing_counted, 4), 4), '0'),
        ])->values();
        // ⓘ abos-64 (fc20) — "গড়ের দ্বিগুণের বেশি" পূর্ণসংখ্যায়: n > 2·(যোগ/সংখ্যা) ⇔ n·সংখ্যা > 2·যোগ (float নয়)
        $flag = fn (int $n, string $k): array => ['text' => (string) $n, 'num' => true, 'tone' => $n > 0 && $n * $table->count() > 2 * (int) $table->sum($k) ? 'bad' : null];
        $rows = $table->map(fn (array $r) => [
            $names[$r['user']] ?? '—',
            $flag($r['voids'], 'voids'),
            $flag($r['drawer'], 'drawer'),
            $flag($r['cancels'], 'cancels'),
            ['text' => $this->money($r['short']), 'num' => true, 'tone' => bccomp($r['short'], '0', 4) > 0 ? 'bad' : 'ok'],
        ]);

        return $this->page($request, 'loss_prevention', ['cashier', 'line_voids', 'no_sale', 'cancels', 'short'], $rows, $from, $to);
    }

    /**
     * বিক্রির ওয়ারেন্টি — বিক্রি হওয়া পিস (IMEI/সিরিয়াল), কবে পর্যন্ত, চলছে না শেষ। নম্বর দিয়ে খোঁজা যায়।
     * ⓘ মেরামত/দাবি সার্ভিস মডিউলে — এখান থেকে সেখানে জব খোলার পথ ([[Service]]-এর জব)।
     */
    public function warranty(Request $request): View
    {
        $q = trim(PhoneInput::posted($request, 'q', ''));
        $today = Carbon::today();
        $rows = SerialNumber::query()->with('product')->whereNotNull('warranty_to')
            ->tap(Standard::on(dates: 'issued_on', of: ['product_id'], dateLabel: __('pos::books.col.sold_on')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('serial_no', 'like', '%'.$q.'%')
                ->orWhereHas('identifiers', fn ($i) => $i->where('value', 'like', '%'.$q.'%'))
                ->orWhere('sold_to', 'like', '%'.$q.'%')))
            ->latest('issued_on')->limit(self::LIMIT)->get()
            ->map(fn (SerialNumber $s) => [
                $s->serial_no,
                $s->product?->name(),
                $s->sold_to,
                $s->issued_on?->format('d-m-Y'),
                $s->warranty_to?->format('d-m-Y'),
                $s->warranty_to !== null && $s->warranty_to->gte($today)
                    ? ['text' => __('pos::books.warranty_on', ['n' => (int) $today->diffInDays($s->warranty_to)]), 'tone' => 'ok']
                    : ['text' => __('pos::books.warranty_off'), 'tone' => 'muted'],
            ]);
        // ⓘ সার্ভিস বন্ধ থাকলে "জব কার্ড খুলুন" নয় — চাপলে ৪০৪ পেত (ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬)
        $action = Route::has('service.job.create')
            && ! app(RefuseSwitchedOffScreens::class)->refuses('service.job.create')
            ? ['href' => route('service.job.create'), 'text' => __('pos::books.open_job')] : null;

        return $this->page($request, 'warranty', ['serial', 'product', 'customer', 'sold_on', 'warranty_to', 'state'], $rows, null, null, $action, $q);
    }

    /**
     * @param  list<string>  $columns
     * @param  Collection<int, covariant array<int, mixed>>  $rows
     * @param  array{href: string, text: string}|null  $action
     */
    private function page(Request $request, string $page, array $columns, $rows, ?string $from = null, ?string $to = null, ?array $action = null, ?string $search = null): View
    {
        return view('pos::book', [
            'menu' => $this->menu->forUser($request->user()),
            'page' => $page,
            'columns' => $columns,
            'rows' => $rows,
            'from' => $from,
            'to' => $to,
            'action' => $action,
            'limit' => self::LIMIT,
            'search' => $search,
        ]);
    }

    /**
     * খোঁজা আর সাজানো — সারির সীমার **আগে** কোয়েরিতে বসে, তাই পুরনো বা বড় বিলও মেলে, কেবল শেষ কয়েকশোর ভিতরে নয়।
     *
     * @param  list<string>  $find
     * @return Closure(Builder<covariant Model>): void
     */
    private function bar(?string $date, ?string $money, array $find): Closure
    {
        return function (Builder $query) use ($date, $money, $find): void {
            HeaderSort::offer($query, $date, $money);
            FindBox::offer($query, $find);
        };
    }

    /** @return array{0: string, 1: string} ⓘ না দিলে গত ৩০ দিন */
    private function range(Request $request): array
    {
        $to = $this->date($request->input('to')) ?? Carbon::today()->toDateString();
        $from = $this->date($request->input('from')) ?? Carbon::parse($to)->subDays(29)->toDateString();

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return array<int, string>
     */
    private function names($ids): array
    {
        return User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereIn('id', $ids->filter()->unique()->values())->pluck('name', 'id')->all();
    }

    private function control(Request $request): void
    {
        abort_unless($request->user()?->can('pos.settings.manage'), 403);
    }

    private function money(mixed $value): string
    {
        return $value === null ? '—' : Money::format((string) $value);
    }

    private function qty(string $value): string
    {
        return Money::quantity($value, 3);
    }
}
