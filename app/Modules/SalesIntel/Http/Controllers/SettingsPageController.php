<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\PhoneInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * সেলস ইন্টেলিজেন্সের সেটিংস — নমুনা v2-এর পর্দা ৬ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ নিজের চাবি `sales_intel.settings.manage` — মডিউলের মেনু কেবল নিজের ঘোষিত চাবি চাইতে পারে ([[ModuleDefinition]]-এর পাহারা); ডিফল্টে কেবল মালিক (সুপার অ্যাডমিন)।
 * ⓘ সুইচগুলো মডিউলের ঘোষিত সেটিং — Control Panel-এর সেটিংসেও একই ঘর; এখানে কেবল নমুনার মতো সাজানো, উদাহরণসহ।
 * ⓘ বদল খাটে পরের এন্ট্রি থেকে — আগের এন্ট্রি বদলায় না।
 */
final class SettingsPageController implements HasMiddleware
{
    public const KEYS = [
        'sales_intel.primary_product_required' => 'bool',
        'sales_intel.free_goods_separate' => 'bool',
        'sales_intel.secondary_product_required' => 'bool',
        'sales_intel.outlet_required' => 'bool',
        'sales_intel.entry_deadline' => 'time',
    ];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.settings.manage')];
    }

    public function edit(Request $request): View
    {
        $values = [];
        foreach (array_keys(self::KEYS) as $key) {
            $values[$key] = $this->settings->get($key);
        }

        return view('sales_intel::settings', ['menu' => $this->menu->forUser($request->user()), 'values' => $values]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate(['sales_intel_entry_deadline' => ['required', 'date_format:H:i']]);

        foreach (self::KEYS as $key => $type) {
            $field = str_replace('.', '_', $key);
            $this->settings->set($key, $type === 'bool' ? $request->boolean($field) : PhoneInput::posted($request, $field));
        }

        return redirect()->route('sales_intel.settings')->with('saved', __('sales_intel::message.settings_saved'));
    }
}
