<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Core\Engines\Prepaid\Holding;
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
        $branches = $this->catalog->branches($brand);
        // packages can be limited to some branches: the list is the chosen branch's (the first one by default)
        $asked = $request->query('branch');
        $row = is_string($asked) ? $branches->first(fn (array $r) => (string) $r['branch']->public_id === $asked) : null;
        $row ??= $branches->first();

        return view('beauty::digital.me-shop', [
            'brand' => $brand,
            'branches' => $branches,
            'branch' => $row['branch'] ?? null,
            'plans' => $row !== null ? $this->orders->plans((int) $row['branch']->id) : [],
            'wallet' => $row !== null ? $this->orders->walletAmounts() : [],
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

    /** A package or membership (the plan's public id) or a wallet load - priced by the Prepaid engine, VAT on the sale day */
    public function buy(Request $request, string $brand): RedirectResponse
    {
        $b = $this->brandOf($request);
        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in([Holding::PACKAGE, Holding::MEMBERSHIP, Holding::WALLET])],
            'plan' => ['nullable', 'required_unless:kind,'.Holding::WALLET, 'string', 'uuid'],
            'amount' => ['nullable', 'required_if:kind,'.Holding::WALLET, 'string', 'max:12'],
            'branch' => ['required', 'string', 'uuid'],
            'website' => ['nullable', 'max:0'],
        ]);
        $row = $this->catalog->branch($b, $data['branch']);
        abort_if($row === null, 404);

        $token = $this->orders->placePrepaid((int) $request->attributes->get('beauty_customer'), (int) $row['branch']->id, $data['kind'],
            $data['plan'] ?? null, $data['amount'] ?? null);

        return redirect()->route('beauty.public.pay', $token);
    }

    private function brandOf(Request $request): Brand
    {
        /** @var Brand $brand */
        $brand = $request->attributes->get('beauty_brand');

        return $brand;
    }
}
