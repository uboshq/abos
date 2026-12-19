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

        // ⭐ several kinds (owner, 20 Dec 2026): ?kinds[]=mobile&kinds[]=gadget_shop; an older link's ?kind=x still works
        $asked = $request->query('kinds', $request->query('kind'));
        $chosen = BusinessKinds::normalise(is_array($asked) || is_string($asked) ? $asked : ($company->businessKinds() ?: [BusinessKinds::FULL]));
        $plan = $kinds->preview($company->load('platformPlan'), $chosen);

        return $this->page('kind', [
            'company' => $company,
            'kind' => $chosen[0],
            'chosen' => $chosen,
            'types' => BusinessKinds::offered(),
            'plan' => $plan,
            'labels' => $this->labels($plan),
            'nothing' => $plan['from_kinds'] === $chosen && $plan['modules_on'] === [] && $plan['modules_off'] === [] && $plan['pos_on'] === []
                && $plan['pos_off'] === [] && $plan['roles'] === [] && $plan['settings'] === [] && $plan['seats']['to'] === $plan['seats']['now'],
        ]);
    }

    public function apply(Request $request, Company $company, SetsUpABusinessKind $kinds): RedirectResponse
    {
        $this->authorizePlatform('shape');

        // ⓘ several kinds (kinds[]), or one (kind) from an older form
        $data = $request->validate([
            'kinds' => ['required_without:kind', 'array', 'min:1'],
            'kinds.*' => ['string', Rule::in(BusinessKinds::keys())],
            'kind' => ['required_without:kinds', 'string', Rule::in(BusinessKinds::keys())],
        ]);
        $chosen = BusinessKinds::normalise($data['kinds'] ?? [(string) $data['kind']]);
        $kinds->apply($company->load('platformPlan'), $chosen, $request->user());

        return redirect()->route('platform.company.show', $company)
            ->with('saved', __('platform.kind.applied', ['kind' => self::names($chosen)]));
    }

    /** @param  list<string>  $kinds  the kinds by name, joined - for the saved notice */
    public static function names(array $kinds): string
    {
        return implode(' + ', array_map(fn (string $k): string => (string) __('platform.types.'.$k), $kinds));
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
