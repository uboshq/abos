<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Support\DocumentStatus;
use App\Models\User;
use App\Core\Services\MenuBuilder;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Inventory\Services\StockFacts;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\ShiftMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
        [$from, $to] = $this->range($request);
        $rows = SalesInvoice::query()->with('customer')->where('status', DocumentStatus::POSTED)
            ->whereBetween('trx_date', [$from, $to])->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (SalesInvoice $i) => [
                ['text' => $i->document_no, 'href' => route('sales.invoice.show', $i)],
                $i->trx_date?->format('d-m-Y'),
                $i->customer?->name(),
                ['text' => $this->money($i->total), 'num' => true],
                ['text' => __('pos::books.print'), 'href' => route('sales.print.invoice', ['invoice' => $i->id]), 'blank' => true],
            ]);

        return $this->page($request, 'receipts', ['no', 'date', 'customer', 'total', ''], $rows, $from, $to);
    }

    /** রাখা বিল — কাউন্টারে ধরে রাখা, ক্রেতা ফিরলে কাউন্টার থেকেই খোলে */
    public function held(Request $request): View
    {
        $rows = SalesInvoice::query()->with('customer')->whereNotNull('parked_at')->where('status', DocumentStatus::DRAFT)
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
            ->whereBetween('cancelled_at', [$from.' 00:00:00', $to.' 23:59:59'])->latest('cancelled_at')->limit(self::LIMIT)->get();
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
            ->whereBetween('closed_at', [$from.' 00:00:00', $to.' 23:59:59'])->latest('closed_at')->limit(self::LIMIT)->get()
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
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->latest('id')->limit(self::LIMIT)->get();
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

                return [
                    $shifts->first()->user?->name,
                    ['text' => (string) $shifts->count(), 'num' => true],
                    ['text' => (string) $shifts->whereNull('closed_at')->count(), 'num' => true],
                    $shifts->max('opened_at')?->format('d-m-Y H:i'),
                    ['text' => $this->money($diff), 'num' => true, 'tone' => bccomp($diff, '0', 4) === 0 ? 'ok' : 'bad'],
                ];
            })->values();

        return $this->page($request, 'cashiers', ['cashier', 'shifts', 'open_now', 'last_shift', 'difference'], $rows, $from, $to);
    }

    /** কাউন্টার ও রেজিস্টার — প্রতিটা ক্যাশ ড্রয়ার, এখন খোলা কিনা, কে চালাচ্ছেন */
    public function registers(Request $request): View
    {
        $open = CounterShift::query()->open()->with('user')->get()->keyBy('cash_till_id');
        $rows = CashTill::query()->with('branch')->orderBy('code')->get()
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
        $rows = app(StockFacts::class)->belowReorderRows(self::LIMIT)
            ->map(fn (array $r) => [
                $r['name'],
                ['text' => $this->qty($r['available']).' '.$r['unit'], 'num' => true, 'tone' => bccomp($r['available'], '0', 4) <= 0 ? 'bad' : 'warn'],
                ['text' => $this->qty($r['level']), 'num' => true],
                ['text' => $this->qty($r['order']).' '.$r['unit'], 'num' => true],
            ]);

        return $this->page($request, 'reorder', ['product', 'have', 'level', 'to_order'], $rows, null, null,
            ['href' => route('pos.purchase'), 'text' => __('pos::books.buy_now')]);
    }

    /**
     * @param  list<string>  $columns
     * @param  \Illuminate\Support\Collection<int, list<mixed>>  $rows
     * @param  array{href: string, text: string}|null  $action
     */
    private function page(Request $request, string $page, array $columns, $rows, ?string $from = null, ?string $to = null, ?array $action = null): View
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
        ]);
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
     * @param  \Illuminate\Support\Collection<int, mixed>  $ids
     * @return array<int, string>
     */
    private function names($ids): array
    {
        return User::query()->whereIn('id', $ids->filter()->unique()->values())->pluck('name', 'id')->all();
    }

    private function control(Request $request): void
    {
        abort_unless($request->user()?->can('pos.settings.manage'), 403);
    }

    private function money(mixed $value): string
    {
        return $value === null ? '—' : number_format((float) $value, 2);
    }

    private function qty(string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.');
    }
}
