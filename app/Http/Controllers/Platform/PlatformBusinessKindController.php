<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Contracts\ChoosesShopKinds;
use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Platform\BusinessKinds;
use App\Core\Services\SettingsService;
use App\Core\Support\RoleLabel;
use App\Models\Company;
use App\Modules\SystemAdmin\Support\PlatformModules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ Platform › company › business kind - change it, first see what changes (owner's order, 20 Dec 2026).
 * ⓘ The page lists exactly what [[SetsUpABusinessKind::apply()]] will do: modules on/off, counter kinds, seats, new roles,
 *   settings. Nothing changes until the button. Seeing needs `platform.view`; changing needs `platform.shape`.
 */
final class PlatformBusinessKindController extends PlatformController
{
    public function preview(Request $request, Company $company, SetsUpABusinessKind $kinds): View
    {
        $this->authorizePlatform('view');

        $kind = (string) $request->query('kind', (string) ($company->business_type ?? BusinessKinds::FULL));
        if (! BusinessKinds::exists($kind)) {
            $kind = BusinessKinds::FULL;
        }
        $plan = $kinds->preview($company->load('platformPlan'), $kind);

        return $this->page('kind', [
            'company' => $company,
            'kind' => $kind,
            'types' => BusinessKinds::offered(),
            'plan' => $plan,
            'labels' => $this->labels($plan),
            'nothing' => $plan['from'] === $kind && $plan['modules_on'] === [] && $plan['modules_off'] === [] && $plan['pos_on'] === []
                && $plan['pos_off'] === [] && $plan['roles'] === [] && $plan['settings'] === [] && $plan['seats']['to'] === $plan['seats']['now'],
        ]);
    }

    public function apply(Request $request, Company $company, SetsUpABusinessKind $kinds): RedirectResponse
    {
        $this->authorizePlatform('shape');

        $data = $request->validate(['kind' => ['required', Rule::in(BusinessKinds::keys())]]);
        $kinds->apply($company->load('platformPlan'), (string) $data['kind'], $request->user());

        return redirect()->route('platform.company.show', $company)
            ->with('saved', __('platform.kind.applied', ['kind' => __('platform.types.'.$data['kind'])]));
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{modules: array<string, string>, pos: array<string, string>, roles: array<string, string>, settings: array<string, string>}
     */
    private function labels(array $plan): array
    {
        $modules = [];
        foreach (app(PlatformModules::class)->choosable() as $m) {
            $modules[$m['code']] = $m['label'];
        }
        $definitions = app(SettingsService::class)->definitions();
        $settings = [];
        foreach (array_keys($plan['settings']) as $key) {
            $label = $definitions[$key]['label'] ?? null;
            $settings[$key] = is_string($label) ? __($label) : $key;
        }
        $roles = [];
        foreach ($plan['roles'] as $role) {
            $roles[$role] = RoleLabel::for($role);
        }

        return [
            'modules' => $modules,
            'pos' => app(ChoosesShopKinds::class)->names([...$plan['pos_on'], ...$plan['pos_off']]),
            'roles' => $roles,
            'settings' => $settings,
        ];
    }
}
