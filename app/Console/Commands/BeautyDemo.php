<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Demo\BeautyDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/**
 * ⭐ বিউটির নমুনা সালন একটা নমুনার কোম্পানিতে ([[BeautyDemoSeeder]]) — মালিকের ডেমোর জন্য।
 *
 * ⛔ তিন পাহারা, তিনটাই লাগে: `--demo` পতাকা; কোম্পানির কোড `config('abos.beauty_demo_companies')`-এ (BEAUTY_DEMO_COMPANIES) বা DEMO দিয়ে শুরু;
 *   আর কোম্পানিতে আগে নমুনা বসেনি (`beauty.demo_seeded_at`)। আসল ব্যবসার কোম্পানিতে নমুনা বুকিং, বিল বা খাতা কখনো নয়।
 */
final class BeautyDemo extends Command
{
    protected $signature = 'beauty:demo {company : the demo company code} {--demo : confirm this is a demo company} {--user= : user id that the bookings and bills are made as}';

    protected $description = 'Fill a DEMO company with a sample salon: branches, services, staff, rota, plans, customers, bookings and a few paid bills';

    public function handle(BeautyDemoSeeder $seeder): int
    {
        $code = strtoupper(trim((string) $this->argument('company')));
        if (! $this->option('demo')) {
            $this->error('Refused: add --demo to confirm that '.$code.' is a demo company.');

            return self::FAILURE;
        }
        if (! self::isDemo($code)) {
            $this->error('Refused: '.$code.' is not a demo company (code must start with DEMO or be listed in BEAUTY_DEMO_COMPANIES).');

            return self::FAILURE;
        }
        $company = Company::query()->withoutGlobalScopes()->whereRaw('UPPER(code) = ?', [$code])->first();
        if ($company === null) {
            $this->error('No company with code '.$code.'.');

            return self::FAILURE;
        }
        $user = $this->option('user') !== null
            ? User::query()->find((int) $this->option('user'))
            : $company->users()->orderBy('users.id')->first();
        if ($user === null) {
            $this->error('No user to act as — pass --user.');

            return self::FAILURE;
        }

        /*
         * ⛔ বিউটি বন্ধ কোম্পানিতে নমুনা নয় — বিক্রির দাম-নিয়ম তখন বিউটিকে জিজ্ঞেস করে না ([[\App\Core\Services\PricedBillsBook]]),
         *   তাই প্যাকেজ/সদস্যের ০ দামের বিল মাঝপথে "দর সরে গেছে" বলে থামত (Mac রান bq3 #11)। একই প্রশ্ন, একই উত্তর: সুইচ আর লাইসেন্স।
         */
        $beautyOn = CompanyContext::forCompany((int) $company->id, function () use ($company): bool {
            CompanyContext::set((int) $company->id, $company->defaultBranch()?->id);
            $module = app(\App\Core\Module\ModuleRegistry::class)->get('beauty');

            return $module !== null && app(\App\Core\Services\MenuSwitches::class)->moduleIsOn(app(\App\Core\Services\SettingsService::class), $module)
                && app(\App\Core\Licence\LicensedModules::class)->covers('beauty');
        });
        if (! $beautyOn) {
            $this->error('Refused: Beauty is switched off in '.$code.' — switch Beauty on for this company first (বিউটি চালু করুন), then run the sample salon.');

            return self::FAILURE;
        }

        Auth::setUser($user);
        $result = CompanyContext::forCompany((int) $company->id, function () use ($company, $seeder, $user): array {
            CompanyContext::set((int) $company->id, $company->defaultBranch()?->id);

            return $seeder->run($company, (int) $user->id);
        });

        $this->info($result['done']
            ? sprintf('Sample salon ready in %s: %d bookings ahead, %d paid bills.', $code, $result['bookings'], $result['billed'])
            : $code.' already has the sample salon — bookings and bills kept; the other lists below.');
        // ⓘ বাকি তালিকার নমুনা — প্রতিটা কয়টা সারি বসল (০ = আগেই ছিল), বা কেন বাদ ([[DemoExtras]])
        $this->table(['List', 'Rows added'], collect($result['extras'] ?? [])->map(fn ($v, $k) => [$k, (string) $v])->values()->all());

        return self::SUCCESS;
    }

    public static function isDemo(string $code): bool
    {
        $code = strtoupper(trim($code));

        return $code !== '' && (str_starts_with($code, 'DEMO') || in_array($code, array_map('strtoupper', (array) config('abos.beauty_demo_companies', [])), true));
    }
}
