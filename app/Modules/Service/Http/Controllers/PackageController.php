<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Package;
use App\Modules\Service\Models\PackageSale;
use App\Modules\Service\Models\PackageUse;
use App\Modules\Service\Models\PriceItem;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\PackageDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৯ — প্যাকেজ: তালিকা ও নতুন (service.package.manage), গ্রাহকের কাছে বিক্রি (service.package.sell),
 *   কাজে ব্যবহার আর ফেরানো (কাজ বদলের চাবি) ([[PackageDesk]])।
 */
final class PackageController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly PackageDesk $desk, private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:service.job.view'),
            new Middleware('can:service.package.manage', only: ['store']),
            new Middleware('can:service.package.sell', only: ['sell']),
        ];
    }

    public function index(Request $request): View
    {
        $customer = $request->integer('customer') > 0 ? Customer::query()->inViewedBranch()->find($request->integer('customer')) : null;

        $sold = PackageSale::query()->when($customer !== null, fn ($q) => $q->where('customer_id', $customer->id))
            ->tap(Standard::on(dates: 'created_at', picks: ['status' => [__('core.list_filter.status'), 'status', 'service::field.package_state_is.']], branch: 'branch_id', of: ['customer_id']));
        // ⭐ সর্বমোট — ছাঁকা বিক্রির দাম, বাতিল বাদ ([[GrandTotals]]; ba1 লাল, CO 20 Dec 2026)
        $grand = $this->grandTotals(clone $sold, ['price' => "CASE WHEN t.status <> 'cancelled' THEN t.price ELSE 0 END"]);

        return view('service::package.index', [
            'menu' => $this->menu->forUser($request->user()),
            'grand' => $grand,
            'packages' => Package::query()->with('priceItem')->orderByDesc('is_active')->orderBy('name_en')->get(),
            // ⓘ sv24a — বিক্রির তালিকা পাতায় ভাগ, গ্রাহকের নামের পাশে পয়েন্ট আর শাখা
            'sales' => $sold->with(['package', 'customer', ...Customer::placeVia('customer')])
                ->orderByDesc('id')->paginate(PerPage::of())->withQueryString(),
            'customer' => $customer,
            // ⓘ গ্রাহক খোঁজা — নাম, ফোন বা কোড; শাখার দেয়াল গ্রাহক মডেলের নিজের ছাঁকনিতে
            'found' => $customer === null && trim(PhoneInput::text($request, 'q', '')) !== ''
                ? Customer::query()->inViewedBranch()->where(function ($w) use ($request): void {
                    $term = '%'.addcslashes(mb_substr(trim(PhoneInput::text($request, 'q')), 0, 60), '%_\\').'%';
                    $w->where('name_en', 'like', $term)->orWhere('name_bn', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('code', 'like', $term);
                })->orderBy('name_en')->limit(20)->get()
                : collect(),
            'priceItems' => PriceItem::query()->where('is_active', true)->orderBy('name')->limit(500)->get()
                ->mapWithKeys(fn (PriceItem $i) => [$i->id => trim($i->name.' · '.$i->device_type.' '.$i->brand.' '.$i->model)])->all(),
            'moneyAccounts' => Account::query()->whereIn('money_kind', Account::MONEY_KINDS)->where('is_group', false)->where('is_active', true)
                ->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->code.' · '.$a->name()])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('svc_packages', 'code')->where('company_id', $companyId)],
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'price_item_id' => ['nullable', 'integer', Rule::exists('svc_price_items', 'id')->where('company_id', $companyId)],
            'uses' => ['required', 'integer', 'min:1', 'max:100'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'valid_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);
        Package::query()->create($data + ['is_active' => true, 'created_by' => $request->user()->id]);

        return back()->with('saved', __('service::message.package_saved'));
    }

    public function sell(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'package_id' => ['required', 'integer', Rule::exists('svc_packages', 'id')->where('company_id', $companyId)],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'money_account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('company_id', $companyId)],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        // ⛔ গ্রাহক নিজের দেখার শাখার ভেতরে — শাখার দেয়াল মডেলের নিজের ছাঁকনিতে
        $customer = Customer::query()->inViewedBranch()->findOrFail((int) $data['customer_id']);
        $sale = $this->desk->sell($customer, Package::query()->findOrFail((int) $data['package_id']), (string) ($data['discount'] ?? '0'),
            isset($data['money_account_id']) ? (int) $data['money_account_id'] : null, $data['note'] ?? null);

        return redirect()->route('service.package.index', ['customer' => $customer->id])
            ->with('saved', __($sale->status === 'active' ? 'service::message.package_sold' : 'service::message.package_waits', ['no' => $sale->drillDocumentNo()]));
    }

    public function use(Request $request, JobCard $job): RedirectResponse
    {
        $this->authorize('update', $job);
        $data = $request->validate(['package_sale_id' => ['required', 'integer'], 'quote_line_id' => ['required', 'integer']]);
        $sale = PackageSale::query()->withoutGlobalScope('user-branch')->where('customer_id', $job->customer_id)->findOrFail((int) $data['package_sale_id']);
        $line = QuoteLine::query()->where('job_card_id', $job->id)->findOrFail((int) $data['quote_line_id']);
        $this->desk->use($job, $sale, $line);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.package_used'));
    }

    public function reverse(Request $request, JobCard $job, int $use): RedirectResponse
    {
        $this->authorize('update', $job);
        $this->desk->reverse(PackageUse::query()->where('job_card_id', $job->id)->findOrFail($use));

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.package_unused'));
    }
}
