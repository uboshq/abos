<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\CustomerFlag;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৪ — গ্রাহকের সতর্কতা: জব দেখতে পারলে জবের পাতা থেকে যোগ (খাতায় থাকে);
 *   তালিকা আর সরানো কেবল সেটিংসের অনুমতিতে, কারণ লিখে।
 */
final class CustomerFlagController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:view,job', only: ['store']),
            new Middleware('can:service.settings.manage', only: ['index', 'destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $q = CustomerFlag::normal(PhoneInput::text($request, 'q', ''));

        $filters = Columns::set([
            Columns::between(__('core.list_filter.date'), 'created_at'),
            Columns::is('kind', (string) __('service::field.flag_kind'), 'kind', (array) __('service::field.flag_is')),
        ]);
        $list = CustomerFlag::query()->when($q !== '', fn ($w) => $w->where('phone', 'like', '%'.$q.'%'));
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, by: 'created_by'));
        $filters->apply($list, $request);

        return view('service::flags.index', [
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $list->tap(fn ($q) => HeaderSort::offer($q, 'created_at', null))->latest('id')->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    public function store(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(CustomerFlag::KINDS)],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $phone = CustomerFlag::normal($job->customer_phone);
        if ($phone === '') {
            throw ValidationException::withMessages(['kind' => __('service::validation.flag_no_phone')]);
        }
        $flag = CustomerFlag::query()->firstOrNew(['phone' => $phone, 'kind' => $data['kind']]);
        $flag->fill(['note' => $data['note'] ?? null, 'created_by' => $flag->created_by ?? $request->user()?->id])->save();
        $flag->auditAction('flagged', $data['kind'].' · '.$job->document_no);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.flag_saved'));
    }

    public function destroy(Request $request, CustomerFlag $flag): RedirectResponse
    {
        $request->validate(['why' => ['required', 'string', 'max:300']]);
        $flag->auditAction('unflagged', PhoneInput::posted($request, 'why'));
        $flag->delete();

        return redirect()->route('service.flags.index')->with('saved', __('service::message.flag_removed'));
    }
}
