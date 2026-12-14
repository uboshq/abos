<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ প্ল্যাটফর্ম সেটিং — বিলের দিন, বকেয়ার ধাপ, বিক্রেতার পরিচয় (মূসক-৬.৩), ভয়েস সেবাদাতা (১৫ ডিসেম্বর ২০২৬)।
 * ⓘ প্রতিটা বদল কাজের খাতায় (আগে → পরে)।
 */
final class PlatformSettingsController extends PlatformController
{
    public function edit(): View
    {
        $this->authorizePlatform('plans');

        return $this->page('settings', ['values' => collect(PlatformSetting::FIELDS)->mapWithKeys(fn ($def, $k) => [$k => PlatformSetting::get($k)])->all()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $rules = [];
        foreach (PlatformSetting::FIELDS as $key => [$default, $type]) {
            $rules[$key] = match (true) {
                $type === 'int' => ['required', 'integer', 'min:0', 'max:365'],
                $type === 'email' => ['nullable', 'email', 'max:191'],
                $type === 'phone' => ['nullable', 'string', 'max:25'],
                str_starts_with($type, 'select:') => ['required', 'in:'.substr($type, 7)],
                default => ['nullable', 'string', 'max:500'],
            };
        }
        $rules['voice_http_url'][] = 'starts_with:https://';
        $rules['voice_http_url'] = array_values(array_diff($rules['voice_http_url'], ['nullable']));
        array_unshift($rules['voice_http_url'], 'nullable');
        $data = $request->validate($rules);

        $changed = 0;
        foreach ($data as $key => $value) {
            $before = PlatformSetting::get($key);
            $after = (string) ($value ?? '');
            if ($before !== $after) {
                PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => $after, 'updated_by' => $request->user()->id]);
                PlatformEvent::write($request->user(), null, 'setting', $key, $before, $after);
                $changed++;
            }
        }
        PlatformSetting::forget();

        return back()->with('saved', __('platform.edit.saved', ['n' => $changed]));
    }
}
