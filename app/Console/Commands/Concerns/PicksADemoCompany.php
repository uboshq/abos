<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * The guard every sample-data command shares (CO, 19 Dec 2026): `--demo` must be given, the company code must start with DEMO
 * or be listed in DEMO_COMPANIES (or BEAUTY_DEMO_COMPANIES), and someone of the company acts. Never a real business's books.
 */
trait PicksADemoCompany
{
    public static function isDemoCode(string $code): bool
    {
        $code = strtoupper(trim($code));
        $listed = array_map('strtoupper', [...(array) config('abos.demo_companies', []), ...(array) config('abos.beauty_demo_companies', [])]);

        return $code !== '' && (str_starts_with($code, 'DEMO') || in_array($code, $listed, true));
    }

    /**
     * Runs $work inside the demo company (its default branch) as the acting user; null when a guard refused (the reason is printed).
     *
     * @template T
     *
     * @param  \Closure(Company, User): T  $work
     * @return T|null
     */
    protected function inDemoCompany(\Closure $work): mixed
    {
        $code = strtoupper(trim((string) $this->argument('company')));
        if (! $this->option('demo')) {
            $this->error('Refused: add --demo to confirm that '.$code.' is a demo company.');

            return null;
        }
        if (! self::isDemoCode($code)) {
            $this->error('Refused: '.$code.' is not a demo company (code must start with DEMO or be listed in DEMO_COMPANIES).');

            return null;
        }
        $company = Company::query()->withoutGlobalScopes()->whereRaw('UPPER(code) = ?', [$code])->first();
        if ($company === null) {
            $this->error('No company with code '.$code.'.');

            return null;
        }
        $user = $this->option('user') !== null
            ? User::query()->find((int) $this->option('user'))
            : $company->users()->orderBy('users.id')->first();
        if ($user === null) {
            $this->error('No user to act as - pass --user.');

            return null;
        }

        Auth::setUser($user);

        return CompanyContext::forCompany((int) $company->id, function () use ($company, $user, $work): mixed {
            CompanyContext::set((int) $company->id, $company->defaultBranch()?->id);

            return $work($company, $user);
        });
    }
}
