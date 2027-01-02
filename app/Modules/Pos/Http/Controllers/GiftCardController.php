<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Contracts\CounterGiftCards;
use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyRegistry;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\View\View;

/**
 * ⭐ গিফট কার্ড আর স্টোর ক্রেডিট — বেচা, ক্রেতার জমা কার্ডে তোলা, নম্বরে ব্যালান্স খোঁজা, তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬)।
 * ⓘ খাতার নিয়ম [[GiftCardService]]-এ। বেচা কাউন্টারের লোকের কাজ (sales.pos); স্টোর ক্রেডিট কেবল যাঁর pos.settings.manage।
 *
 * ⭐ ২০ ডিসেম্বর ২০২৬ (CO/মালিক; Shopify POS / Square / Lightspeed / Toast-এর মান):
 *   (ক) তালিকা ঘরের ছাঁচে — অবস্থার ছাঁকনি, খোঁজা, ⋮, "+ নতুন গিফট কার্ড";
 *   (খ) নতুন কার্ডের তিন পথ — বেচা, বিনামূল্যে (কারণ + সই), একসাথে অনেক (কর্পোরেট);
 *   (গ) কার্ডের নিজের পাতা — ব্যালান্স, নড়াচড়ার খাতা, আবার ভরা, আটকানো/বন্ধ, কোড বদল, অন্য কার্ডে সরানো, ছাপা, আবার পাঠানো;
 *   (ঙ) দায়ের হিসাব আর মেয়াদ শেষের আয় (IFRS 15 B44–B47)।
 * ⛔ টাকার কাজ ([[GiftCardService]]) — বেচা/ভরা sales.pos; বিনামূল্যে, আটকানো, বন্ধ, কোড বদল, সরানো, মেয়াদের আয় pos.settings.manage।
 */
