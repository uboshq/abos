<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * কুরিয়ার বসানো আর ডেলিভারির জোন — D4 (20 Dec 2026)। চাবি `commerce.shop.manage`।
 *
 * ⛔ চাবি একবার লেখা হয়, আর কখনো দেখানো হয় না; ফাঁকা রেখে সংরক্ষণ করলে আগেরটাই থাকে।
 * ⓘ খবরের ঠিকানা (webhook URL) এই পাতায় দেখানো হয় — কুরিয়ারের পোর্টালে বসাতে হয়; "নতুন ঠিকানা" দিলে পুরনোটা বাতিল।
 */
final class CourierController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:commerce.shop.manage')];
    }

    public function index(Request $request): View
    {
        return view('commerce::courier.index', [
            'menu' => $this->menu->forUser($request->user()),
            'couriers' => CourierAccount::query()->orderBy('courier')->get()->keyBy('courier'),
            'methods' => $this->methods()->mapWithKeys(fn (PaymentMethod $m) => [$m->id => $m->code.' · '.$m->name()])->all(),
            'fields' => CourierAccount::FIELDS,
            'zones' => DeliveryZone::query()->orderBy('name')->get(),
        ]);
    }

    public function save(Request $request, string $courier): RedirectResponse
    {
        abort_unless(in_array($courier, CourierAccount::COURIERS, true), 404);

        $existing = CourierAccount::query()->where('courier', $courier)->first();
        $rules = [
            'payment_method_id' => ['required', 'integer', Rule::in($this->methods()->pluck('id')->all())],
            'sandbox' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'new_hook' => ['nullable', 'boolean'],
        ];

        foreach (CourierAccount::FIELDS[$courier] as $field) {
            $rules['credentials.'.$field] = [$existing === null ? 'required' : 'nullable', 'string', 'max:4000'];
        }

        $data = $request->validate($rules);
        $credentials = $existing?->credentials ?? [];

        foreach (CourierAccount::FIELDS[$courier] as $field) {
            $value = trim((string) ($data['credentials'][$field] ?? ''));

            if ($value !== '') {
                $credentials[$field] = $value;
            }
        }

        CourierAccount::query()->updateOrCreate(['company_id' => CompanyContext::id(), 'courier' => $courier], [
            'payment_method_id' => (int) $data['payment_method_id'],
            'credentials' => $credentials,
            'hook_token' => ($existing === null || $request->boolean('new_hook')) ? Str::random(40) : $existing->hook_token,
            'sandbox' => $request->boolean('sandbox'),
            'is_active' => $request->boolean('is_active'),
            'created_by' => $existing?->created_by ?? $request->user()?->id,
        ]);

        return back()->with('saved', __('commerce::shipment.courier_saved'));
    }

    public function saveZone(Request $request, ?DeliveryZone $zone = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('commerce_delivery_zones', 'name')
                ->where('company_id', CompanyContext::id())->ignore($zone?->id)],
            'areas' => ['required', 'string', 'max:4000'],
            'courier' => ['nullable', Rule::in(CourierAccount::COURIERS)],
            'city_ref' => ['nullable', 'integer', 'min:1'],
            'zone_ref' => ['nullable', 'integer', 'min:1'],
            'area_ref' => ['nullable', 'integer', 'min:1'],
            'charge' => ['required', 'numeric', 'min:0', 'max:999999'],
            'days' => ['required', 'integer', 'min:0', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $values = ['is_active' => $request->boolean('is_active')] + $data;

        if ($zone === null) {
            DeliveryZone::query()->create($values + ['company_id' => CompanyContext::id()]);
        } else {
            $zone->update($values);
        }

        return back()->with('saved', __('commerce::shipment.zone_saved'));
    }

    /** ⓘ কার্ড বা MFS পদ্ধতি, settlement-এর খাতসহ — COD-এর টাকা ঐ পদ্ধতির clearing খাতে @return Collection<int, PaymentMethod> */
    private function methods(): Collection
    {
        return PaymentMethod::query()->whereIn('kind', PaymentMethod::SETTLES_LATER)->whereNotNull('account_id')
            ->where('is_active', true)->orderBy('code')->get();
    }
}
