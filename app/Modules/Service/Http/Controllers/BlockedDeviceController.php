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
use App\Modules\Service\Models\BlockedDevice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১১২ — আটকানো যন্ত্রের তালিকা: দেখা, যোগ, সরানো (অনুমতি service.settings.manage); সব বদল খাতায়।
 */
final class BlockedDeviceController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.settings.manage')];
    }

    public function index(Request $request): View
    {
        $q = BlockedDevice::normal(PhoneInput::text($request, 'q', ''));

        $filters = Columns::set([
            Columns::between(__('core.list_filter.date'), 'created_at'),
            Columns::is('reason', (string) __('service::field.blocked_reason'), 'reason', (array) __('service::field.blocked_reason_is')),
        ]);
        $list = BlockedDevice::query()->when($q !== '', fn ($w) => $w->where('code', 'like', '%'.$q.'%'));
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, by: 'created_by'));
        $filters->apply($list, $request);

        return view('service::blocked.index', [
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $list->tap(fn ($q) => HeaderSort::offer($q, 'created_at', null))->latest('id')->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60'],
            'reason' => ['required', Rule::in(BlockedDevice::REASONS)],
            'reported_by' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $code = BlockedDevice::normal($data['code']);
        $request->validate(['code' => [function (string $a, $v, \Closure $fail) use ($code): void {
            if (strlen($code) < 5) {
                $fail(__('service::validation.blocked_code_short'));
            } elseif (BlockedDevice::query()->where('code', $code)->exists()) {
                $fail(__('service::validation.blocked_code_exists'));
            }
        }]]);
        $row = BlockedDevice::query()->create([...$data, 'code' => $code, 'created_by' => $request->user()?->id]);
        $row->auditAction('blocked', $code);

        return redirect()->route('service.blocked.index')->with('saved', __('service::message.blocked_added', ['code' => $code]));
    }

    public function destroy(Request $request, BlockedDevice $device): RedirectResponse
    {
        $request->validate(['why' => ['required', 'string', 'max:300']]);
        $device->auditAction('unblocked', PhoneInput::posted($request, 'why'));
        $device->delete();

        return redirect()->route('service.blocked.index')->with('saved', __('service::message.blocked_removed', ['code' => $device->code]));
    }
}