final class GiftCardController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request, string $kind = GiftCard::GIFT): View
    {
        $found = null;
        if (filled($request->query('code'))) {
            $found = GiftCard::query()->with('customer')->where('code', trim(PhoneInput::text($request, 'code')))->first();
        }

        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = fn () => GiftCard::query()->inViewedBranch()->with('customer')->where('kind', $kind)
            ->when($q !== '', function (Builder $w) use ($q): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $w->where(fn (Builder $any) => $any->where('code', 'like', $like)->orWhere('buyer_name', 'like', $like)
                    ->orWhere('buyer_mobile', 'like', $like)->orWhere('recipient_name', 'like', $like)->orWhere('recipient_mobile', 'like', $like)
                    ->orWhere('batch_no', 'like', $like)
                    ->orWhereHas('customer', fn (Builder $c) => $c->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)->orWhere('phone', 'like', $like)));
            });

        $filters = Columns::set([
            (new ChoiceFacet('state', __('pos::gift.state_label'), self::stateOptions()))->look('teal', '●'),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', picks: ['kind' => [__('core.list_filter.kind'), 'kind', 'pos::gift.kind.']], branch: 'branch_id', of: ['customer_id'], by: 'created_by', money: 'balance'));
        $filters->apply($query, $request);
        ListSort::apply($query, $request, [
            'newest' => ['id', 'desc'],
            'oldest' => ['id', 'asc'],
            'amount_high' => [['balance', 'desc'], ['id', 'desc']],
            'amount_low' => [['balance', 'asc'], ['id', 'desc']],
            'due_soon' => [['expires_on', 'asc'], ['id', 'desc']],
        ]);

        return view('pos::gift-cards', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            // ⓘ সর্বমোট — ছাঁকা গোটা তালিকার বাকি (সব পাতার; টাকার তালিকার নিচে মোট)
            'grand' => ['balance' => (string) (clone $query)->reorder()->sum('balance')],
            'cards' => $query->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($filters, $list, $request),
            'liability' => (string) GiftCard::query()->inViewedBranch()->where('kind', $kind)
                ->whereIn('status', [GiftCard::ACTIVE, GiftCard::USED, GiftCard::BLOCKED])->sum('balance'),
            'found' => $found,
            'searched' => filled($request->query('code')),
            'canCredit' => (bool) $request->user()?->can('pos.settings.manage'),
            'canSell' => (bool) $request->user()?->can('sales.pos'),
        ]);
    }

    /** @return array<string, array{label: string, apply: \Closure(Builder): mixed, tone?: string}> */
    private static function stateOptions(): array
    {
        $today = fn () => today()->toDateString();

        return [
            'active' => ['label' => __('pos::gift.state.active'), 'tone' => 'success',
                'apply' => fn (Builder $w) => $w->where('status', GiftCard::ACTIVE)->where('balance', '>', 0)
                    ->where(fn (Builder $e) => $e->whereNull('expires_on')->orWhere('expires_on', '>=', $today()))],
            'zero' => ['label' => __('pos::gift.state.zero'),
                'apply' => fn (Builder $w) => $w->whereIn('status', [GiftCard::ACTIVE, GiftCard::USED])->where('balance', '<=', 0)],
            'expired' => ['label' => __('pos::gift.state.expired'), 'tone' => 'warning',
                'apply' => fn (Builder $w) => $w->where('status', GiftCard::ACTIVE)->where('balance', '>', 0)->whereNotNull('expires_on')->where('expires_on', '<', $today())],
            'blocked' => ['label' => __('pos::gift.state.blocked'), 'tone' => 'danger',
                'apply' => fn (Builder $w) => $w->where('status', GiftCard::BLOCKED)],
            'closed' => ['label' => __('pos::gift.state.closed'),
                'apply' => fn (Builder $w) => $w->whereIn('status', [GiftCard::CLOSED, GiftCard::VOID])],
            'pending' => ['label' => __('pos::gift.state.pending'), 'tone' => 'warning',
                'apply' => fn (Builder $w) => $w->where('status', GiftCard::PENDING)],
        ];
    }

    public function credits(Request $request): View
    {
        return $this->index($request, GiftCard::CREDIT);
    }

    /** ⭐ (খ) নতুন কার্ড — তিন পথ: বেচা · বিনামূল্যে · একসাথে অনেক; স্টোর ক্রেডিটে ক্রেতার জমা থেকে */
    public function create(Request $request, string $kind = GiftCard::GIFT): View
    {
        return view('pos::gift-cards.create', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'way' => in_array($request->query('way'), ['sell', 'free', 'bulk'], true) ? PhoneInput::text($request, 'way') : 'sell',
            'moneyAccounts' => $this->moneyAccounts(),
            'customers' => $kind === GiftCard::CREDIT
                ? Customer::query()->inViewedBranch()->active()->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn'])
                : collect(),
            // ⓘ বিক্রির ক্রেতা খোঁজা — ভাউচার আর আদায়ের একই খোঁজার তালিকা ([[PartyRegistry::forPicker()]])
            'buyerOptions' => $kind === GiftCard::CREDIT ? [] : (collect(app(PartyRegistry::class)->forPicker())->firstWhere('type', 'customer')['options'] ?? []),
            'canSell' => (bool) $request->user()?->can('sales.pos'),
            'canManage' => (bool) $request->user()?->can('pos.settings.manage'),
            'steps' => ['500', '1000', '2000', '5000', '10000'],
            'maxBulk' => GiftCardService::BULK_MAX,
        ]);
    }

    public function createCredit(Request $request): View
    {
        return $this->create($request, GiftCard::CREDIT);
    }

    /** ⓘ পুরনো পথ — এক ঘরের বেচা (কাউন্টারের লোক, আগের টেস্টও); নতুন ফর্মও এখানেই আসে `way`-সহ */
    public function sell(Request $request, GiftCardService $cards): RedirectResponse
    {
        $way = PhoneInput::posted($request, 'way', 'sell');
        if ($way === 'free') {
            return $this->giveFree($request, $cards);
        }
        if ($way === 'bulk') {
            return $this->bulk($request, $cards);
        }

        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'money_account_id' => ['required', 'integer', $this->moneyRule()],
            'instrument_no' => ['nullable', 'string', 'max:60'],
            'expires_on' => ['nullable', 'date', 'after:today'],
            'note' => ['nullable', 'string', 'max:300'],
        ] + $this->whoRules());

        // ⭐ ক্রেতা গ্রাহক-তালিকা থেকে বাছা হলে কার্ড তাঁর প্রোফাইলে বসে (গভীর অডিট, ২১ ডিসেম্বর ২০২৬); নাম/ফোন খালি থাকলে তাঁরটাই
        $buyer = filled($data['buyer_customer_id'] ?? null) ? Customer::openInReach((int) $data['buyer_customer_id'], $request->user()) : null; // ⓘ one buyer by key — the person's reach, not the header branch (the walk-in has none)
        $card = $cards->sell((string) $data['amount'], (int) $data['money_account_id'], $buyer, $data['expires_on'] ?? null, $data['note'] ?? null, $data['instrument_no'] ?? null);
        if ($buyer !== null) {
            $data['buyer_name'] = filled($data['buyer_name'] ?? null) ? $data['buyer_name'] : $buyer->name();
            $data['buyer_mobile'] = filled($data['buyer_mobile'] ?? null) ? $data['buyer_mobile'] : $buyer->phone;
        }
        $cards->describe($card, $data, GiftCard::SOLD);
        // ⭐ গোপন কোড একবারই দেখানো — ক্রেতাকে দিন; পরে কেউ দেখতে পায় না
        $pin = $cards->issuePin($card);

        return redirect()->route('pos.gift_cards', ['code' => $card->code])->with('status', __('pos::gift.sold_pin', ['code' => $card->code, 'pin' => $pin]));
    }

    private function giveFree(Request $request, GiftCardService $cards): RedirectResponse
    {
        abort_unless($request->user()?->can('pos.settings.manage'), 403);
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'reason' => ['required', 'string', 'max:300'],
            'expires_on' => ['nullable', 'date', 'after:today'],
        ] + $this->whoRules());

        $card = $cards->giveFree((string) $data['amount'], (string) $data['reason'], $data['expires_on'] ?? null, $data, $request->user());
        $key = $card->status === GiftCard::PENDING ? 'pos::gift.free_waiting' : 'pos::gift.free_given';

        return redirect()->route('pos.gift_cards.show', $card->public_id)->with('status', __($key, ['code' => $card->code]));
    }

    private function bulk(Request $request, GiftCardService $cards): RedirectResponse
    {
        $data = $request->validate([
            'count' => ['required', 'integer', 'min:2', 'max:'.GiftCardService::BULK_MAX],
            'amount' => ['required', 'string', 'max:20'],
            'money_account_id' => ['required', 'integer', $this->moneyRule()],
            'instrument_no' => ['nullable', 'string', 'max:60'],
            'expires_on' => ['nullable', 'date', 'after:today'],
        ] + $this->whoRules());

        $made = $cards->bulk((int) $data['count'], (string) $data['amount'], (int) $data['money_account_id'], $data['expires_on'] ?? null, $data, $data['instrument_no'] ?? null);

        // ⓘ নম্বর আর কোড একবারই — পরের পাতায় ছাপার জন্য; সেশনে কেবল এই এক অনুরোধ পর্যন্ত
        return redirect()->route('pos.gift_cards', ['q' => $made['batch']])
            ->with('status', __('pos::gift.bulk_made', ['count' => count($made['cards']), 'batch' => $made['batch']]))
            ->with('bulk_cards', $made['cards']);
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

    /** ⭐ (গ) কার্ডের নিজের পাতা — ব্যালান্স, নড়াচড়ার খাতা, আর কাজ */
    public function show(Request $request, string $card): View
    {
        $card = $this->card($card);
        $moves = GiftCardMove::query()->where('gift_card_id', $card->id)->latest('id')
            ->paginate(PerPage::of())->withQueryString();

        return view('pos::gift-cards.show', [
            'menu' => $this->menu->forUser($request->user()),
            'card' => $card,
            'moves' => $moves,
            'moneyAccounts' => $this->moneyAccounts(),
            'canSell' => (bool) $request->user()?->can('sales.pos'),
            'canManage' => (bool) $request->user()?->can('pos.settings.manage'),
        ]);
    }

    public function reload(Request $request, string $card, GiftCardService $cards): RedirectResponse
    {
        $card = $this->card($card);
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'money_account_id' => ['required', 'integer', $this->moneyRule()],
            'instrument_no' => ['nullable', 'string', 'max:60'],
        ]);
        $cards->reload($card, (string) $data['amount'], (int) $data['money_account_id'], $data['instrument_no'] ?? null);

        return back()->with('status', __('pos::gift.reloaded', ['code' => $card->code]));
    }

    public function block(Request $request, string $card, GiftCardService $cards): RedirectResponse
    {
        $card = $this->card($card);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $cards->block($card, (string) $data['reason']);

        return back()->with('status', __('pos::gift.blocked', ['code' => $card->code]));
    }

    public function unblock(string $card, GiftCardService $cards): RedirectResponse
    {
        $card = $this->card($card);
        $cards->unblock($card);

        return back()->with('status', __('pos::gift.unblocked', ['code' => $card->code]));
    }

    public function close(Request $request, string $card, GiftCardService $cards): RedirectResponse
    {
        $card = $this->card($card);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:300'],
            'money_account_id' => ['nullable', 'integer', $this->moneyRule()],
            'instrument_no' => ['nullable', 'string', 'max:60'],
        ]);
        $cards->close($card, isset($data['money_account_id']) ? (int) $data['money_account_id'] : null, (string) $data['reason'], $data['instrument_no'] ?? null);

        return back()->with('status', __('pos::gift.closed', ['code' => $card->code]));
    }

    public function pin(string $card, GiftCardService $cards): RedirectResponse
    {
        $card = $this->card($card);
        abort_unless(in_array($card->status, [GiftCard::ACTIVE, GiftCard::USED, GiftCard::BLOCKED], true), 422);
        $pin = $cards->issuePin($card);
        $card->auditAction('gift_card_pin_reset', __('pos::gift.audit', ['code' => $card->code, 'amount' => (string) $card->balance]));

        return back()->with('status', __('pos::gift.pin_new', ['code' => $card->code, 'pin' => $pin]));
    }

    public function transfer(Request $request, string $card, GiftCardService $cards): RedirectResponse
    {
        $card = $this->card($card);
        $data = $request->validate([
            'to_code' => ['required', 'string', 'max:24'],
            'amount' => ['nullable', 'string', 'max:20'],
        ]);
        $to = $cards->transfer($card, (string) $data['to_code'], $data['amount'] ?? null);

        return redirect()->route('pos.gift_cards.show', $to->public_id)->with('status', __('pos::gift.moved', ['from' => $card->code, 'to' => $to->code]));
    }

    public function resend(Request $request, string $card, GiftCardService $cards): RedirectResponse
    {
        $card = $this->card($card);
        $data = $request->validate(['channel' => ['required', Rule::in(['sms', 'email'])]]);
        $cards->resend($card, (string) $data['channel']);

        return back()->with('status', __('pos::gift.resent', ['code' => $card->code]));
    }

    /** ⭐ ছাপার কার্ড — নম্বর, বারকোড, QR, মূল্য, মেয়াদ, বার্তা (গোপন কোড নয়) */
    /**
     * ⭐ বিলে বেচা গিফট কার্ডের স্লিপ — কাউন্টারে বিলের পরে "গিফট কার্ড ছাপুন" (CO/মালিক, ২০ ডিসেম্বর ২০২৬)। ⓘ গোপন কোড কেবল প্রথমবার —
     * রসিদে আগে এসে থাকলে এখানে ঢাকা ([[CounterGiftCards::receiptCards()]]); বিল দেখার শাখার বাইরে হলে ৪০৪।
     */
    public function billSlip(string $invoice): View
    {
        $bill = SalesInvoice::query()->where('public_id', $invoice)->firstOrFail();
        $rows = app(CounterGiftCards::class)->receiptCards((int) $bill->id);
        $cards = GiftCard::query()->whereIn('code', array_column($rows, 'code'))->get()->keyBy('code');
        foreach ($cards as $card) {
            $card->auditAction('printed', __('pos::gift.audit', ['code' => $card->code, 'amount' => (string) $card->balance]));
        }

        return view('pos::gift-cards.bill-slip', [
            'invoice' => $bill,
            'cards' => array_values(array_filter(array_map(fn (array $r) => isset($cards[$r['code']]) ? ['card' => $cards[$r['code']], 'pin' => $r['pin']] : null, $rows))),
        ]);
    }

    public function print(string $card): View
    {
        $card = $this->card($card);
        // ⛔ চালু নয় এমন কার্ড ছাপা হয় না — কাগজে "বাতিল" লেখার জায়গা নেই, ছাপলে চালু কার্ডের মতোই দেখায় ([[GiftCard::printable()]])
        abort_unless($card->printable(), 409, __('pos::gift.print_not_live'));
        $card->auditAction('printed', __('pos::gift.audit', ['code' => $card->code, 'amount' => (string) $card->balance]));

        return view('pos::gift-cards.print', ['card' => $card]);
    }

    /**
     * ⭐ (ঙ) দায়ের হিসাব — খোলা কার্ডের বাকি (ধরন আর বয়স ধরে), মেয়াদ পেরোনো বাকি (আয়ে যাওয়ার অপেক্ষা), খাতার ২১৫১-এর সাথে মিল,
     *   আর সময়ের ভেতরে বেচা / খরচ / মেয়াদ শেষের আয়। ⓘ IFRS 15 B44–B47: কার্ডের টাকা দায়, খরচে আয়; না-খরচ অংশ মেয়াদ শেষে আয়ে।
     */
    public function liability(Request $request): View
    {
        $from = $this->dateOr($request->query('from'), now()->startOfMonth()->toDateString());
        $to = $this->dateOr($request->query('to'), today()->toDateString());
        $open = fn () => GiftCard::query()->inViewedBranch()->whereIn('status', [GiftCard::ACTIVE, GiftCard::USED, GiftCard::BLOCKED])->where('balance', '>', 0);

        $byKind = [];
        foreach ([GiftCard::GIFT, GiftCard::CREDIT] as $k) {
            $byKind[$k] = ['count' => $open()->where('kind', $k)->count(), 'balance' => (string) $open()->where('kind', $k)->sum('balance')];
        }

        $ages = ['0_90' => [0, 90], '91_180' => [91, 180], '181_365' => [181, 365], 'over_365' => [366, null]];
        $ageRows = [];
        foreach ($ages as $key => [$min, $max]) {
            $w = $open()->where('created_at', '<=', now()->subDays($min)->endOfDay());
            if ($max !== null) {
                $w->where('created_at', '>', now()->subDays($max + 1)->endOfDay());
            }
            $ageRows[] = ['key' => $key, 'count' => (clone $w)->count(), 'balance' => (string) (clone $w)->sum('balance')];
        }

        $expired = GiftCard::query()->inViewedBranch()->where('kind', GiftCard::GIFT)->whereIn('status', [GiftCard::ACTIVE, GiftCard::BLOCKED])
            ->where('balance', '>', 0)->whereNotNull('expires_on')->where('expires_on', '<', today()->toDateString());

        $cardIds = fn () => GiftCard::query()->inViewedBranch()->select('id');
        $period = fn (array $kinds) => (string) GiftCardMove::query()->whereIn('gift_card_id', $cardIds())->whereIn('kind', $kinds)
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->sum('amount');
        $issuedAll = (string) GiftCardMove::query()->whereIn('gift_card_id', GiftCard::query()->inViewedBranch()->where('kind', GiftCard::GIFT)->select('id'))
            ->whereIn('kind', [GiftCardMove::ISSUE, GiftCardMove::RELOAD])->sum('amount');
        $brokeAll = (string) GiftCardMove::query()->whereIn('gift_card_id', GiftCard::query()->inViewedBranch()->where('kind', GiftCard::GIFT)->select('id'))
            ->where('kind', GiftCardMove::BREAKAGE)->sum('amount');

        $book = StandardChart::find(StandardChart::GIFT_CARD_LIABILITY)?->balanceInView() ?? '0';
        $book = bccomp($book, '0', 4) < 0 ? bcmul($book, '-1', 4) : $book;
        $cardsTotal = bcadd($byKind[GiftCard::GIFT]['balance'], $byKind[GiftCard::CREDIT]['balance'], 4);

        return view('pos::gift-cards.liability', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from,
            'to' => $to,
            'byKind' => $byKind,
            'ageRows' => $ageRows,
            'expiredCount' => (clone $expired)->count(),
            'expiredBalance' => (string) (clone $expired)->sum('balance'),
            'flow' => [
                'issued' => $period([GiftCardMove::ISSUE, GiftCardMove::RELOAD]),
                'spent' => $period([GiftCardMove::REDEEM]),
                'refunded' => $period([GiftCardMove::REFUND]),
                'breakage' => $period([GiftCardMove::BREAKAGE]),
            ],
            'breakageRate' => bccomp($issuedAll, '0', 4) > 0 ? bcdiv(bcmul($brokeAll, '100', 4), $issuedAll, 2) : '0',
            'book' => $book,
            'cardsTotal' => $cardsTotal,
            'canManage' => (bool) $request->user()?->can('pos.settings.manage'),
        ]);
    }

    public function breakage(GiftCardService $cards): RedirectResponse
    {
        $done = $cards->breakage();

        return back()->with('status', __('pos::gift.breakage_done', ['count' => $done['count'], 'amount' => Money::format($done['amount'], 2)]));
    }

    private function card(string $publicId): GiftCard
    {
        return GiftCard::query()->inViewedBranch()->with('customer')->where('public_id', $publicId)->firstOrFail();
    }

    /** @return Collection<int, Account> */
    private function moneyAccounts(): Collection
    {
        return Account::query()->whereIn('money_kind', Account::MONEY_KINDS)->where('is_group', false)->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn']);
    }

    private function moneyRule(): Exists
    {
        return Rule::exists('accounts', 'id')->where('company_id', CompanyContext::id())->whereIn('money_kind', Account::MONEY_KINDS);
    }

    /** @return array<string, list<string>> */
    private function whoRules(): array
    {
        return [
            'buyer_customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', CompanyContext::id())],
            'buyer_name' => ['nullable', 'string', 'max:120'],
            'buyer_mobile' => ['nullable', 'string', 'max:20'],
            'buyer_email' => ['nullable', 'email', 'max:160'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'recipient_mobile' => ['nullable', 'string', 'max:20'],
            'recipient_email' => ['nullable', 'email', 'max:160'],
            'message' => ['nullable', 'string', 'max:500'],
            'delivery' => ['nullable', 'in:'.implode(',', GiftCard::DELIVERIES)],
        ];
    }

    private function dateOr(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : $fallback;
    }
}
