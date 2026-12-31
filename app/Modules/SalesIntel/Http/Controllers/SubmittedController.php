<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\User;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * জমা দেওয়া রিপোর্ট — নমুনা v4-এর পর্দা ১৮ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * আমার লেখা সব এন্ট্রি, অবস্থা ধরে: খসড়া · অপেক্ষায় · সংশোধনে ফেরত · অনুমোদিত · বাতিল (প্রতিটার সংখ্যাসহ)।
 * ⓘ "আমার" = যিনি লিখেছেন (`created_by`) — SR, ডিস্ট্রিবিউটর বা অফিস, যেই হোন; অন্যের এন্ট্রি এখানে কখনো নয়।
 * ⓘ জমার পর চুপচাপ বদলানো যায় না ([[Entry::isEditable()]]); খসড়া আর ফেরত-আসা এন্ট্রিতেই "ঠিক করুন"।
 * ⓘ "কার কাছে": অপেক্ষায় থাকলে SR-এর উপরের জন (AM), সিদ্ধান্ত হলে যিনি দিলেন।
 */
final class SubmittedController implements HasMiddleware
{
    /** ট্যাব → এন্ট্রির অবস্থা; প্রথমটা নয়, "অপেক্ষায়" খোলে (নমুনা) */
    public const TABS = ['draft' => 'draft', 'waiting' => 'submitted', 'returned' => 'returned', 'approved' => 'approved', 'rejected' => 'rejected'];

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.entry.create')];
    }

    public function index(Request $request): View
    {
        $tab = array_key_exists(PhoneInput::text($request, 'tab'), self::TABS) ? PhoneInput::text($request, 'tab') : 'waiting';
        $term = trim(PhoneInput::text($request, 'q')) ?: null;

        $mine = Entry::query()->where('created_by', $request->user()->id)
            ->when($term, fn ($q) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$term}%")
                ->when(ctype_digit($no = str_ireplace('SI-', '', $term)), fn ($n) => $n->orWhere('id', (int) $no))
                ->orWhereHas('distributor', fn ($d) => $d->where('name', 'like', "%{$term}%"))));

        $counts = [];
        foreach (self::TABS as $key => $status) {
            $counts[$key] = (clone $mine)->where('status', $status)->count();
        }

        $kinds = [];
        foreach (Entry::KINDS as $k) {
            $kinds[$k] = (string) __('sales_intel::message.entry_kind.'.$k);
        }
        $filters = Columns::set([Columns::is('kind', (string) __('sales_intel::field.kind'), 'kind', $kinds)]);

        $list = (clone $mine)->where('status', self::TABS[$tab])->with(['distributor', 'sr.boss']);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'entry_date', picks: ['status' => [__('core.list_filter.status'), 'status', 'sales_intel::message.status.']], by: 'created_by'));
        $filters->apply($list, $request);
        $total = (string) (clone $list)->sum('net_amount');
        $list->tap(fn ($q) => ListSort::apply($q, $request, ['newest' => [['entry_date', 'desc'], ['id', 'desc']], 'oldest' => [['entry_date', 'asc'], ['id', 'asc']], 'amount_high' => ['net_amount', 'desc']]));

        $rows = $list->paginate(PerPage::of())->withQueryString();
        // ⓘ সিদ্ধান্ত যিনি দিলেন — পাতার সারিগুলোর জন্য একবারে
        $deciders = User::query()->whereKey($rows->getCollection()->pluck('decided_by')->filter()->unique()->values()->all())->pluck('name', 'id')->all();

        return view('sales_intel::submitted.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'counts' => $counts,
            'rows' => $rows,
            'deciders' => $deciders,
            'total' => $total,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $term,
        ]);
    }
}
