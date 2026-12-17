<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\QuoteRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ E2 (1 Jan 2028) — দোকান থেকে চাওয়া দরের তালিকা; দর বদলানো, সই, পাঠানো আর আদেশে রূপান্তর বিক্রয়ের উদ্ধৃতির পর্দায়।
 */
final class QuoteController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:commerce.view')];
    }

    public function index(Request $request): View
    {
        return view('commerce::quote.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => QuoteRequest::query()->with(['storefront', 'customer', 'quotation'])->inViewedBranch()->latest('id')->paginate(50),
            'canOpen' => $request->user()?->can('sales.quotation.view') ?? false,
        ]);
    }
}
