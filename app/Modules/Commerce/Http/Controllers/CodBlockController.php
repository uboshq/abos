<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\CodBlock;
use App\Modules\Commerce\Services\CodBlocks;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ২১ — ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ: বসানো, দেখা, তোলা ([[CodBlocks]])।
 * ⓘ কেবল হেডারের শাখার গ্রাহক; বদলাতে [[commerce.order.manage]]।
 */
final class CodBlockController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly CodBlocks $blocks,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        return view('commerce::cod_block.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => CodBlock::query()->with(['customer', ...Customer::placeVia('customer')])
                ->whereHas('customer', fn ($q) => $q->inViewedBranch())
                ->orderByDesc('is_active')->latest('id')
                ->tap(Standard::on(dates: 'created_at', active: 'is_active', of: ['customer_id'], by: 'created_by', find: ['reason', 'customer']))->paginate(\App\Core\Support\PerPage::of()),
            'canManage' => $request->user()?->can('commerce.order.manage') ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_code' => ['required', 'string', 'max:40'],
            'reason' => ['required', 'string', 'max:300'],
        ]);

        $customer = Customer::query()->inViewedBranch()->where('code', trim((string) $data['customer_code']))->first();
        if ($customer === null) {
            throw ValidationException::withMessages(['customer_code' => __('commerce::cod_block.refuse.no_customer')]);
        }

        $this->blocks->block($customer, trim((string) $data['reason']), $request->user()?->id);

        return back()->with('saved', __('commerce::cod_block.saved'));
    }

    public function destroy(CodBlock $block): RedirectResponse
    {
        abort_unless(Customer::query()->inViewedBranch()->whereKey($block->customer_id)->exists(), 404);
        $this->blocks->lift($block);

        return back()->with('saved', __('commerce::cod_block.lifted'));
    }
}
