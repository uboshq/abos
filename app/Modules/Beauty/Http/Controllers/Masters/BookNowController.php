<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Masters;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Services\Digital\BookNowLinks;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Beauty digital D6 - the owner's "Book Now" page: per brand, the link to put on Facebook, Instagram, Google, WhatsApp and a QR
 * card, the one line for the salon's own website (the widget), and the last 30 days' online bookings by channel.
 */
final class BookNowController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu, private readonly BookNowLinks $links) {}

    public function index(Request $request): View
    {
        $brands = Brand::query()->where('active', true)->orderBy('name_en')->get();

        return view('beauty::masters.book-now.index', [
            'menu' => $this->menu->forUser($request->user()),
            'brands' => $brands,
            'links' => $brands->mapWithKeys(fn (Brand $b) => [$b->id => $this->links->links($b)]),
            'snippets' => $brands->mapWithKeys(fn (Brand $b) => [$b->id => $this->links->snippet($b)]),
            'counts' => $brands->mapWithKeys(fn (Brand $b) => [$b->id => $this->links->counts($b)]),
        ]);
    }
}
