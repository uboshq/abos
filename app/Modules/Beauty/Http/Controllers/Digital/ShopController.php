<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\WebOrder;
use App\Modules\Beauty\Services\Digital\BookingCatalog;
use App\Modules\Beauty\Services\Digital\WebOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Beauty digital D5 - buying on the brand's site, signed in by phone (behind the brand door + RequiresTheProvedPhone).
 * The order is paid at the company gateway through a pay link ([[\App\Modules\Beauty\Services\Digital\PayLinks::openForOrder()]]);
 * nothing is issued before the gateway's own check says paid ([[WebOrders::fulfil()]]).
 */
final class ShopController extends Controller
{
    public function __construct(private readonly WebOrders $orders, private readonly BookingCatalog $catalog) {}

    public function show(Request $request): View
    {
        $brand = $this->brandOf($request);
        $customerId = (int) $request->attributes->get('beauty_customer');

        return view('beauty::digital.me-shop', [
            'brand' => $brand,
            'branches' => $this->catalog->branches($brand),
            'giftCards' => $this->orders->giftCardsOn(),
            'amounts' => $this->orders->giftAmounts(),
            'mine' => WebOrder::query()->where('customer_id', $customerId)->latest('id')->limit(10)->get(),
        ]);
    }

    public function giftCard(Request $request, string $brand): RedirectResponse
    {
        abort_unless($this->orders->giftCardsOn(), 404);
        $b = $this->brandOf($request);
        $data = $request->validate([
            'amount' => ['required', 'string', Rule::in($this->orders->giftAmounts())],
            'branch' => ['required', 'string', 'uuid'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'recipient_phone' => ['nullable', 'string', 'regex:/^\+?[0-9 -]{6,20}$/'],
            'message' => ['nullable', 'string', 'max:200'],
            'website' => ['nullable', 'max:0'],
        ]);
        $row = $this->catalog->branch($b, $data['branch']);
        abort_if($row === null, 404);

        $token = $this->orders->placeGiftCard((int) $request->attributes->get('beauty_customer'), (int) $row['branch']->id, $data['amount'],
            $data['recipient_name'] ?? null, $data['recipient_phone'] ?? null, $data['message'] ?? null);

        return redirect()->route('beauty.public.pay', $token);
    }

    private function brandOf(Request $request): Brand
    {
        /** @var Brand $brand */
        $brand = $request->attributes->get('beauty_brand');

        return $brand;
    }
}
