<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Actor;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Customer\Models\Customer;
use App\Modules\Restaurant\Models\GuestProfile;
use App\Modules\Restaurant\Support\RestaurantLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ অতিথি ব্যবস্থাপনা — গ্রাহকের খাতার মানুষটার রেস্টুরেন্টের কথা: খাবারের ধরন, অ্যালার্জি, পছন্দ, বসার জায়গা।
 * ⓘ একজন গ্রাহকের একটাই অতিথি-খাতা (কোম্পানিতে এক) — আবার "নতুন" দিলে আগেরটাই খোলে।
 */
class GuestController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.guest.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        // ⭐ ABOS-এর তালিকার ছাঁচ — খাবারের ধরন আর অ্যালার্জি ধরে গোনা ছাঁকনি ([[Panel::of()]]); চাবি আগের মতোই (`diet`, `allergy`)
        $set = new FilterSet([
            RestaurantLists::choice('diet', __('restaurant::screen.gu_diet'), collect(GuestProfile::DIETS)->mapWithKeys(fn ($d) => [$d => __('restaurant::screen.gu_diet_is.'.$d)])->all(), 'diet', 'green', '🥗'),
            RestaurantLists::choice('allergy', __('restaurant::screen.gu_allergies'), ['1' => __('restaurant::screen.gu_with_allergy')], 'allergies', 'red', '!',
                fn ($b, string $v) => $b->whereNotNull('allergies')->where('allergies', '!=', '')),
        ]);
        $base = fn () => GuestProfile::query()
            ->when($q !== '', fn ($b) => $b->whereHas('customer', fn ($c) => $c->where(fn ($w) => $w
                ->where('name_en', 'like', "%{$q}%")->orWhere('name_bn', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))));
        $query = $base()->with('customer');
        $set = $set->plus(Standard::facets($base(), dates: 'created_at', of: ['customer_id'], by: 'created_by'));
        $set->apply($query, $request);
        $sort = RestaurantLists::sort($query, $request, ['recent' => fn ($b) => $b->latest('updated_at'), 'oldest' => fn ($b) => $b->oldest('updated_at')]);
        $guests = $query->paginate(PerPage::of())->withQueryString();

        return view('restaurant::guest.index', ['menu' => $this->menu->forUser($request->user()), 'guests' => $guests, 'q' => $q,
            'sort' => $sort, 'filters' => Panel::of($set, $base, $request)]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        return $this->form($request, new GuestProfile(['diet' => 'any']));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        GuestProfile::query()->updateOrCreate(['customer_id' => $data['customer_id']], [...$data, 'created_by' => Actor::userId()]);

        return redirect()->route('restaurant.guest.index')->with('saved', __('restaurant::message.saved'));
    }

    public function edit(Request $request, GuestProfile $guest): View
    {
        return $this->form($request, $guest);
    }

    public function update(Request $request, GuestProfile $guest): RedirectResponse
    {
        $guest->update($this->validated($request, $guest));

        return redirect()->route('restaurant.guest.index')->with('saved', __('restaurant::message.saved'));
    }

    private function form(Request $request, GuestProfile $guest): View
    {
        $customers = $guest->exists ? [] : Customer::query()->inViewedBranch()->where('is_active', true)->orderBy('name_en')->limit(2000)->get()
            ->map(fn (Customer $c) => ['id' => $c->id, 'label' => $c->name(), 'hint' => (string) $c->phone, 'find' => mb_strtolower($c->name().' '.$c->phone.' '.$c->code)])
            ->all();

        return view('restaurant::guest.form', ['menu' => $this->menu->forUser($request->user()), 'guest' => $guest, 'customers' => $customers]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?GuestProfile $guest): array
    {
        $rules = [
            'diet' => ['nullable', Rule::in(GuestProfile::DIETS)],
            'allergies' => ['nullable', 'string', 'max:300'],
            'likes' => ['nullable', 'string', 'max:300'],
            'seating' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
        if ($guest === null) {
            $rules['customer_id'] = ['required', 'integer', Rule::in(Customer::query()->inViewedBranch()->pluck('id')->all())];
        }

        return $request->validate($rules);
    }
}
