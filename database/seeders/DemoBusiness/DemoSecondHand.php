<?php

declare(strict_types=1);

namespace Database\Seeders\DemoBusiness;

use App\Core\Services\CompanyProvisioner;
use App\Core\Services\PermissionSyncer;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The demo shop's second person - its accounts clerk (CO, 20 Dec 2026: the supplier payment's three-hands rule stays on; the
 * one who proposed a payment does not pay it, so a demo story needs another hand to confirm it, as a real shop has).
 * Login <shop login>.accounts, email @demo.invalid, a random password nobody sees (CO sets real ones), the company's admin
 * role. Only a demo login is ever reused - never a person's account, never user 1.
 */
final class DemoSecondHand
{
    public function __construct(private readonly CompanyProvisioner $provisioner) {}

    public function ensure(BusinessFile $file, Company $company): User
    {
        $login = strtolower((string) $file->user()['login']).'.accounts';
        $email = $login.'@demo.invalid';
        $user = User::query()->where('login_id', $login)->orWhere('email', $email)->first();
        if ($user !== null) {
            abort_unless(str_ends_with((string) $user->email, '@demo.invalid') && (int) $user->id !== 1, 500,
                "The login {$login} belongs to a real account - pick another login for this demo.");
        } else {
            $user = User::query()->forceCreate([
                'name' => 'Accounts - '.$file->company()['name_en'], 'email' => $email, 'login_id' => $login,
                'password' => bcrypt(Str::random(48)), 'locale' => 'bn', 'is_active' => true,
            ]);
        }
        if (! $user->companies()->whereKey($company->id)->exists()) {
            $this->provisioner->grantAccess($company, $user, PermissionSyncer::ADMIN_ROLE);
        }
        if ((int) $user->current_company_id !== (int) $company->id) {
            $user->forceFill(['current_company_id' => $company->id])->save();
        }

        return $user->fresh() ?? $user;
    }
}
