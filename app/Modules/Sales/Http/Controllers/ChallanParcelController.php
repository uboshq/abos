<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\ChallanParcel;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Services\ChallanParcels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/** ⭐ চালানের মাল কুরিয়ারে — চালানের পাতা থেকে (২ জানুয়ারি ২০২৭; [[ChallanParcels]])। চাবি পরিবহনের মতোই চালানের। */
final class ChallanParcelController extends Controller implements HasMiddleware
{
    public function __construct(private readonly ChallanParcels $parcels) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales.challan.create')];
    }

    public function book(Request $request, DeliveryChallan $challan): RedirectResponse
    {
        $data = $request->validate([
            'courier_id' => ['required', 'integer', 'min:1'],
            'zone_id' => ['nullable', 'integer', 'min:1'],
            'cod_invoice_id' => ['nullable', 'integer', 'min:1'],
            'parcel_name' => ['required', 'string', 'max:100'],
            'parcel_phone' => ['required', 'string', 'max:20'],
            'parcel_address' => ['required', 'string', 'min:10', 'max:220'],
            'weight_grams' => ['required', 'integer', 'min:1', 'max:100000'],
            'parcel_note' => ['nullable', 'string', 'max:200'],
            'not_there' => ['nullable', 'boolean'],
        ]);

        foreach (['zone_id', 'cod_invoice_id'] as $key) {
            $data[$key] = isset($data[$key]) ? (int) $data[$key] : null;
        }

        $parcel = $this->parcels->book($challan, $data, $request->boolean('not_there'));

        return back()->with('saved', __('sales::parcel.booked', ['no' => $parcel->consignment_id]));
    }

    public function check(DeliveryChallan $challan, int $parcel): RedirectResponse
    {
        $fresh = $this->parcels->refresh($this->parcelOf($challan, $parcel));
        $this->parcels->bookCod($fresh);

        return back()->with('saved', __('sales::parcel.checked', ['status' => __('sales::parcel.status.'.$fresh->status)]));
    }

    public function cancel(DeliveryChallan $challan, int $parcel): RedirectResponse
    {
        $this->parcels->cancel($this->parcelOf($challan, $parcel));

        return back()->with('saved', __('sales::parcel.cancelled'));
    }

    public function record(Request $request, DeliveryChallan $challan, int $parcel): RedirectResponse
    {
        $data = $request->validate(['tracking' => ['required', 'string', 'max:80']]);
        $this->parcels->recordNumber($this->parcelOf($challan, $parcel), trim($data['tracking']));

        return back()->with('saved', __('sales::parcel.booked', ['no' => trim($data['tracking'])]));
    }

    public function collected(Request $request, DeliveryChallan $challan, int $parcel): RedirectResponse
    {
        $data = $request->validate(['collected' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999']]);
        $this->parcels->recordCollected($this->parcelOf($challan, $parcel), (string) $data['collected']);

        return back()->with('saved', __('sales::parcel.collected_saved'));
    }

    /** ⓘ পার্সেল চালানের ভেতর দিয়ে খোঁজা — চালানের শাখা আর ডিলারের দেয়াল এখানেও খাটে */
    private function parcelOf(DeliveryChallan $challan, int $parcel): ChallanParcel
    {
        return ChallanParcel::query()->where('delivery_challan_id', $challan->id)->findOrFail($parcel);
    }
}
