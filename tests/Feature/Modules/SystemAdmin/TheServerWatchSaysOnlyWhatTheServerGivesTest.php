<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SystemAdmin;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\NotificationChannel;
use App\Models\ServerReading;
use App\Models\SmsGatewayPhone;
use App\Models\SmsOutbox;
use App\Modules\SystemAdmin\ServerWatch\Collector;
use App\Modules\SystemAdmin\ServerWatch\Drivers\CpanelDriver;
use App\Modules\SystemAdmin\ServerWatch\Drivers\ProcDriver;
use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\JobLedger;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use App\Modules\SystemAdmin\ServerWatch\ServerAccess;
use App\Modules\SystemAdmin\ServerWatch\ServerBoard;
use App\Modules\SystemAdmin\ServerWatch\Sources\BackupSource;
use App\Modules\SystemAdmin\ServerWatch\Sources\JobsSource;
use App\Modules\SystemAdmin\ServerWatch\Sources\ServicesSource;
use App\Modules\SystemAdmin\ServerWatch\Thresholds;
use App\Modules\SystemAdmin\ServerWatch\WatchLevel;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ⭐ The server watch says only what the server gives (owner, 7 Dec 2026; docs/server-facts-7-dec.md).
 *
 * Claims:
 *  - the disk line (85 %) is judged on each disk, never on the total — one full disk is red while the sum is 10 %;
 *  - CPU temperature has four bands from settings rows: <70 good · 70–85 warm · 85–95 hot, alert · 95+ danger, alert;
 *  - a figure the server does not give is "unavailable" with a reason in words, never a number; a figure never collected
 *    says so (`not_collected`);
 *  - `/proc` is read as it is (fixed files), and an empty `/proc` gives reasons, not zeros;
 *  - on shared cPanel the CPU, RAM and disk are our own LVE share, and the host's facts are marked as the host's;
 *  - a backup log says since when it has failed; a row being fixed is amber until the next good run, then judged again;
 *  - every scheduled run writes its own ledger line; a job is red when its last run failed, amber when its time passed with
 *    no run, grey while the ledger is younger than its time — and the ledger never moves the board's "latest reading";
 *  - outside services are what ABOS knows: each channel's last health check inside its own company, the office SMS phone,
 *    the SMS queue; the SMS balance is "not given" with its reason; a customer sees only its own company's rows;
 *  - one collector run keeps every host's rows, counters become rates on the second run, and the board reads them back.
 */
