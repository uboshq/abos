<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Production\Models\ProductionJobWork;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ বাইরে কাজ করানো — কোন কারিগরের কাছে কোন আদেশের মাল, কবে গেল, ফিরল কি না, মজুরি কত (প্রোডাকশন স্যুট, মেনুর সারি)।
 * ⓘ পাঠানো আর ফেরত লেখা আদেশের পাতায় (#job); এই তালিকা সব আদেশ মিলিয়ে, ডিফল্টে কেবল যা এখনো বাইরে।
 * ⓘ লাইন-টেবিল — কোম্পানি আদেশের সারিতে, তাই আদেশের কোম্পানি-স্কোপ দিয়েই ছাঁকা ([[BelongsToCompanyThroughParent]])।
 */
class JobWorkController extends Controller
{
    use SortsLists;

    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $workers = WorkCenter::query()->where('kind', WorkCenter::OUTSIDE)->orderBy('code')->get();

        $set = new FilterSet([
            (new ChoiceFacet('state', __('production::field.status'), [
                'out' => ['label' => __('production::field.job_out'), 'apply' => fn (Builder $q) => $q->where('status', ProductionJobWork::SENT)],
                'back' => ['label' => __('production::field.job_back'), 'apply' => fn (Builder $q) => $q->where('status', ProductionJobWork::RETURNED)],
            ], default: 'out'))->look('amber', '◉'),
            (new ChoiceFacet('worker', __('production::field.job_worker'), $workers->mapWithKeys(fn (WorkCenter $w) => ['w'.$w->id => [
                'label' => $w->code.' · '.$w->name(), 'apply' => fn (Builder $q) => $q->where('work_center_id', $w->id),
            ]])->all()))->look('teal', '◈'),
        ]);

        $base = fn () => ProductionJobWork::query()
            ->whereHas('order')
            ->when(PhoneInput::text($request, 'q') !== '', function (Builder $q) use ($request) {
                $term = '%'.PhoneInput::text($request, 'q').'%';
                $q->where(fn (Builder $w) => $w->where('sent_note', 'like', $term)->orWhere('bill_no', 'like', $term)
                    ->orWhereIn('order_id', ProductionOrder::query()->where('document_no', 'like', $term)->select('id')));
            });

        $query = $base()->with(['order.product', 'workCenter']);
        $set = $set->plus(Standard::facets($base(), dates: 'sent_on', by: 'created_by'));
        $set->apply($query, $request);
        $sort = $this->applySort($query, $request, [
            'sent' => fn ($q) => $q->orderBy('sent_on')->orderBy('id'),
            'recent' => fn ($q) => $q->orderByDesc('id'),
        ]);

        return view('production::jobwork.index', [
            'menu' => $this->menu->forUser($request->user()),
            'jobs' => $query->paginate(PerPage::of())->withQueryString(),
            // ⓘ সর্বমোট — বাছা গোটা তালিকার ফেরত আসা কাজের মজুরি (পাতার নয়); কেবল খরচ দেখার চাবিতে, সারির ঘরের মতোই
            'charges' => $request->user()?->can('inventory.cost.view')
                ? (string) (clone $query)->reorder()->where('status', ProductionJobWork::RETURNED)->sum('charge') : null,
            'filters' => Panel::of($set, $base, $request),
            'q' => $request->query('q'),
            'sort' => $sort,
            'sortOptions' => ['sent' => __('production::field.sort_sent'), 'recent' => __('production::field.sort_recent')],
        ]);
    }
}
