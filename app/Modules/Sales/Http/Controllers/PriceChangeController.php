<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\PriceChange;
use App\Modules\Sales\Services\PriceChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ পণ্য ও দাম › দাম বদল — মালিকের "ওকে" দেওয়া নমুনা `দাম-বদল-নমুনা.html` (১২ ডিসেম্বর ২০২৬)।
 *
 * - (ক) `create` — পণ্যের সারি, একসাথে বাড়ান/কমান (% বা ৳), গোল করা, কারণ, "অনুমোদনে পাঠান"। খসড়া এই কম্পিউটারেই।
 * - (খ) `index` — অপেক্ষার কাগজের ফিতা আর দাম বদলের কাগজগুলো; `show` একটা কাগজ (ছাপা = `?export=print`, [[ReportPaper]])।
 * ⓘ দাম বসে কেবল অনুমোদনে ([[PriceChanges]]); এই কন্ট্রোলার কিছু বসায় না।
 */
final class PriceChangeController extends Controller implements HasMiddleware
{
    /** ⓘ পাতায় যাওয়া পণ্যের সর্বোচ্চ — ছাঁকনি পর্দাতেই চলে; বেশি হলে খোঁজা দিয়ে */
    public const CATALOGUE_LIMIT = 5000;

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly PriceChanges $changes,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales.price_change.view', only: ['index', 'show']),
            new Middleware('can:sales.price_change.create', only: ['create', 'store']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ ছাঁকনি — অবস্থা, তারিখ থেকে–পর্যন্ত, নম্বর/কারণ খোঁজা (মালিক, ২১ ডিসেম্বর ২০২৬: "যেখানে যা যা ফিল্টার করার দরকার")
        $state = in_array($request->query('state'), [PriceChange::PENDING, PriceChange::APPLIED, PriceChange::PARTLY, PriceChange::REJECTED, PriceChange::CANCELLED], true)
            ? PhoneInput::text($request, 'state') : '';
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', PhoneInput::text($request, 'from')) === 1 ? PhoneInput::text($request, 'from') : '';
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', PhoneInput::text($request, 'to')) === 1 ? PhoneInput::text($request, 'to') : '';
        $q = trim(PhoneInput::text($request, 'q', ''));
        $papers = PriceChange::query()->with(['requester', 'approval'])
            ->when($state !== '', fn ($w) => $w->where('status', $state))
            ->when($from !== '', fn ($w) => $w->whereDate('created_at', '>=', $from))
            ->when($to !== '', fn ($w) => $w->whereDate('created_at', '<=', $to))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('document_no', 'like', '%'.$q.'%')->orWhere('reason', 'like', '%'.$q.'%')))
            ->latest('id')->paginate(PerPage::of())->withQueryString();
        $waiting = PriceChange::query()->where('status', PriceChange::PENDING)->with('approval')->latest('id')->get()
            ->filter(fn (PriceChange $p) => $p->shownStatus() === PriceChange::PENDING);
        $sent = $request->session()->get('price_change_sent');

        return view('sales::price_change.index', [
            'menu' => $this->menu->forUser($request->user()),
            'papers' => $papers,
            'filter' => ['state' => $state, 'from' => $from, 'to' => $to, 'q' => $q],
            'waitingCount' => $waiting->count(),
            'sent' => $sent === null ? null : PriceChange::query()->find((int) $sent),
            'signer' => $this->changes->signer(),
            'canCreate' => (bool) $request->user()?->can('sales.price_change.create'),
        ]);
    }

    public function create(Request $request): View
    {
        $products = Product::query()->active()
            ->with(['categoryRow', 'brandRow'])
            ->orderBy('name_en')
            ->limit(self::CATALOGUE_LIMIT)
            ->get()
            ->map(fn (Product $p) => [
                'id' => (int) $p->id,
                'code' => (string) $p->code,
                'barcode' => (string) ($p->barcode ?? ''),
                'name' => $p->name(),
                'category' => (string) ($p->categoryRow?->name() ?? $p->getAttribute('category') ?? ''),
                'brand' => (string) ($p->brandRow?->name() ?? $p->getAttribute('brand') ?? ''),
                'cost' => $p->purchase_price === null ? null : (string) $p->purchase_price,
                'price' => (string) $p->sale_price,
            ])->values();

        return view('sales::price_change.create', [
            'menu' => $this->menu->forUser($request->user()),
            'products' => $products,
            'max' => PriceChange::MAX_LINES,
            'signer' => $this->changes->signer(),
            'draftKey' => 'abos.price-change.'.CompanyContext::id().'.'.$request->user()?->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'lines' => ['required', 'array', 'max:'.PriceChange::MAX_LINES],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.new_price' => ['required', 'string', 'max:24'],
        ]);

        $doc = $this->changes->submit((array) $request->input('lines', []), PhoneInput::posted($request, 'reason'), $request->user());

        return redirect()->route('sales.price_change.index')->with('price_change_sent', $doc->id);
    }

    public function show(Request $request, PriceChange $change): View
    {
        return view('sales::price_change.show', [
            'menu' => $this->menu->forUser($request->user()),
            'doc' => $change->load(['lines.product', 'requester', 'approval']),
        ]);
    }
}
