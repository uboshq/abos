<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Services\SettingsWriter;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\SmsTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ৫৯ — গ্রাহক-SMS-এর লেখার পাতা ([[SmsTemplates]])। ⓘ রাখা সেই সাধারণ সেটিংয়ের পথে ([[SettingsWriter]]) —
 *   সইয়ের নিয়ম থাকলে সেটাও খাটে।
 */
class SmsTemplateController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly SmsTemplates $templates) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.settings.manage')];
    }

    public function edit(Request $request): View
    {
        $rows = array_map(fn (string $key): array => [
            'key' => $key,
            'placeholders' => $this->templates->placeholders($key),
            'default' => ['bn' => (string) trans('service::sms.'.$key, [], 'bn'), 'en' => (string) trans('service::sms.'.$key, [], 'en')],
        ], $this->templates->keys());

        return view('service::settings.sms', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows, 'custom' => $this->templates->custom()]);
    }

    public function update(Request $request, SettingsService $settings, SettingsWriter $writer): RedirectResponse
    {
        $request->validate(['templates' => ['nullable', 'array']]);
        [$clean, $errors] = $this->templates->check((array) $request->input('templates', []));
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $definition = $settings->definitions()[SmsTemplates::SETTING];
        ['waiting' => $waiting, 'blocked' => $blocked] = $writer->apply([SmsTemplates::SETTING => $definition], [SmsTemplates::SETTING => $clean], $request->user());
        if ($waiting !== [] || $blocked !== []) {
            session()->flash('setting_waits', array_filter([
                $waiting !== [] ? __('system_admin::settings.change_waits', ['names' => implode(', ', $waiting)]) : null,
                $blocked !== [] ? __('system_admin::settings.change_blocked', ['names' => implode(', ', $blocked)]) : null,
            ]));
        }

        return redirect()->route('service.sms.templates')->with('saved', __('service::message.sms_templates_saved'));
    }
}
