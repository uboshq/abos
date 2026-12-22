<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PicksADemoCompany;
use Database\Seeders\DemoBusiness\BusinessFile;
use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\DemoSecondHand;
use Database\Seeders\DemoBusiness\OpensADemoCompany;
use Database\Seeders\DemoBusiness\ProvisionedDemoCompany;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use Database\Seeders\DemoBusiness\Steps\Masters;
use Database\Seeders\DemoBusiness\Steps\Opening;
use Database\Seeders\DemoBusiness\Steps\Story;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * One demo business per kind of shop (Managio demo, CO 20 Dec 2026): `php artisan demo:business pharmacy --demo` reads
 * database/demo/pharmacy.php ([[BusinessFile]]), opens its company, branches and user ([[OpensADemoCompany]]), then fills it
 * through the real services - lists, opening stock and cash, and the story of its last days - in one transaction.
 *
 * Safe by design:
 *   - only where config abos.demo_site is on (ABOS_DEMO_SITE=true - demo servers; live has it off) and with --demo;
 *   - only a company code that starts with DEMO (or is listed in DEMO_COMPANIES), and only a user whose email is @demo.invalid;
 *   - nothing leaves the server: mail, notifications, outside calls and queued jobs are held for the run (held jobs are counted);
 *   - no password anywhere: the shop user gets a random one nobody sees, and CO sets the owner's chosen one afterwards;
 *   - a second run finds what is there and adds only what is missing.
 */
final class DemoBusiness extends Command
{
    protected $signature = 'demo:business {kind? : the data file, database/demo/<kind>.php} {--demo : confirm this fills a demo company}
        {--list : list the kinds that have a data file}';

    protected $description = 'Open and fill a demo business of one kind of shop from database/demo/<kind>.php (demo servers only)';

    public function handle(): int
    {
        if ($this->option('list') || $this->argument('kind') === null) {
            $this->table(['Kind'], array_map(fn (string $k) => [$k], BusinessFile::kinds()));

            return self::SUCCESS;
        }
        if (! config('abos.demo_site')) {
            $this->error('Refused: this server is not a demo site (ABOS_DEMO_SITE is not true).');

            return self::FAILURE;
        }
        if (! $this->option('demo')) {
            $this->error('Refused: add --demo to confirm this fills a demo company.');

            return self::FAILURE;
        }
        try {
            $file = BusinessFile::load((string) $this->argument('kind'));
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if (! PicksADemoCompany::isDemoCode((string) $file->company()['code'])) {
            $this->error('Refused: the company code must start with DEMO.');

            return self::FAILURE;
        }

        Mail::fake();
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake();
        $queue = Queue::fake();

        $opener = app()->bound(OpensADemoCompany::class) ? app(OpensADemoCompany::class) : app(ProvisionedDemoCompany::class);

        // the company, its branches and users first - committed on their own, so the shop exists even if a story row stops
        $opened = DB::transaction(fn () => $opener->open($file));
        $run = new DemoRun($file, $opened['company'], $opened['user']);
        $run->checker = app(DemoSecondHand::class)->ensure($file, $run->company);
        $run->count($opened['opened'] ? 'company opened' : 'company already there', 1);
        Auth::setUser($opened['user']);

        /*
         * ⓘ the context wraps the transaction, not the other way round: listeners that wait for the commit (the kitchen's
         *   InvoiceConfirmed, mgo run 1, CO 20 Dec 2026) run when it commits - still inside this company, as on a screen
         */
        CompanyContext::forCompany((int) $run->company->id, function () use ($run, $file): void {
            $main = Branch::query()->withoutGlobalScopes()->where('company_id', $run->company->id)->where('code', $file->branches()[0]['code'])->value('id');
            CompanyContext::set((int) $run->company->id, $main === null ? null : (int) $main);

            DB::transaction(function () use ($run, $file): void {
                foreach ([Masters::class, Opening::class, Story::class, ...$file->extras()] as $step) {
                    /** @var DemoStep $one */
                    $one = app($step);
                    $one->run($run);
                }
            });
        });

        $held = count($queue->pushedJobs());
        if ($held > 0) {
            $run->note("{$held} kind(s) of queued job were held back (nothing leaves a demo run).");
        }

        $this->info($file->company()['name_en'].' ('.$run->company->code.') - users '.$run->user->login_id.' and '.$run->checker?->login_id.' (passwords: set by CO, not here)');
        $counts = $run->counts();
        $this->table(['What', 'Rows'], array_map(fn (string $what, int $n) => [$what, $n], array_keys($counts), $counts));
        foreach ($run->notes() as $note) {
            $this->warn($note);
        }

        return ($counts['story rows failed'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
