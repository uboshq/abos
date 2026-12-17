<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Services\SettingsWriter;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট সেটিংস — "শীঘ্রই" থেকে আসল (মালিক, ১৭ ডিসেম্বর ২০২৬); সার্ভিসের পাতার একই নিয়ম ([[SettingsWriter]])।
 * ⛔ মডিউলের সুইচ (`restaurant.enabled`) এখানে নয় — কন্ট্রোল প্যানেলের।
 */
class RestaurantSettingsController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:restaurant.settings.manage')];
    }

    public function edit(Request $request): View
    {
        $rows = [];
        foreach ($this->editable() as $key => $definition) {
            $rows[] = [...$definition, 'key' => $key, 'value' => $this->settings->get($key)];
        }

        return view('restaurant::settings.edit', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows]);
    }

    public function update(Request $request, SettingsWriter $writer): RedirectResponse
    {
        ['changed' => $changed, 'waiting' => $waiting, 'blocked' => $blocked]
            = $writer->apply($this->editable(), (array) $request->input('settings', []), $request->user());

        if ($waiting !== [] || $blocked !== []) {
            session()->flash('setting_waits', array_filter([
                $waiting !== [] ? __('system_admin::settings.change_waits', ['names' => implode(', ', $waiting)]) : null,
                $blocked !== [] ? __('system_admin::settings.change_blocked', ['names' => implode(', ', $blocked)]) : null,
            ]));
        }

        return back()->with('saved', trans_choice('system_admin::settings.saved', $changed, ['count' => $changed]));
    }

    /** @return array<string, array<string, mixed>> */
    private function editable(): array
    {
        return array_filter(
            $this->settings->definitions(),
            fn (array $d, string $key) => ($d['module'] ?? null) === 'restaurant' && ! ($d['menu'] ?? false) && $key !== 'restaurant.enabled',
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
