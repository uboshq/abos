<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Services\BillPromotionEngine;
use App\Modules\Promotion\Support\ConditionKind;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Promotion\Support\ScopeKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ Retail মেনুর প্রমোশনের চার পাতা — বান্ডল, হ্যাপি আওয়ার, বিশেষ ছাড়, মার্কডাউন (CO/মালিক, ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ নতুন ইঞ্জিন নয়: প্রতিটা পাতা প্রমোশন মডিউলের অফারগুলোর একটা ছাঁকা তালিকা আর "নতুন" লিংক।
 * ⛔ খোলা-বন্ধ, সই — সবই প্রমোশনের পথে (খসড়া → জমা → অনুমোদন → চালু); এখানে কোনো ছাড় চালু হয় না।
 */
final class RetailPromosController extends Controller implements HasMiddleware
{
    private const PRIVATE = [ScopeKind::CUSTOMER, ScopeKind::PARTY_TYPE];

    private const GOODS = [ScopeKind::PRODUCT, ScopeKind::CATEGORY, ScopeKind::BRAND];

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:promotion.view')];
    }

    public function bundles(Request $request): View
    {
        return $this->page($request, 'bundles', PromotionType::BUNDLE,
            fn (Builder $q) => $q->whereIn('type', array_map(fn (PromotionType $t) => $t->value, BillPromotionEngine::BILL_TYPES)));
    }

    public function happyHours(Request $request): View
    {
        return $this->page($request, 'happy_hours', PromotionType::PERCENT_DISCOUNT,
            fn (Builder $q) => $q->whereHas('conditions', fn ($c) => $c->where('kind', ConditionKind::TIME->value)));
    }

    public function specialDiscounts(Request $request): View
    {
        return $this->page($request, 'special_discounts', PromotionType::PERCENT_DISCOUNT,
            fn (Builder $q) => $q->whereHas('scopes', fn ($s) => $s->whereIn('kind', $this->values(self::PRIVATE))));
    }

    /** ⭐ ক্যাশব্যাক — কেনার পরে স্টোর ক্রেডিট দেওয়া অফার ([[GiftCardService::cashback()]]) */
    public function cashback(Request $request): View
    {
        return $this->page($request, 'cashback', PromotionType::CASHBACK,
            fn (Builder $q) => $q->where('type', PromotionType::CASHBACK->value));
    }

    /** ⭐ স্ট্যাম্প কার্ড, রেফারেল, জন্মদিন — ক্রেতা-দরজাওয়ালা অফার ([[CustomerGates]]) */
    public function stampCards(Request $request): View
    {
        return $this->gated($request, 'stamp_cards', ConditionKind::STAMPS);
    }

    public function referrals(Request $request): View
    {
        return $this->gated($request, 'referrals', ConditionKind::REFERRAL);
    }

    public function birthdayRewards(Request $request): View
    {
        return $this->gated($request, 'birthday_rewards', ConditionKind::BIRTHDAY);
    }

    private function gated(Request $request, string $page, ConditionKind $kind): View
    {
        return $this->page($request, $page, PromotionType::PERCENT_DISCOUNT,
            fn (Builder $q) => $q->whereHas('conditions', fn ($c) => $c->where('kind', $kind->value)));
    }

    /** ⓘ মার্কডাউন = পণ্য/শ্রেণি/ব্র্যান্ডে দাম কমানো, সবার জন্য, সারাদিন — ক্রেতা-বাঁধা বা সময়-বাঁধা নয় */
    public function markdowns(Request $request): View
    {
        return $this->page($request, 'markdowns', PromotionType::PERCENT_DISCOUNT,
            fn (Builder $q) => $q->whereIn('type', [PromotionType::PERCENT_DISCOUNT->value, PromotionType::FIXED_DISCOUNT->value])
                ->whereHas('scopes', fn ($s) => $s->whereIn('kind', $this->values(self::GOODS)))
                ->whereDoesntHave('scopes', fn ($s) => $s->whereIn('kind', $this->values(self::PRIVATE)))
                ->whereDoesntHave('conditions', fn ($c) => $c->where('kind', ConditionKind::TIME->value)));
    }

    /** @param  \Closure(Builder<Promotion>): mixed  $filter */
    private function page(Request $request, string $page, PromotionType $newType, \Closure $filter): View
    {
        // ⭐ ঘরের তালিকার ছাঁচ (মালিক, ১৯ ডিসেম্বর ২০২৬) — অবস্থা ধরে গোনা ছাঁকনি ([[Panel::of()]]) আর কোড/নামে খোঁজা
        $q = trim(str(PhoneInput::posted($request, 'q'))->toString());
        $set = Columns::set([
            Columns::is('status', __('pos::promos.status'), 'status',
                collect(PromotionStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()),
        ]);
        $base = fn () => Promotion::query()->tap($filter)
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('code', 'like', '%'.$q.'%')
                ->orWhere('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')));
        $list = $base()->with('creator');
        $set = $set->plus(Standard::facets($base(), dates: 'starts_on', by: 'created_by'));
        $set->apply($list, $request);
        $rows = $list->tap(fn ($q) => HeaderSort::offer($q, 'starts_on', null))->orderByDesc('starts_on')->orderByDesc('id')
            ->paginate(PerPage::of())->withQueryString();

        return view('pos::promos', [
            'menu' => $this->menu->forUser($request->user()),
            'page' => $page,
            'rows' => $rows,
            'filters' => Panel::of($set, $base, $request),
            'newUrl' => $newType->isBuilt() ? route('promotion.create', ['type' => $newType->value]) : null,
        ]);
    }

    /**
     * @param  list<ScopeKind>  $kinds
     * @return list<string>
     */
    private function values(array $kinds): array
    {
        return array_map(fn (ScopeKind $k) => $k->value, $kinds);
    }
}
