<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\Bulletin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** ⭐ সার্ভিসের ফাঁক ২৩৪ — মডেলের সার্ভিস বুলেটিন: তালিকা, নতুন, চালু/বন্ধ (অনুমতি service.technician.manage) */
final class BulletinController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.technician.manage')];
    }

    public function index(Request $request): View
    {
        $term = trim(PhoneInput::text($request, 'q', ''));
        $filters = Columns::set([
            Columns::is('state', (string) __('service::field.status'), 'is_active', ['1' => (string) __('service::field.active'), '0' => (string) __('service::field.bulletin_is_off')]),
            Columns::is('make', (string) __('service::field.brand'), 'brand', Bulletin::query()->whereNotNull('brand')->where('brand', '!=', '')->distinct()->orderBy('brand')->pluck('brand', 'brand')->all()),
        ]);
        $list = Bulletin::query()->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', '%'.$term.'%')
            ->orWhere('model_match', 'like', '%'.$term.'%')->orWhere('brand', 'like', '%'.$term.'%')->orWhere('body', 'like', '%'.$term.'%')));
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at', by: 'created_by'));
        $filters->apply($list, $request);

        return view('service::bulletin.index', [
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'menu' => $this->menu->forUser($request->user()),
            'bulletins' => $list->tap(fn ($q) => HeaderSort::offer($q, 'created_at', null))->orderByDesc('is_active')->latest('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'brand' => ['nullable', 'string', 'max:60'],
            'model_match' => ['required', 'string', 'min:2', 'max:80'],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
        ]);
        Bulletin::query()->create([...$data, 'is_active' => true, 'created_by' => $request->user()?->id]);

        return redirect()->route('service.bulletin.index')->with('saved', __('service::message.bulletin_saved'));
    }

    public function toggle(Bulletin $bulletin): RedirectResponse
    {
        $bulletin->forceFill(['is_active' => ! $bulletin->is_active])->save();

        return redirect()->route('service.bulletin.index')->with('saved', __('service::message.bulletin_saved'));
    }
}
