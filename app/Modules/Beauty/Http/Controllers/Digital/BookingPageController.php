<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Services\Digital\BookingCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Beauty digital (D1) — a brand's public booking pages: pick a branch, then the services and who does them.
 * Free times and the booking itself come next from App\Core\Booking (Availability::slots / Booker::book).
 */
final class BookingPageController extends Controller
{
    public function __construct(private readonly BookingCatalog $catalog) {}

    public function brand(Request $request): View
    {
        $brand = $this->brand_($request);

        return view('beauty::digital.brand', ['brand' => $brand, 'branches' => $this->catalog->branches($brand)]);
    }

    public function branch(Request $request, string $brand, string $branch): View
    {
        $row = preg_match('/^[0-9a-f-]{36}$/i', $branch) === 1 ? $this->catalog->branch($this->brand_($request), $branch) : null;
        abort_if($row === null, 404);
        $b = $this->brand_($request);

        return view('beauty::digital.branch', [
            'brand' => $b,
            'branch' => $row['branch'],
            'profile' => $row['profile'],
            'services' => $this->catalog->services($b, (int) $row['branch']->id),
            'professionals' => $this->catalog->professionals((int) $row['branch']->id),
        ]);
    }

    private function brand_(Request $request): Brand
    {
        /** @var Brand $brand */
        $brand = $request->attributes->get('beauty_brand');

        return $brand;
    }
}
