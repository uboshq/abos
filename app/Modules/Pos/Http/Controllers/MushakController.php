<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\Company;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ মূসক-৬.৩ — কর চালানপত্র, জাতীয় রাজস্ব বোর্ডের ছক (মূল্য সংযোজন কর ও সম্পূরক শুল্ক বিধিমালা ২০১৬, বিধি ৪০(১)(গ)(চ))
 * (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই লেখা যেগুলো, করে ফেলো")।
 *
 * ⓘ নতুন কিছু লেখে না — পাকা বিলেরই আরেক ছাপা। ভ্যাট = সারির `tax`; হার = tax ÷ (মূল্য − tax)। সম্পূরক শুল্ক এই সফটওয়্যারে নেই, তাই ০।
 * ⛔ খসড়া বিলের চালানপত্র নয় — কর চালানপত্র কেবল সরবরাহের পর (পাকা বিল)।
 */
final class MushakController
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::posted($request, 'q', ''));
        $bills = SalesInvoice::query()->with('customer')->whereIn('status', DocumentStatus::POSTED)
            ->when($q !== '', fn ($w) => $w->where('document_no', 'like', '%'.$q.'%'))
            ->latest('id')
            ->tap(Standard::on(dates: 'trx_date', branch: 'branch_id', of: ['customer_id', 'warehouse_id'], by: 'created_by'))->paginate(PerPage::of())->withQueryString();

        return view('pos::book', [
            'menu' => $this->menu->forUser($request->user()),
            'page' => 'mushak_63',
            'columns' => ['no', 'date', 'customer', 'total', ''],
            'rows' => collect($bills->items())->map(fn (SalesInvoice $i) => [
                $i->document_no,
                $i->trx_date?->format('d-m-Y'),
                $i->customer?->name(),
                ['text' => Money::format((string) $i->total), 'num' => true],
                ['text' => __('pos::books.mushak_print'), 'href' => route('pos.mushak_63.show', $i), 'blank' => true],
            ]),
            'from' => null, 'to' => null, 'action' => null, 'limit' => null, 'search' => $q, 'pager' => $bills,
        ]);
    }

    public function show(SalesInvoice $invoice): View
    {
        abort_unless(in_array($invoice->status, DocumentStatus::POSTED, true), 404);
        $invoice->load(['lines.product.unit', 'customer', 'branch']);
        $company = Company::query()->findOrFail(CompanyContext::id());

        $lines = $invoice->lines->values()->map(function ($line, int $i) {
            $tax = (string) ($line->tax ?? '0');
            $gross = (string) ($line->amount ?? '0');
            $net = bcsub($gross, $tax, 4);

            return [
                'n' => $i + 1,
                'name' => $line->product?->name() ?? (string) ($line->description ?? ''),
                'unit' => (string) ($line->product?->unit?->code ?? ''),
                // ⓘ abos-64 (fc20) — সব সংখ্যা bcmath স্ট্রিং; পাতায় কেবল Money::format (float নয় — MoneyIsNeverAFloatTest)
                'qty' => str_replace(',', '', Money::quantity((string) $line->qty, 3)),
                'unit_price' => bccomp((string) $line->qty, '0', 4) > 0 ? bcdiv($net, (string) $line->qty, 4) : (string) $line->rate,
                'net' => $net,
                'vat_rate' => bccomp($net, '0', 4) > 0 ? Money::quantity(bcdiv(bcmul($tax, '100', 4), $net, 4), 2) : '0',
                'vat' => bcadd($tax, '0', 4),
                'gross' => bcadd($gross, '0', 4),
            ];
        });

        return view('pos::mushak-63', [
            'invoice' => $invoice,
            'company' => $company,
            'lines' => $lines,
            'totals' => ['net' => Money::sumOf($lines, fn (array $l) => $l['net']), 'vat' => Money::sumOf($lines, fn (array $l) => $l['vat']),
                'gross' => Money::sumOf($lines, fn (array $l) => $l['gross'])],
        ]);
    }
}
