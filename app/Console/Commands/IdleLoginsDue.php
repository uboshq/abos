<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Security\IdleLogins;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Illuminate\Console\Command;
use Throwable;

/**
 * ⭐ অচল লগইনের রোজকার কাজ — যে কোম্পানিতে নিয়মটা চালু ([[IdleLogins]]; মালিক, ২ জানুয়ারি ২০২৭)।
 *
 * ⓘ `--close=সংকেত` — মালিক নিজে যাঁদের নাম বলেছেন, তাঁদের এখনই বন্ধ (মোছা নয়); তখন কোম্পানির কোড লাগে।
 */
final class IdleLoginsDue extends Command
{
    protected $signature = 'abos:idle-logins
        {--company= : কেবল একটা কোম্পানির কোড, খালি হলে সবগুলো}
        {--close=* : এই আইডির লগইন এখনই বন্ধ (কোম্পানির কোডসহ)}';

    protected $description = 'Warn about, then close, logins nobody has used for a long time';

    public function handle(IdleLogins $idle): int
    {
        $ids = array_map('intval', (array) $this->option('close'));

        if ($ids !== [] && ! $this->option('company')) {
            $this->error('--close needs --company');

            return self::FAILURE;
        }

        $companies = Company::query()->when($this->option('company'), fn ($q, $code) => $q->where('code', $code))->orderBy('code')->get();
        $sum = ['warned' => 0, 'closed' => 0];
        $broke = $companies->isEmpty();

        foreach ($companies as $company) {
            CompanyContext::set($company->id, $company->defaultBranch()?->id);

            try {
                if ($ids !== []) {
                    foreach (User::query()->whereKey($ids)->get() as $user) {
                        $done = $idle->close($user, __('system_admin::security.idle_closed_by_owner'));
                        $this->line($user->id.' '.$user->name.': '.($done ? 'closed' : 'not closed'));
                        $sum['closed'] += $done ? 1 : 0;
                    }

                    continue;
                }

                foreach ($idle->sweep() as $key => $n) {
                    $sum[$key] += $n;
                }
            } catch (Throwable $e) {
                $broke = true;
                $this->error("{$company->code}: {$e->getMessage()}");
                logger()->error('অচল লগইনের রোজকার কাজ চলেনি।', ['company' => $company->code, 'error' => $e->getMessage()]);
            }
        }

        CompanyContext::clear();
        $this->info("warned {$sum['warned']}, closed {$sum['closed']}");

        return $broke ? self::FAILURE : self::SUCCESS;
    }
}
