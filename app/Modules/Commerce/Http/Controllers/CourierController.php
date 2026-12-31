<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\ShopCourierKey;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\ZoneRate;
use App\Modules\Commerce\Services\Shipments;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
            // Gap 80: shops that may carry their own keys, and which already do
            'shops' => Storefront::query()->orderBy('code')->get(),
            'shopKeys' => ShopCourierKey::query()->get(['storefront_id', 'courier_id'])->mapWithKeys(fn (ShopCourierKey $k) => [$k->storefront_id.'-'.$k->courier_id => true])->all(),
            'zones' => DeliveryZone::query()->with('rates')->orderBy('name')->get(),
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

    /** ⭐ সংযোগ পরীক্ষা — সংরক্ষিত চাবিতে কুরিয়ারকে জিজ্ঞেস; কোনো পার্সেল ছাড়া, কিছুই বদলায় না */
    public function check(Shipments $shipments, string $courier): RedirectResponse
    {
        $account = CourierAccount::query()->where('courier', $courier)->firstOrFail();

        return back()->with('connection', ['of' => $courier] + $shipments->driver($courier)->check($account)->toArray());
    }

    /**
     * ⭐ কুরিয়ারের শহর/জোন/এলাকার তালিকা (JSON) — জোনের পাতায় নাম দেখে বাছা ([[courier-places.js]])।
     * ⓘ তালিকা খুব কম বদলায়, তাই এক দিন রাখা; ফাঁকা উত্তর রাখা হয় না।
     */
    public function places(Request $request, Shipments $shipments, string $courier): JsonResponse
    {
        $data = $request->validate(['level' => ['required', Rule::in(['city', 'zone', 'area'])], 'parent' => ['nullable', 'integer', 'min:1']]);
        $account = CourierAccount::query()->where('courier', $courier)->first();

        if ($account === null) {
            return response()->json(['places' => []]);
        }

        $parent = isset($data['parent']) ? (int) $data['parent'] : null;
        $key = implode('.', ['commerce.places', $account->company_id, $courier, $account->sandbox ? 's' : 'l', $data['level'], $parent ?? 0]);
        $places = Cache::get($key);

        if (! is_array($places)) {
            $places = rescue(fn () => $shipments->driver($courier)->places($account, $data['level'], $parent), [], false);

            if ($places !== []) {
                Cache::put($key, $places, now()->addDay());
            }
        }

        return response()->json(['places' => $places]);
    }

    /**
     * Gap 80: one shop's own keys at a courier the company has set up. Blank = keep; "remove" = back to the company's keys.
     * ⛔ Keys only in the encrypted column; never shown back.
     */
    public function saveShopKeys(Request $request, string $courier, int $storefront): RedirectResponse
    {
        abort_unless(in_array($courier, CourierAccount::OUTSIDE, true), 404);
        $shop = Storefront::query()->findOrFail($storefront);
        $account = CourierAccount::query()->where('courier', $courier)->first();

        if ($account === null) {
            throw ValidationException::withMessages(['courier' => __('commerce::shipment.shop_keys.no_account')]);
        }

        $existing = ShopCourierKey::query()->where('storefront_id', $shop->id)->where('courier_id', $account->id)->first();

        if ($request->boolean('remove')) {
            $existing?->delete();

            return back()->with('saved', __('commerce::shipment.shop_keys.removed', ['shop' => $shop->name()]));
        }

        $rules = [];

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

        ShopCourierKey::query()->updateOrCreate(['storefront_id' => $shop->id, 'courier_id' => $account->id], [
            'company_id' => CompanyContext::id(),
            'credentials' => $credentials,
            'created_by' => $existing?->created_by ?? $request->user()?->id,
        ]);

        return back()->with('saved', __('commerce::shipment.shop_keys.saved', ['shop' => $shop->name()]));
    }

    public function saveZone(Request $request, ?DeliveryZone $zone = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('commerce_delivery_zones', 'name')
                ->where('company_id', CompanyContext::id())->ignore($zone?->id)],
            'areas' => ['required', 'string', 'max:4000'],
            'courier' => ['nullable', Rule::in(CourierAccount::OUTSIDE)],
            'city_ref' => ['nullable', 'integer', 'min:1'],
            'zone_ref' => ['nullable', 'integer', 'min:1'],
            'area_ref' => ['nullable', 'integer', 'min:1'],
            'charge' => ['required', 'numeric', 'min:0', 'max:999999'],
            'days' => ['required', 'integer', 'min:0', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
            // ⭐ গ্যাপ ৫৬ — প্রতি লাইনে "মাল=চার্জ"
            'rates' => ['nullable', 'string', 'max:1000'],
            // ⭐ গ্যাপ ৬৬ — প্রতি লাইনে "গ্রাম=চার্জ"
            'weight_rates' => ['nullable', 'string', 'max:1000'],
        ]);

        $rates = [ZoneRate::GOODS => $this->parseRates((string) ($data['rates'] ?? ''), (string) $data['charge'], 'rates'),
            ZoneRate::WEIGHT => $this->parseRates((string) ($data['weight_rates'] ?? ''), (string) $data['charge'], 'weight_rates')];
        unset($data['rates'], $data['weight_rates']);
        $values = ['is_active' => $request->boolean('is_active')] + $data;

        DB::transaction(function () use ($zone, $values, $rates): void {
            if ($zone === null) {
                $zone = DeliveryZone::query()->create($values + ['company_id' => CompanyContext::id()]);
            } else {
                $zone->update($values);
            }

            // ⓘ ধাপ মুছে নতুন করে নয় — বদলানোগুলো বদল, বাদগুলো মোছা (প্রতিটা অডিটে)
            $keep = [];

            foreach ($rates as $basis => $steps) {
                foreach ($steps as $from => $charge) {
                    $row = ZoneRate::query()->where('zone_id', $zone->id)->where('basis', $basis)->where('goods_from', $from)->first()
                        ?? new ZoneRate(['company_id' => $zone->company_id, 'zone_id' => $zone->id, 'basis' => $basis, 'goods_from' => $from]);
                    $row->charge = $charge;
                    $row->save();
                    $keep[] = $row->id;
                }
            }

            ZoneRate::query()->where('zone_id', $zone->id)->whereNotIn('id', $keep)->get()->each->delete();
        });

        return back()->with('saved', __('commerce::shipment.zone_saved'));
    }

    /**
     * ⭐ গ্যাপ ৫৬ — "মাল=চার্জ" লাইন পড়া; ভুল লাইন, একই অঙ্ক দুবার, বা মূল চার্জের কম চার্জ ফেরত (কম = ছাড়, তা সইয়ে)।
     *
     * @return array<string, string> goods_from => charge
     */
    private function parseRates(string $text, string $base, string $field = 'rates'): array
    {
        $out = [];
        $refuse = fn (string $key, array $with = []) => ValidationException::withMessages([$field => __('commerce::zone_rates.refuse.'.$key, $with)]);

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (preg_match('/^(\d{1,9}(?:\.\d{1,2})?)\s*=\s*(\d{1,6}(?:\.\d{1,2})?)$/', $line, $m) !== 1 || bccomp($m[1], '0', 4) <= 0) {
                throw $refuse('line', ['line' => mb_substr($line, 0, 40)]);
            }

            $from = bcadd($m[1], '0', 4);

            if (isset($out[$from])) {
                throw $refuse('twice', ['from' => $m[1]]);
            }

            if (bccomp($m[2], $base, 4) < 0) {
                throw $refuse('below_base', ['charge' => $m[2]]);
            }

            $out[$from] = bcadd($m[2], '0', 4);
        }

        if (count($out) > ZoneRate::MAX_PER_ZONE) {
            throw $refuse('too_many', ['n' => ZoneRate::MAX_PER_ZONE]);
        }

        return $out;
    }

    /** ⓘ কার্ড বা MFS পদ্ধতি, settlement-এর খাতসহ — COD-এর টাকা ঐ পদ্ধতির clearing খাতে @return Collection<int, PaymentMethod> */
    private function methods(): Collection
    {
        return PaymentMethod::query()->whereIn('kind', PaymentMethod::SETTLES_LATER)->whereNotNull('account_id')
            ->where('is_active', true)->orderBy('code')->get();
    }
}
