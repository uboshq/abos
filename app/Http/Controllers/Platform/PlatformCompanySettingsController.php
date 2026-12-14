<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Services\SettingsService;
use App\Models\Company;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * ⭐ সিস্টেম অ্যাডমিন থেকে সরে আসা কোম্পানির সেটিং — ছবি আর স্লিপের মাপ (১৬ ডিসেম্বর ২০২৬)।
 * ⓘ ঘরগুলো module.php-তে `platform_moves` চিহ্নিত; প্ল্যাটফর্ম চালু থাকলে কোম্পানির সেটিংসে আর দেখা যায় না
 *   ([[SettingsService::definitions()]]-এর `owned_by`)। লেখা হয় ঠিক আগের সারিতেই (কোম্পানির `settings` সারি)।
 */
final class PlatformCompanySettingsController extends PlatformController
{
    /** @return array<string, array{label: string, value: int, default: int}> */
    public static function valuesFor(int $companyId): array
    {
        $definitions = app(SettingsService::class)->definitions();
        $rows = Setting::query()->where('company_id', $companyId)->whereIn('key', self::keys($definitions))->pluck('value', 'key');
        $out = [];

        foreach (self::keys($definitions) as $key) {
            $default = (int) ($definitions[$key]['default'] ?? 0);
            $out[$key] = [
                'label' => (string) ($definitions[$key]['label'] ?? $key),
                'value' => isset($rows[$key]) ? (int) $rows[$key] : $default,
                'default' => $default,
            ];
        }

        return $out;
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('shape');

        $settings = app(SettingsService::class);
        $definitions = $settings->definitions();
        $keys = self::keys($definitions);
        $data = $request->validate([
            'limits' => ['required', 'array'],
            'limits.*' => ['required', 'integer', 'min:20', 'max:10240'],
            'reason' => ['required', 'string', 'max:300'],
        ]);
        $before = self::valuesFor($company->id);

        foreach ((array) $data['limits'] as $key => $value) {
            if (! in_array($key, $keys, true) || (int) $value === $before[$key]['value']) {
                continue;
            }

            Setting::query()->updateOrCreate(
                ['company_id' => $company->id, 'key' => $key],
                ['module' => $definitions[$key]['module'], 'group' => $definitions[$key]['group'], 'type' => $definitions[$key]['type'], 'value' => (string) (int) $value],
            );
            PlatformEvent::write($request->user(), $company->id, 'company_setting', $key, (string) $before[$key]['value'], (string) (int) $value, $data['reason']);
        }

        $settings->flush();

        return back()->with('status', __('platform.cset.saved'));
    }

    /**
     * @param  array<string, array<string, mixed>>  $definitions
     * @return list<string>
     */
    private static function keys(array $definitions): array
    {
        return array_values(array_filter(array_keys($definitions), fn (string $k): bool => ($definitions[$k]['platform_moves'] ?? false) === true));
    }
}
