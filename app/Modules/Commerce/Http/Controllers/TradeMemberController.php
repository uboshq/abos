<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\TradeMember;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Support\PartyKinds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ৫ — B2B প্রতিষ্ঠানের লোক: কে, কোন ফোন, অনুমোদনকারী কি না, এক অর্ডারে কত পর্যন্ত ([[TradeMembers]])।
 * ⓘ কেবল হেডারের শাখার দোকানগুলোর শাখার B2B গ্রাহক; বদলাতে [[commerce.shop.manage]]।
 */
final class TradeMemberController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.shop.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $branches = $this->branches();
        $editing = $request->integer('edit') > 0 ? TradeMember::query()->with(['customer', ...\App\Modules\Customer\Models\Customer::placeVia('customer')])->whereIn('branch_id', $branches)->find($request->integer('edit')) : null;

        return view('commerce::trade.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => TradeMember::query()->with(['customer', ...\App\Modules\Customer\Models\Customer::placeVia('customer')])->whereIn('branch_id', $branches)
                ->orderBy('customer_id')->orderByDesc('role')->orderBy('name')
                ->tap(Standard::on(dates: 'created_at', active: 'is_active', branch: 'branch_id', of: ['customer_id'], by: 'created_by', find: ['name', 'phone', 'customer']))->paginate(\App\Core\Support\PerPage::of()),
            'editing' => $editing,
            'canManage' => $request->user()?->can('commerce.shop.manage') ?? false,
        ]);
    }

    public function save(Request $request, ?TradeMember $member = null): RedirectResponse
    {
        $branches = $this->branches();
        abort_if($member !== null && ! in_array((int) $member->branch_id, $branches, true), 404);

        $data = $request->validate([
            'customer_code' => [Rule::requiredIf($member === null), 'nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{9,20}$/'],
            'role' => ['required', Rule::in(TradeMember::ROLES)],
            'order_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        $customer = $member?->customer ?? $this->customer((string) $data['customer_code'], $branches);
        // ⓘ ফোন পুরো অঙ্কে রাখা (SMS যায় এতে); মেলানো শেষ ৯ অঙ্কে, গ্রাহকের মতোই
        $phone = preg_replace('/\D+/', '', (string) $data['phone']) ?? '';
        $needle = DuplicateGuard::normalisePhone($phone);

        // ⛔ দেখা আর লেখা একই লেনদেনে, শাখার সারিতে তালা — একসাথে দুই অনুরোধে ফোন দুবার বা সীমা পেরোনো নয়
        $row = DB::transaction(function () use ($member, $customer, $phone, $needle, $data, $request): TradeMember {
            Branch::query()->whereKey($customer->branch_id)->lockForUpdate()->first();

            // ⛔ একই শাখায় এক ফোন একজনেরই — লগইনে ফোনেই চেনা; প্রতিষ্ঠান বা অন্য গ্রাহকের নিজের ফোনও নয়
            // ⛔ SQL-এ শেষ 4 অঙ্ক, পুরো মিল PHP-তে — "01719-000111" ধরনে রাখা ফোনে শেষ 9 অঙ্কের LIKE মেলে না
            $same = fn ($row): bool => DuplicateGuard::normalisePhone($row->phone) === $needle;
            // ⓘ মিলটা PHP-তে (ফোনের লেখার ধরন SQL-এ মেলে না), তাই সারিগুলো আগে আনা — কোয়েরিতে নেওয়া যায় না
            $members = TradeMember::query()->where('branch_id', $customer->branch_id)->where('phone', 'like', '%'.substr($needle, -4))
                ->when($member !== null, fn ($q) => $q->whereKeyNot($member?->id))->get(['id', 'phone']);
            $customers = Customer::query()->where('branch_id', $customer->branch_id)->where('phone', 'like', '%'.substr($needle, -4))->get(['id', 'phone']);
            $taken = $members->contains($same) || $customers->contains($same);

            if (strlen($needle) < 9 || $taken) {
                throw ValidationException::withMessages(['phone' => __('commerce::trade.refuse.phone')]);
            }

            if ($member === null && TradeMember::query()->where('customer_id', $customer->id)->count() >= TradeMember::MAX_PER_CUSTOMER) {
                throw ValidationException::withMessages(['customer_code' => __('commerce::trade.refuse.too_many_people', ['max' => TradeMember::MAX_PER_CUSTOMER])]);
            }

            $row = $member ?? new TradeMember(['company_id' => CompanyContext::id(), 'branch_id' => $customer->branch_id, 'customer_id' => $customer->id,
                'created_by' => $request->user()?->id]);
            $row->fill([
                'name' => $data['name'], 'phone' => $phone, 'role' => $data['role'],
                // ⓘ অনুমোদনকারীর নিজের সীমা নেই
                'order_limit' => $data['role'] === TradeMember::APPROVER || ($data['order_limit'] ?? null) === null ? null : (string) $data['order_limit'],
                'is_active' => $request->boolean('is_active', true),
            ])->save();

            return $row;
        });

        return redirect()->route('commerce.trade.index', ['edit' => $row->id])->with('saved', __('commerce::trade.saved'));
    }

    public function destroy(TradeMember $member): RedirectResponse
    {
        abort_unless(in_array((int) $member->branch_id, $this->branches(), true), 404);
        // ⓘ চাওয়া আর অর্ডারে নাম থাকে বলে মোছা নয়, বন্ধ
        $member->forceFill(['is_active' => false])->save();

        return redirect()->route('commerce.trade.index')->with('saved', __('commerce::trade.stopped'));
    }

    /** @return list<int> হেডারের শাখার দোকানগুলোর শাখা */
    private function branches(): array
    {
        return array_values(array_unique(array_map('intval', Storefront::query()->inViewedBranch()->pluck('branch_id')->all())));
    }

    /** @param list<int> $branches */
    private function customer(string $code, array $branches): Customer
    {
        $customer = Customer::query()->with('partyType')->where('code', trim($code))->whereIn('branch_id', $branches)->first();

        if ($customer === null || ! PartyKinds::isBusiness($customer->partyType?->segment)) {
            throw ValidationException::withMessages(['customer_code' => __('commerce::trade.refuse.customer')]);
        }

        return $customer;
    }
}
