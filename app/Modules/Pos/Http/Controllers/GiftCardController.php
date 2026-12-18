<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Services\GiftCardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ গিফট কার্ড আর স্টোর ক্রেডিট — বেচা, ক্রেতার জমা কার্ডে তোলা, নম্বরে ব্যালান্স খোঁজা, তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬)।
 * ⓘ খাতার নিয়ম [[GiftCardService]]-এ। বেচা কাউন্টারের লোকের কাজ (sales.pos); স্টোর ক্রেডিট কেবল যাঁর pos.settings.manage।
 */
final class GiftCardController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request, string $kind = GiftCard::GIFT): View
    {
        $found = null;
        if (filled($request->query('code'))) {
            $found = GiftCard::query()->with('customer')->where('code', trim((string) $request->query('code')))->first();
        }

        return view('pos::gift-cards', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'cards' => GiftCard::query()->inViewedBranch()->with('customer')->where('kind', $kind)->latest('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'liability' => (string) GiftCard::query()->inViewedBranch()->where('kind', $kind)->sum('balance'),
            'found' => $found,
            'searched' => filled($request->query('code')),
            'moneyAccounts' => Account::query()->whereIn('money_kind', Account::MONEY_KINDS)->where('is_group', false)->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn']),
            'customers' => $kind === GiftCard::CREDIT
                ? Customer::query()->inViewedBranch()->active()->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn'])
                : collect(),
            'canCredit' => (bool) $request->user()?->can('pos.settings.manage'),
        ]);
    }

    public function credits(Request $request): View
    {
        return $this->index($request, GiftCard::CREDIT);
    }

    public function sell(Request $request, GiftCardService $cards): RedirectResponse
    {
        $companyId = CompanyContext::id();
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'money_account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('company_id', $companyId)->whereIn('money_kind', Account::MONEY_KINDS)],
            'expires_on' => ['nullable', 'date', 'after:today'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $card = $cards->sell((string) $data['amount'], (int) $data['money_account_id'], null, $data['expires_on'] ?? null, $data['note'] ?? null);
        // ⭐ গোপন কোড একবারই দেখানো — ক্রেতাকে দিন; পরে কেউ দেখতে পায় না
        $pin = $cards->issuePin($card);

        return redirect()->route('pos.gift_cards', ['code' => $card->code])->with('status', __('pos::gift.sold_pin', ['code' => $card->code, 'pin' => $pin]));
    }

    public function credit(Request $request, GiftCardService $cards): RedirectResponse
    {
        abort_unless($request->user()?->can('pos.settings.manage'), 403);
        $companyId = CompanyContext::id();
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'amount' => ['required', 'string', 'max:20'],
            'expires_on' => ['nullable', 'date', 'after:today'],
            'note' => ['required', 'string', 'max:300'],
        ]);

        $card = $cards->credit(Customer::query()->inViewedBranch()->findOrFail((int) $data['customer_id']), (string) $data['amount'], $data['expires_on'] ?? null, (string) $data['note']);

        return redirect()->route('pos.store_credit', ['code' => $card->code])->with('status', __('pos::gift.credited', ['code' => $card->code]));
    }
}