final class TheServerWatchSaysOnlyWhatTheServerGivesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    /** @var list<string> */
    private array $folders = [];

    private bool $prometheusDown = false;

    private int $prometheusAsked = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 11:00:00'));
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    protected function tearDown(): void
    {
        foreach ($this->folders as $folder) {
            File::deleteDirectory($folder);
        }

        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function board(?string $host = null): array
    {
        return app(ServerBoard::class)->for(['level' => WatchLevel::Platform, 'as' => ServerAccess::AS_PLATFORM], (int) $this->company->id, $host);
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function keep(string $key, ?float $value, string $subject = '', string $state = Reading::INFO, ?string $reason = null, array $detail = [], ?Carbon $at = null): void
    {
        ServerReading::query()->create([
            'host' => 'this', 'key' => $key, 'subject' => $subject, 'value' => $value, 'unit' => null,
            'state' => $state, 'reason' => $reason, 'detail' => $detail === [] ? null : $detail, 'taken_at' => $at ?? Carbon::now(),
        ]);
    }

    /**
     * @param  array<string, string>  $files  path under the fake `/` => content
     */
    private function fakeRoot(array $files): string
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'srvwatch-'.bin2hex(random_bytes(6));
        $this->folders[] = $root;

        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname($root.$path));
            File::put($root.$path, $content);
        }

        return $root;
    }

    /**
     * @return array<string, string>
     */
    private function procFiles(): array
    {
        return [
            '/proc/cpuinfo' => "processor\t: 0\nmodel name\t: Test Xeon\ncpu MHz\t\t: 2100.000\n\nprocessor\t: 1\nmodel name\t: Test Xeon\ncpu MHz\t\t: 2300.000\n",
            '/proc/stat' => "cpu  100 0 100 800 0 0 0 0 0 0\ncpu0 50 0 50 400 0 0 0 0 0 0\n",
            '/proc/loadavg' => "0.50 0.40 0.30 1/200 1234\n",
            '/proc/meminfo' => "MemTotal:        8000000 kB\nMemFree:         1000000 kB\nMemAvailable:    6000000 kB\nSwapTotal:          1000 kB\nSwapFree:            400 kB\n",
            '/proc/uptime' => "3600.50 7000.00\n",
            '/etc/os-release' => "NAME=\"AlmaLinux\"\nPRETTY_NAME=\"AlmaLinux 9.6 (Sage Margay)\"\n",
            '/proc/sys/kernel/osrelease' => "5.14.0-570.el9.x86_64\n",
            '/proc/net/dev' => "Inter-|   Receive\n face |bytes packets\n    lo: 999 9 0 0 0 0 0 0 999 9 0 0 0 0 0 0\n  eth0: 1000 10 0 0 0 0 0 0 2000 20 0 0 0 0 0 0\n",
            '/proc/diskstats' => "   8       0 sda 100 0 2048 0 50 0 4096 0 0 0 0\n   8       1 sda1 100 0 2048 0 50 0 4096 0 0 0 0\n",
            '/sys/class/thermal/thermal_zone0/type' => "acpitz\n",
            '/sys/class/thermal/thermal_zone0/temp' => "80000\n",
            '/sys/class/thermal/thermal_zone1/type' => "x86_pkg_temp\n",
            '/sys/class/thermal/thermal_zone1/temp' => "72000\n",
        ];
    }

    /**
     * @param  list<Reading>  $readings
     */
    private function find(array $readings, string $key, string $subject = ''): ?Reading
    {
        foreach ($readings as $reading) {
            if ($reading->key === $key && $reading->subject === $subject) {
                return $reading;
            }
        }

        return null;
    }

    public function test_the_disk_line_is_on_each_disk_never_on_the_total(): void
    {
        $this->keep('disk.used_bytes', 90.0, '/');
        $this->keep('disk.total_bytes', 100.0, '/');
        $this->keep('disk.used_bytes', 10.0, '/data');
        $this->keep('disk.total_bytes', 900.0, '/data');

        $disks = $this->board()['sections']['disks'];
        $rows = array_column($disks['rows'], null, 'subject');

        $this->assertSame(85, $disks['line']);
        $this->assertEqualsWithDelta(10.0, 100 * $disks['used'] / $disks['total'], 0.001, 'Setup: the total is not 10 %.');
        $this->assertSame(Reading::BAD, $rows['/']['state'], '⛔ A disk at 90 % is not red because the total is 10 %.');
        $this->assertEqualsWithDelta(90.0, $rows['/']['percent'], 0.001);
        $this->assertSame(Reading::OK, $rows['/data']['state']);
        $this->assertSame(1, $disks['over_line']);

        /* ⓘ the line is a settings row */
        app(SettingsService::class)->set('server.alert.disk_pct', 95);
        $this->assertSame(Reading::WARN, app(Thresholds::class)->disk(90.0, 100.0)['state']);
    }

    public function test_the_temperature_has_four_bands_from_settings_rows(): void
    {
        $cases = [[65.0, 'good', Reading::OK, false], [72.0, 'warm', Reading::WARN, false], [88.0, 'hot', Reading::BAD, true], [96.0, 'danger', Reading::BAD, true]];
        $at = Carbon::now()->subMinutes(30);

        foreach ($cases as [$celsius, $band, $state, $alert]) {
            $at = $at->copy()->addMinutes(5);
            Carbon::setTestNow($at);
            $this->keep('temp.cpu_c', (float) $celsius, at: $at);

            $temp = $this->board()['sections']['temp'];
            $this->assertSame($band, $temp['band'], "{$celsius} °C is in the wrong band.");
            $this->assertSame($state, $temp['state'], "{$celsius} °C has the wrong colour.");
            $this->assertSame($alert, $temp['alert'], "{$celsius} °C: the alert is wrong.");
            $this->assertSame(__('system_admin::server.band.'.$band), $temp['band_text']);
            $this->assertSame(['warm' => 70, 'hot' => 85, 'danger' => 95], $temp['bands']);
        }

        app(SettingsService::class)->set('server.temp.hot_c', 80);
        $this->assertSame('hot', app(Thresholds::class)->temperature(82.0)['band'], '⛔ The hot line is not the settings row.');
    }

    public function test_an_unavailable_figure_says_why_and_a_missing_one_says_not_collected(): void
    {
        $this->keep('temp.cpu_c', null, '', Reading::UNAVAILABLE, 'no_thermal_sensor');

        $sections = $this->board()['sections'];

        $this->assertSame(Reading::UNAVAILABLE, $sections['temp']['state']);
        $this->assertNull($sections['temp']['value'], '⛔ An unavailable temperature carries a number.');
        $this->assertArrayNotHasKey('band', $sections['temp'], '⛔ An unavailable temperature was given a band.');
        $this->assertSame(__('system_admin::server.reason.no_thermal_sensor'), $sections['temp']['reason_text']);
        $this->assertNotSame('system_admin::server.reason.no_thermal_sensor', $sections['temp']['reason_text'], 'The reason has no words.');

        $this->assertSame(Reading::UNAVAILABLE, $sections['uptime']['state']);
        $this->assertSame('not_collected', $sections['uptime']['reason']);
        $this->assertNotSame('system_admin::server.reason.not_collected', $sections['uptime']['reason_text']);

        /* ⓘ every reason a driver or source can give has words in both languages */
        $bn = require base_path('app/Modules/SystemAdmin/Resources/lang/bn/server.php');
        $en = require base_path('app/Modules/SystemAdmin/Resources/lang/en/server.php');
        $said = [];

        foreach (File::allFiles(base_path('app/Modules/SystemAdmin/ServerWatch')) as $file) {
            $code = (string) file_get_contents($file->getPathname());
            preg_match_all("/Reading::unavailable\\(\\s*'[^']+',\\s*'([a-z][a-z0-9_]+)'/", $code, $unavailable);
            preg_match_all("/null, null, '([a-z][a-z0-9_]+)'\\)/", $code, $facts);
            preg_match_all("/allUnavailable\\('([a-z][a-z0-9_]+)'\\)|'reason' => '([a-z][a-z0-9_]+)'|judged\\([^,]+, '([a-z][a-z0-9_]+)'/", $code, $others);
            $said = [...$said, ...$unavailable[1], ...$facts[1], ...array_filter([...$others[1], ...$others[2], ...$others[3]])];
        }

        $this->assertNotEmpty($said, 'Setup: no reason key was found in the code.');

        foreach (array_unique($said) as $reason) {
            $this->assertArrayHasKey($reason, $bn['reason'], "The reason '{$reason}' has no Bengali words.");
            $this->assertArrayHasKey($reason, $en['reason'], "The reason '{$reason}' has no English words.");
        }
    }

    public function test_proc_is_read_as_it_is_and_an_empty_proc_gives_reasons_not_zeros(): void
    {
        $proc = new ProcDriver($this->fakeRoot($this->procFiles()), 0);
        $host = new HostSpec('this', '', 'proc', '', true);
        $read = $proc->read($host);

        $this->assertSame('Test Xeon', $this->find($read, 'cpu.model')?->detail['text']);
        $this->assertSame(2.0, $this->find($read, 'cpu.cores')?->value);
        $this->assertSame(2.2, $this->find($read, 'cpu.ghz')?->value);
        $this->assertSame(0.5, $this->find($read, 'cpu.load1')?->value);
        $this->assertSame((8000000.0 - 6000000.0) * 1024, $this->find($read, 'ram.used_bytes')?->value);
        $this->assertSame(8000000.0 * 1024, $this->find($read, 'ram.total_bytes')?->value);
        $this->assertSame(600.0 * 1024, $this->find($read, 'ram.swap_bytes')?->value);
        $this->assertSame(72.0, $this->find($read, 'temp.cpu_c')?->value, 'The CPU package sensor was not preferred over a hotter board zone.');
        $this->assertSame(3600.5, $this->find($read, 'host.uptime_s')?->value);
        $this->assertSame(['name' => 'AlmaLinux 9.6 (Sage Margay)', 'kernel' => '5.14.0-570.el9.x86_64'], $this->find($read, 'host.os')?->detail);
        $this->assertSame(1000.0, $this->find($read, 'net.rx_total')?->value, 'The loopback card was counted as network.');
        $this->assertSame(2000.0, $this->find($read, 'net.tx_total')?->value);
        $this->assertSame(2048.0 * 512, $this->find($read, 'io.read_total')?->value, 'A partition was counted on top of its disk.');
        $this->assertSame(4096.0 * 512, $this->find($read, 'io.write_total')?->value);

        /* ⓘ two looks with no tick between them are not "0 % busy" */
        $this->assertSame(Reading::UNAVAILABLE, $this->find($read, 'cpu.percent')?->state);
        $this->assertSame('needs_root', $this->find($read, 'sec.open_ports')?->reason);
        $this->assertSame('no_container_runtime', $this->find($read, 'ctr.running')?->reason);

        $empty = (new ProcDriver($this->fakeRoot(['/nothing' => 'x']), 0))->read($host);

        foreach (['cpu.model' => 'proc_unreadable', 'cpu.percent' => 'proc_unreadable', 'ram.used_bytes' => 'proc_unreadable',
            'temp.cpu_c' => 'no_thermal_sensor', 'host.uptime_s' => 'proc_unreadable', 'net.in_mbps' => 'no_nic_counters',
            'io.read_mbs' => 'diskstats_denied', 'host.os' => 'os_unreadable'] as $key => $reason) {
            $reading = $this->find($empty, $key);
            $this->assertSame(Reading::UNAVAILABLE, $reading?->state, "⛔ {$key} was given a value from an empty /proc.");
            $this->assertNull($reading->value);
            $this->assertSame($reason, $reading->reason);
        }

        /* ⓘ no mount table: the disk ABOS sits on is still measured, as "app" */
        $this->assertNotNull($this->find($empty, 'disk.used_bytes', 'app'));
    }

    public function test_on_shared_cpanel_the_figures_are_our_own_share_and_the_host_is_said_to_be_the_host(): void
    {
        $asked = [];
        $uapi = function (array $args) use (&$asked): string {
            $asked[] = $args;

            return json_encode(['result' => ['status' => 1, 'data' => [
                ['id' => 'lvecpu', 'usage' => 8, 'maximum' => 100],
                ['id' => 'lvememphy', 'usage' => 214748364.8, 'maximum' => 6442450944],
                ['id' => 'disk_usage', 'usage' => 13529146982, 'maximum' => 53687091200],
                ['id' => 'lveep', 'usage' => 3, 'maximum' => 150],
                ['id' => 'lvenproc', 'usage' => 20, 'maximum' => 200],
                ['id' => 'lveinodes', 'usage' => 66750, 'maximum' => 700000],
            ]]], JSON_THROW_ON_ERROR);
        };

        $host = new HostSpec('this', '', 'cpanel', '', true);
        $read = (new CpanelDriver(new ProcDriver($this->fakeRoot($this->procFiles()), 0), $uapi))->read($host);

        $this->assertSame([['ResourceUsage', 'get_usages']], $asked);
        $this->assertSame(8.0, $this->find($read, 'cpu.percent')?->value);
        $this->assertSame('account', $this->find($read, 'cpu.percent')->detail['scope']);
        $this->assertSame(6442450944.0, $this->find($read, 'ram.total_bytes')?->value, '⛔ The host\'s RAM was shown as ours.');
        $this->assertSame(53687091200.0, $this->find($read, 'disk.total_bytes', 'account')?->value);
        $this->assertSame(3.0, $this->find($read, 'lve.entry_processes')?->value);
        $this->assertSame(150.0, $this->find($read, 'lve.entry_processes')->detail['limit']);
        $this->assertSame(700000.0, $this->find($read, 'lve.inodes')?->detail['limit']);
        $this->assertSame('host', $this->find($read, 'cpu.cores')?->detail['scope'], '⛔ The host\'s 72 threads were not marked as the host\'s.');
        $this->assertSame('host', $this->find($read, 'host.uptime_s')?->detail['scope']);
        $this->assertSame('no_thermal_sensor', $this->find($read, 'temp.cpu_c')?->reason);
        $this->assertSame('shared_hosting_no_root', $this->find($read, 'sec.smart')?->reason);
        $this->assertCount(1, array_filter($read, fn (Reading $r) => $r->key === 'cpu.percent'), 'The host\'s CPU % was kept beside ours.');

        $broken = (new CpanelDriver(new ProcDriver($this->fakeRoot($this->procFiles()), 0), fn (array $args) => null))->read($host);
        $this->assertSame(Reading::UNAVAILABLE, $this->find($broken, 'cpu.percent')?->state);
        $this->assertContains($this->find($broken, 'cpu.percent')->reason, ['uapi_failed', 'no_proc_open'], '⛔ A failed uapi call gave no reason.');
        $this->assertNull($this->find($broken, 'ram.total_bytes')?->value);
    }

    public function test_a_backup_log_says_since_when_it_failed_and_being_fixed_lasts_until_the_next_good_run(): void
    {
        $lines = [
            '2026-11-24 03:15:02 drive ok',
            '2026-11-25 03:15:02 drive ok',
            '2026-11-26 03:15:04 FAILED drive: quota exceeded',
            '2026-11-27 03:15:04 FAILED drive: quota exceeded',
            '2026-12-07 03:15:04 FAILED drive: quota exceeded',
            'NOTICE: 17.9 MiB free',
        ];

        $verdict = BackupSource::verdictOf('backup.status', 'drive', $lines, ['role' => 'offsite'], 48);
        $this->assertSame(Reading::BAD, $verdict->state);
        $this->assertSame('run_failed', $verdict->reason);
        $this->assertSame('2026-11-26T03:15:04+06:00', $verdict->detail['failing_since'], '⛔ The first failure after the last good run was not found.');
        $this->assertStringContainsString('2026-12-07 03:15:04 FAILED', $verdict->detail['line'], 'An unclassified trailing notice decided the verdict.');

        /* ⭐ being fixed since 5 Dec, no good run since → amber, the failure kept */
        $fixing = BackupSource::beingFixed($verdict, $lines, Carbon::parse('2026-12-05 10:00', config('app.timezone')));
        $this->assertSame(Reading::WARN, $fixing->state);
        $this->assertSame('being_fixed', $fixing->reason);
        $this->assertSame('run_failed', $fixing->detail['was']);
        $this->assertSame('2026-11-26T03:15:04+06:00', $fixing->detail['failing_since'], '⛔ "Being fixed" hid since when it has failed.');

        /* an unreachable status file being fixed is amber too */
        $unreachable = Reading::fact('backup.status', Reading::BAD, [], 'drive', null, null, 'status_not_reachable');
        $this->assertSame('being_fixed', BackupSource::beingFixed($unreachable, [], Carbon::parse('2026-12-05'))->reason);

        /* ⛔ a good run after the fix began ends it: a new failure is red again although the setting was never cleared */
        $after = [...$lines, '2026-12-08 03:15:02 drive ok', '2026-12-09 03:15:04 FAILED drive: token expired'];
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00:00'));
        $again = BackupSource::verdictOf('backup.status', 'drive', $after, ['role' => 'offsite'], 48);
        $judged = BackupSource::beingFixed($again, $after, Carbon::parse('2026-12-05 10:00', config('app.timezone')));
        $this->assertSame(Reading::BAD, $judged->state, '⛔ "Being fixed" outlived the good run that ended it.');
        $this->assertSame('2026-12-09T03:15:04+06:00', $judged->detail['failing_since']);

        /* a good row is never touched */
        $ok = BackupSource::verdictOf('backup.status', 'drive', ['2026-12-09 03:15:02 drive ok'], [], 48);
        $this->assertSame(Reading::OK, BackupSource::beingFixed($ok, ['2026-12-09 03:15:02 drive ok'], Carbon::parse('2026-12-05'))->state);

        /* ⓘ an old good run is late, an empty file is red, not silent */
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:00:00'));
        $this->assertSame('backup_late', BackupSource::verdictOf('backup.status', 'drive', ['2026-12-09 03:15:02 drive ok'], [], 48)->reason);
        $this->assertSame('status_empty', BackupSource::verdictOf('backup.status', 'drive', [], [], 48)->reason);
    }

    public function test_each_scheduled_run_is_written_and_a_failed_or_missed_job_is_said_so(): void
    {
        app(SettingsService::class)->set('server.hosts', [['code' => 'this', 'name' => 'EBN', 'driver' => 'proc', 'url' => '', 'self' => true]]);
        $schedule = new Schedule;
        $books = $schedule->command('abos:books-check')->dailyAt('02:00');
        $mail = $schedule->command('abos:mail-outbox')->everyFiveMinutes();
        $offers = $schedule->command('promotion:expire')->dailyAt('03:00');
        $this->app->instance(Schedule::class, $schedule);
        $self = new HostSpec('this', '', 'proc', '', true);

        /* ⓘ the scheduler's own command string ('php' 'artisan' abos:x) is named by the command, without php or artisan */
        $this->assertSame('abos:books-check', JobLedger::nameOf($books));

        /* ⭐ a run that ended writes when, how long and the exit code; a failed one writes the class, never the message */
        Carbon::setTestNow(Carbon::parse('2026-12-06 02:00:40'));
        $books->exitCode = 0;
        event(new ScheduledTaskFinished($books, 40.0));
        $this->keep('cpu.percent', 10.0, '', Reading::OK, null, [], Carbon::parse('2026-12-06 01:55:00'));
        $offers->exitCode = 0;
        Carbon::setTestNow(Carbon::parse('2026-12-07 03:00:05'));
        event(new ScheduledTaskFailed($offers, new \RuntimeException('customer 01711-000000 secret')));

        $row = ServerReading::query()->where('key', JobLedger::KEY)->where('subject', 'abos:books-check')->firstOrFail();
        $this->assertSame(Reading::OK, $row->state);
        $this->assertSame(40000, $row->detail['ms']);
        $failed = ServerReading::query()->where('key', JobLedger::KEY)->where('subject', 'promotion:expire')->firstOrFail();
        $this->assertSame('RuntimeException', $failed->detail['error']);
        $this->assertStringNotContainsString('01711', (string) json_encode($failed->detail), '⛔ The error text (customer data) was written.');

        /* ⓘ 11:00 on the 7th: books-check was due 02:00 today and its last run is yesterday → missed (amber) */
        Carbon::setTestNow(Carbon::parse('2026-12-07 11:00:00'));
        $readings = app(JobsSource::class)->read($self);
        $this->assertSame('job_missed', $this->find($readings, 'job.status', 'abos:books-check')?->reason);
        $this->assertSame(Reading::WARN, $this->find($readings, 'job.status', 'abos:books-check')?->state);
        $this->assertSame('job_failed', $this->find($readings, 'job.status', 'promotion:expire')?->reason);
        $this->assertSame(Reading::BAD, $this->find($readings, 'job.status', 'promotion:expire')?->state);
        /* the five-minute job was due 10:45 at the latest; the ledger began on the 6th, so it is truly missed */
        $this->assertSame('job_missed', $this->find($readings, 'job.status', 'abos:mail-outbox')?->reason);

        /* ⭐ a good run after its time → OK, with the next time */
        Carbon::setTestNow(Carbon::parse('2026-12-07 11:01:00'));
        $books->exitCode = 0;
        event(new ScheduledTaskFinished($books, 2.5));
        $readings = app(JobsSource::class)->read($self);
        $ok = $this->find($readings, 'job.status', 'abos:books-check');
        $this->assertSame(Reading::OK, $ok?->state);
        $this->assertSame(Carbon::parse('2026-12-08 02:00:00')->toIso8601String(), Carbon::parse((string) $ok->detail['next'])->setTimezone(config('app.timezone'))->toIso8601String());
        $this->assertSame(2500, $ok->detail['last_ms']);

        /* ⓘ a ledger younger than the time a job was due never calls it missed */
        ServerReading::query()->where('key', JobLedger::KEY)->delete();
        $this->assertSame('ledger_too_new', $this->find(app(JobsSource::class)->read($self), 'job.status', 'abos:books-check')?->reason);

        /* ⛔ a ledger line written after the five-minute reading never becomes the board's "latest reading" */
        event(new ScheduledTaskFinished($books, 1.0));
        $this->assertSame(Carbon::parse('2026-12-06 01:55:00')->toIso8601String(), Carbon::parse((string) $this->board()['taken_at'])->toIso8601String());

        /* ⓘ the trim keeps each job's last run, however old; its older runs go after two days like every fact */
        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00'));
        event(new ScheduledTaskFinished($books, 1.5));
        Carbon::setTestNow(Carbon::parse('2026-12-20 11:00:00'));
        Http::fake();
        config(['app.url' => 'http://localhost']);
        $this->app->instance(ProcDriver::class, new ProcDriver($this->fakeRoot($this->procFiles()), 0));
        $this->app->instance(Schedule::class, new Schedule);
        app(Collector::class)->run();
        $kept = ServerReading::query()->where('key', JobLedger::KEY)->where('subject', 'abos:books-check')->get();
        $this->assertCount(1, $kept, 'The trim kept old runs, or took the last one away.');
        $this->assertSame(1500, $kept->first()?->detail['ms'], 'The trim kept an older run instead of the last.');
    }

    public function test_outside_services_are_what_abos_knows_and_a_customer_sees_only_its_own(): void
    {
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        NotificationChannel::withoutGlobalScopes()->delete();
        $channel = fn (int $company, string $key, array $values) => NotificationChannel::withoutGlobalScopes()
            ->create(['company_id' => $company, 'channel' => $key] + $values);
        $channel($this->company->id, NotificationChannel::EMAIL, ['enabled' => true, 'last_checked_at' => Carbon::now()->subMinutes(30), 'last_check_ok' => true]);
        $channel($this->company->id, NotificationChannel::SMS, ['enabled' => true, 'last_checked_at' => Carbon::now()->subMinutes(30), 'last_check_ok' => false]);
        $channel($this->company->id, NotificationChannel::WEB_PUSH, ['enabled' => true, 'last_checked_at' => Carbon::now()->subHours(5), 'last_check_ok' => true]);
        $channel($this->company->id, NotificationChannel::MOBILE_PUSH, ['enabled' => false]);
        $channel($other->id, NotificationChannel::EMAIL, ['enabled' => true, 'last_checked_at' => Carbon::now()->subMinutes(10), 'last_check_ok' => false]);
        SmsGatewayPhone::withoutGlobalScopes()->delete();
        SmsOutbox::withoutGlobalScopes()->delete();
        SmsGatewayPhone::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Office Nokia', 'token_hash' => str_repeat('a', 64),
            'is_active' => true, 'last_seen_at' => Carbon::now()->subMinutes(30)]);
        $sms = SmsOutbox::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'phone' => '01700000000', 'body' => 'x',
            'source' => SmsOutbox::NOTIFICATION, 'status' => SmsOutbox::WAITING]);
        SmsOutbox::withoutGlobalScopes()->whereKey($sms->id)->update(['created_at' => Carbon::now()->subHours(3)]);

        $readings = app(ServicesSource::class)->read(new HostSpec('this', '', 'proc', '', true));
        $mine = 'company:'.$this->company->id;
        $this->assertSame(Reading::OK, $this->find($readings, 'svc.channel', $mine.':email')?->state);
        $this->assertSame('channel_not_connected', $this->find($readings, 'svc.channel', $mine.':sms')?->reason);
        $this->assertSame('channel_not_checked', $this->find($readings, 'svc.channel', $mine.':web_push')?->reason, 'A check five hours old (line: 3 h) was taken as fresh.');
        $this->assertSame('channel_off', $this->find($readings, 'svc.channel', $mine.':mobile_push')?->reason);
        $this->assertSame('channel_not_connected', $this->find($readings, 'svc.channel', 'company:'.$other->id.':email')?->reason);
        $this->assertSame('phone_not_seen', $this->find($readings, 'svc.sms_phone', $mine.':'.SmsGatewayPhone::withoutGlobalScopes()->value('id'))?->reason);
        $waiting = $this->find($readings, 'svc.sms_waiting', $mine);
        $this->assertSame(1.0, $waiting?->value);
        $this->assertSame('sms_waiting_long', $waiting->reason);

        /* the board: the platform admin sees each channel across companies; a customer only its own company */
        app(SettingsService::class)->set('server.hosts', [['code' => 'this', 'name' => 'EBN', 'driver' => 'proc', 'url' => '', 'self' => true]]);
        foreach ($readings as $r) {
            $this->keep($r->key, $r->value, $r->subject, $r->state, $r->reason, $r->detail);
        }

        $platform = collect($this->board()['sections']['services']['channels'])->keyBy('channel');
        $this->assertSame(2, $platform['email']['on']);
        $this->assertSame(1, $platform['email']['ok']);
        $this->assertSame(Reading::BAD, $platform['email']['state'], 'One company whose email does not connect is a problem for the platform.');
        $this->assertSame('no_sms_balance', $this->board()['sections']['services']['sms_balance']['reason'], 'An SMS balance nobody reports was shown.');

        /* ⭐ use per company (platform only): counts that match the tables they come from */
        $row = collect($this->board()['access'])->firstWhere('id', $this->company->id);
        $this->assertSame(\Illuminate\Support\Facades\DB::table('company_user')->where('company_id', $this->company->id)->where('is_active', true)->count(), $row['usage']['people']);
        $this->assertSame(\Illuminate\Support\Facades\DB::table('branches')->where('company_id', $this->company->id)->count(), $row['usage']['branches']);

        $own = app(ServerBoard::class)->for(['level' => WatchLevel::OwnServer, 'as' => ServerAccess::AS_SUPER_ADMIN], (int) $other->id);
        $this->assertSame(['email'], collect($own['sections']['services']['channels'])->pluck('channel')->all(), '⛔ A customer saw another company\'s channels.');
        $this->assertSame([], $own['sections']['services']['phones'], '⛔ A customer saw another company\'s SMS phone.');
        $this->assertSame(Reading::UNAVAILABLE, $own['sections']['services']['sms_waiting']['state']);
    }

    public function test_one_run_keeps_every_host_and_the_second_run_turns_counters_into_rates(): void
    {
        config(['app.url' => 'http://localhost']);
        $this->app->instance(ProcDriver::class, new ProcDriver($this->fakeRoot($this->procFiles()), 0));
        Http::fake(function () {
            $this->prometheusAsked++;

            return $this->prometheusDown ? Http::response('', 503) : Http::response(['status' => 'success', 'data' => ['resultType' => 'vector', 'result' => []]]);
        });
        app(SettingsService::class)->set('server.hosts', [
            ['code' => 'this', 'name' => 'EBN', 'driver' => 'proc', 'url' => '', 'self' => true],
            ['code' => 'mac', 'name' => 'Mac mini', 'driver' => 'prometheus', 'url' => 'http://prom.test', 'self' => false],
        ]);

        $first = Carbon::now();
        $kept = app(Collector::class)->run($first);
        $this->assertGreaterThan(0, $kept['this'] ?? 0);
        $this->assertGreaterThan(0, $kept['mac'] ?? 0);
        $this->assertSame('first_run', ServerReading::query()->ofHost('this')->where('key', 'net.in_mbps')->value('reason'));

        $second = $first->copy()->addMinutes(5);
        Carbon::setTestNow($second);
        app(Collector::class)->run($second);

        $rate = ServerReading::query()->ofHost('this')->where('key', 'net.in_mbps')->where('taken_at', $second)->firstOrFail();
        $this->assertSame(Reading::INFO, $rate->state);
        $this->assertSame(0.0, $rate->number(), 'The same counter five minutes later is not 0 Mbps.');
        $this->assertSame(300, $rate->detail['over_seconds']);

        $this->assertNotNull(ServerReading::query()->ofHost('this')->where('key', 'db.version')->first(), 'The database source did not run on the self host.');
        /* ⛔ gate 8 Dec: two sources were listed by a name that did not resolve, and every run filed them as "source_failed" */
        $this->assertSame([], ServerReading::query()->where('key', 'like', 'source.%')->pluck('detail')->all(), 'A source of the collector broke.');
        $this->assertNull(ServerReading::query()->ofHost('mac')->where('key', 'db.version')->first(), '⛔ This app\'s database was filed under another host.');

        $mac = $this->board('mac');
        $this->assertSame('mac', $mac['host']['code']);
        $this->assertSame('prometheus_no_series', $mac['sections']['cpu']['percent']['reason']);
        $this->assertSame('not_this_app', $mac['sections']['database']['reason']);

        $self = $this->board();
        $this->assertSame('this', $self['host']['code']);
        $this->assertSame(72.0, $self['sections']['temp']['value']);
        $this->assertSame('warm', $self['sections']['temp']['band']);
        $this->assertArrayHasKey('offsite', $self['sections']['backups']);
        $this->assertCount(2, $self['hosts']);

        /* ⭐ the page draws every section from these readings — and says "not given" with words where the server gives nothing */
        $platform = \App\Models\User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $page = $this->actingAs($platform)->get(route('system_admin.server', ['range' => '1h']))->assertOk();
        foreach (['cpu', 'ram', 'temp', 'disks', 'uptime', 'containers', 'last-backup', 'web', 'network', 'io', 'database', 'backups', 'domains', 'jobs', 'services', 'usage', 'security', 'app', 'access'] as $section) {
            $page->assertSee('data-sv="'.$section.'"', false);
        }
        $page->assertSee('data-disk="app"', false)->assertSee(__('system_admin::server.ui.not_given'))
            ->assertSee(__('system_admin::server.reason.not_measured_yet'));
        $this->actingAs($platform)->get(route('system_admin.server', ['host' => 'mac']))->assertOk()
            ->assertSee(__('system_admin::server.reason.prometheus_no_series'));

        /* ⓘ Prometheus down → every figure says so, and it is asked only once */
        $this->prometheusDown = true;
        $this->prometheusAsked = 0;
        ServerReading::query()->delete();
        app(Collector::class)->run(Carbon::now()->addMinutes(5));
        $this->assertSame('prometheus_unreachable', ServerReading::query()->ofHost('mac')->where('key', 'ram.total_bytes')->value('reason'));
        $this->assertSame(1, $this->prometheusAsked, 'A Prometheus that answered 503 was asked again for every figure.');
    }
}
