<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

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
 * ⭐ S5 — সার্ভিসের নিজের সেটিংস পাতা (পরিকল্পনার অংশ ১৩): শর্তাবলি, SMS, SLA-র লক্ষ্য, বিলের সেবা পণ্য, মেরামতের ওয়ারেন্টি,
 *   মনে করানো, কাগজের মাপ। ⓘ সার্ভিসের ম্যানেজারের চাবিতে (`service.settings.manage`) — কন্ট্রোল প্যানেলের চাবি লাগে না।
 * ⛔ মডিউলের সুইচ (`service.enabled`) আর মেনুর সুইচ এখানে নয় — ওগুলো কন্ট্রোল প্যানেলের। ⓘ বসানোর নিয়ম একটাই: [[SettingsWriter]]।
 * ⓘ জব নম্বরের ক্রম শাখা ধরে নম্বর-সিরিজের নিজের পাতায় (JOB ধরন) — এখানে আলাদা করে নয়।
 */
class SettingsController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.settings.manage')];
    }

    public function edit(Request $request): View
    {
        $rows = [];
        foreach ($this->editable() as $key => $definition) {
            $rows[] = [...$definition, 'key' => $key, 'value' => $this->settings->get($key)];
        }

        return view('service::settings.edit', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows]);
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
            fn (array $d, string $key) => ($d['module'] ?? null) === 'service' && ! ($d['menu'] ?? false) && $key !== 'service.enabled'
                && $key !== \App\Modules\Service\Services\SmsTemplates::SETTING, // ⓘ ফাঁক ৫৯ — নিজের পাতায়
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
