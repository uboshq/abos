<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Services\SellerRepeats;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ পুরনো পণ্যের বিক্রেতা — দোকান যাঁদের কাছ থেকে পুরনো ফোন নিয়েছে (পুরনো-পণ্য-বিক্রেতা-পরিকল্পনা, পথ ক; মালিক, ২৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বিক্রেতা একজন গ্রাহকই — আলাদা পক্ষ বা খাতা নেই; "বিক্রেতা" চিহ্ন হাতে বসে না, কেনার কাগজ ([[TradeIn]]) থাকলেই তিনি এই তালিকায়।
 * ⓘ গোনা কেবল হয়ে যাওয়া কেনা আর বদল; বাতিল আর সইয়ের অপেক্ষার কাগজ টাকায় ধরা হয় না।
 * ⛔ শাখা আর ডিলারের দেয়াল মডেলের — অন্য শাখার কেনা এখানে যোগ হয় না। ⛔ NID তালিকায় কেবল শেষ ৪ অঙ্ক।
 */
final class UsedSellerController extends Controller implements HasMiddleware
{
    private const TAKEN = [TradeIn::SPENT, TradeIn::DONE];

    public function __construct(private readonly MenuBuilder $menu, private readonly SellerRepeats $repeats) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos')];
    }

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));

        $list = fn () => Customer::query()->inViewedBranch()
            ->joinSub($this->bought(), 'bought', 'bought.customer_id', '=', 'customers.id')
            ->select('customers.*')
            ->addSelect(['bought.buys', 'bought.paid', 'bought.kept', 'bought.last_on'])
            ->when($q !== '', function (Builder $w) use ($q): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $w->where(fn (Builder $any) => $any->where('customers.name_en', 'like', $like)->orWhere('customers.name_bn', 'like', $like)
                    ->orWhere('customers.code', 'like', $like)->orWhere('customers.phone', 'like', $like)
                    ->orWhereIn('customers.id', TradeIn::query()->where('seller_nid', 'like', $like)->select('customer_id')));
            });

        $filters = Columns::set([
            Columns::between(__('sales::used_seller.last_on'), 'bought.last_on'),
            (new ChoiceFacet('times', __('sales::used_seller.times'), [
                'once' => ['label' => __('sales::used_seller.once'), 'apply' => fn (Builder $w) => $w->where('bought.buys', 1)],
                'again' => ['label' => __('sales::used_seller.again'), 'tone' => 'warning', 'apply' => fn (Builder $w) => $w->where('bought.buys', '>', 1)],
            ]))->look('amber', '●'),
            // ⓘ কেবল সীমা বসানো থাকলে — বন্ধ থাকলে ছাঁকনিও নেই ([[SellerRepeats]])
            ...($this->repeats->limit() === 0 ? [] : [
                (new ChoiceFacet('repeat', __('sales::used_seller.repeat'), [
                    'yes' => ['label' => __('sales::used_seller.repeat_yes'), 'tone' => 'danger', 'apply' => fn (Builder $w) => $this->repeats->onlyRepeated($w)],
                ]))->look('rose', '●'),
            ]),
        ]);
        $query = $list();
        $filters->apply($query, $request);
        ListSort::apply($query, $request, [
            'newest' => ['bought.last_on', 'desc'],
            'oldest' => ['bought.last_on', 'asc'],
            'amount_high' => ['bought.paid', 'desc'],
            'amount_low' => ['bought.paid', 'asc'],
        ], 'customers.id');

        $grand = [
            'paid' => (string) (clone $query)->reorder()->sum('bought.paid'),
            'kept' => (string) (clone $query)->reorder()->sum('bought.kept'),
        ];

        return view('sales::used-seller.index', [
            'menu' => $this->menu->forUser($request->user()),
            'sellers' => $query->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($filters, $list, $request),
            'grand' => $grand,
        ]);
    }

    /** প্রতিজনের পাতা — কাগজ ধরে ধরে কী কেনা হয়েছে; বাতিল আর অপেক্ষারগুলোও দেখা যায়, অবস্থা লেখা */
    public function show(Request $request, int $seller): View
    {
        $trades = fn () => TradeIn::query()->where('customer_id', $seller);
        abort_unless($trades()->exists(), 404);

        return view('sales::used-seller.show', [
            'menu' => $this->menu->forUser($request->user()),
            'seller' => Customer::query()->inViewedBranch()->findOrFail($seller),
            'sum' => $this->bought()->where('customer_id', $seller)->first(),
            'nids' => $trades()->whereNotNull('seller_nid')->distinct()->pluck('seller_nid')->map(TradeIn::maskedNid(...))->unique()->values()->all(),
            'trades' => $trades()->with(['modelProduct', 'grade', 'piece', 'invoice'])
                ->latest('trx_date')->latest('id')->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    /** @return Builder<TradeIn> গ্রাহক ধরে: কতবার, মোট কত, পাওনা হিসেবে রাখা কত, শেষ কবে */
    private function bought(): Builder
    {
        return TradeIn::query()->whereIn('status', self::TAKEN)->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) AS buys, SUM(price) AS paid, SUM(CASE WHEN pay_by = ? THEN price ELSE 0 END) AS kept, MAX(trx_date) AS last_on', ['credit']);
    }
}
