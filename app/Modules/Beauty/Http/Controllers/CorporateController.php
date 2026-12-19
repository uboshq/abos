<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Customers\CorporateAccounts;
use App\Modules\Beauty\Http\Controllers\Concerns\ListsRows;
use App\Modules\Beauty\Imports\ImportCells;
use App\Modules\Beauty\Models\CorporateAccount;
use App\Modules\Beauty\Models\CorporateMember;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ কর্পোরেট বাকি (পরিকল্পনার সারি ৫৭) — প্রতিষ্ঠানের খাতা খোলা, কর্মী যোগ/বাদ, কর্মীপ্রতি মাসের সীমা, আর মাসের হিসাবের কাগজ
 *   ([[CorporateAccounts]])। ⛔ চাবি `beauty.corporate.manage` (রুটে)।
 */
final class CorporateController extends Controller
{
    use ListsRows;

    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request, CorporateAccounts $corporate): View
    {
        $accounts = CorporateAccount::query()->orderByDesc('is_active')->orderBy('id')->limit(500)->get();
        $names = Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->whereIn('id', $accounts->pluck('customer_id')->all())->get()->keyBy('id');
        $counts = CorporateMember::query()->where('is_active', true)->whereIn('corporate_account_id', $accounts->pluck('id')->all())
            ->selectRaw('corporate_account_id, COUNT(*) AS n')->groupBy('corporate_account_id')->pluck('n', 'corporate_account_id');
        $month = CarbonImmutable::today();

        $rows = $accounts->map(fn (CorporateAccount $a): array => [
            'public_id' => (string) $a->public_id,
            'company' => $names->get($a->customer_id)?->nameWithPoint() ?? '—',
            'members' => (int) ($counts[$a->id] ?? 0),
            'limit' => $a->member_monthly_limit,
            'month' => $corporate->statement($a, $month)['total'],
            'active' => (bool) $a->is_active,
        ])->all();

        // ⭐ ABOS তালিকার ছাঁচ — অবস্থার ছাঁকনি, খোঁজা, সাজানো, পাতা, সর্বমোট (মালিক, CO ২০ ডিসেম্বর ২০২৬)
        $state = (string) ($request->validate(['state' => ['nullable', 'in:active,closed']])['state'] ?? '');
        if ($state !== '') {
            $rows = array_values(array_filter($rows, fn (array $r): bool => $r['active'] === ($state === 'active')));
        }
        $list = $this->rowsPage($rows, $request, ['company'], [
            'company' => ['company', 'asc'], 'month' => ['month', 'desc'], 'members' => ['members', 'desc'],
        ], ['month', 'members']);

        return view('beauty::corporate.index', [
            'menu' => $this->menu->forUser($request->user()),
            ...$list,
            'sortOptions' => ['company' => __('beauty::corporate.company'), 'month' => __('beauty::corporate.this_month'), 'members' => __('beauty::corporate.members')],
            'filters' => Facets::panel([
                Facets::pick('state', __('beauty::corporate.state'), ['active' => __('beauty::corporate.active'), 'closed' => __('beauty::corporate.closed')]),
            ], $request),
        ]);
    }

    public function store(Request $request, CorporateAccounts $corporate): RedirectResponse
    {
        $data = $request->validate([
            'customer' => ['required', 'string', 'max:64'],
            'member_monthly_limit' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
        ]);
        $company = $this->companyFor((string) $data['customer']);
        $account = $corporate->open($company, isset($data['member_monthly_limit']) ? (string) $data['member_monthly_limit'] : null, $request->user()?->id);

        return redirect()->route('beauty.corporate.show', $account->public_id)->with('status', __('beauty::corporate.opened'));
    }

    public function show(Request $request, CorporateAccount $account, CorporateAccounts $corporate): View
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;
        $month = $month !== null ? CarbonImmutable::createFromFormat('Y-m-d', $month.'-01') : CarbonImmutable::today()->startOfMonth();
        $members = CorporateMember::query()->where('corporate_account_id', $account->id)->orderByDesc('is_active')->orderBy('id')->get();
        $people = Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->whereIn('id', [...$members->pluck('customer_id')->all(), $account->customer_id])->get()->keyBy('id');

        $state = (string) ($request->validate(['state' => ['nullable', 'in:active,closed']])['state'] ?? '');
        $rows = $members->map(fn (CorporateMember $m): array => [
                'public_id' => (string) $m->public_id, 'active' => (bool) $m->is_active,
                'name' => $people->get($m->customer_id)?->name() ?? '—', 'phone' => (string) ($people->get($m->customer_id)?->phone ?? ''),
                'key' => $people->get($m->customer_id)?->public_id,
                'used' => $corporate->usedThisMonth($account, (int) $m->customer_id, CarbonImmutable::today()),
            ])->filter(fn (array $r): bool => $state === '' || $r['active'] === ($state === 'active'))->values()->all();
        $list = $this->rowsPage($rows, $request, ['name', 'phone'], ['name' => ['name', 'asc'], 'used' => ['used', 'desc']], ['used']);

        return view('beauty::corporate.show', [
            'menu' => $this->menu->forUser($request->user()),
            'account' => $account,
            'company' => $people->get($account->customer_id),
            'members' => $list['rows'], 'membersGrand' => $list['grand'], 'q' => $list['q'],
            'sortOptions' => ['name' => __('beauty::corporate.member_name'), 'used' => __('beauty::corporate.used')],
            'filters' => Facets::panel([
                Facets::pick('state', __('beauty::corporate.state'), ['active' => __('beauty::corporate.active'), 'closed' => __('beauty::corporate.closed')]),
            ], $request),
            'month' => $month,
            'statement' => $corporate->statement($account, $month),
        ]);
    }

    public function update(Request $request, CorporateAccount $account, CorporateAccounts $corporate): RedirectResponse
    {
        $data = $request->validate([
            'member_monthly_limit' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $corporate->update($account, isset($data['member_monthly_limit']) ? (string) $data['member_monthly_limit'] : null, (bool) ($data['is_active'] ?? false));

        return back()->with('status', __('beauty::corporate.saved'));
    }

    public function addMember(Request $request, CorporateAccount $account, CorporateAccounts $corporate): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'name' => ['nullable', 'string', 'max:160']]);
        $corporate->addMember($account, (string) $data['phone'], $data['name'] ?? null, $request->user()?->id);

        return back()->with('status', __('beauty::corporate.member_added'));
    }

    public function removeMember(Request $request, CorporateAccount $account, CorporateMember $member, CorporateAccounts $corporate): RedirectResponse
    {
        abort_unless((int) $member->corporate_account_id === (int) $account->id, 404);
        $corporate->removeMember($member);

        return back()->with('status', __('beauty::corporate.member_removed'));
    }

    /** প্রতিষ্ঠান — গ্রাহকের কোড হুবহু, নইলে ফোন */
    private function companyFor(string $key): Customer
    {
        $company = Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('code', trim($key))->first()
            ?? ImportCells::customerByPhone($key);
        if ($company === null) {
            throw ValidationException::withMessages(['customer' => __('beauty::corporate.company_not_found')]);
        }

        return $company;
    }
}
