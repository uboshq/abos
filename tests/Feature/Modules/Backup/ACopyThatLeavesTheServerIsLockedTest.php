<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Backup;

use App\Core\Services\Backup\BackupSeal;
use App\Core\Services\BackupService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Backup\Models\BackupDestination;
use App\Modules\Backup\Services\BackupRunner;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

/**
 * A backup copy that leaves the server is locked when a key is set (31 Dec 2026): it opens only with that key, a cut or
 * changed one never opens half way, the server's own copy stays open, and without a key nothing changes.
 */
final class ACopyThatLeavesTheServerIsLockedTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->root = storage_path('framework/testing/backup-lock');
        File::deleteDirectory($this->root);
        foreach (['main', 'mirror', 'pen'] as $d) {
            File::ensureDirectoryExists($this->root.'/'.$d);
        }
        config(['abos.backup.path' => $this->root.'/main', 'abos.backup.mirror' => $this->root.'/mirror', 'abos.backup.key' => BackupSeal::newKey()]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_the_mirror_and_the_pen_drive_get_locked_copies_and_a_locked_copy_restores(): void
    {
        $this->pen();
        $run = app(BackupRunner::class)->runNow(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->assertSame('success', $run->status);

        $own = $this->root.'/main/'.$run->file;
        $this->assertSame([$own], glob($this->root.'/main/*'), 'the server keeps its own open copy and nothing else');
        $this->assertFalse(BackupSeal::isSealed($own));

        foreach (['mirror', 'pen'] as $where) {
            $this->assertSame([$this->root.'/'.$where.'/'.$run->file.'.lock'], glob($this->root.'/'.$where.'/*'), 'only the locked copy: '.$where);
            $this->assertStringNotContainsString("\x1f\x8b", substr((string) file_get_contents($this->root.'/'.$where.'/'.$run->file.'.lock'), 0, 60));
        }
        $this->assertSame($this->root.'/mirror/'.$run->file.'.lock', str_replace('\\', '/', (string) app(BackupService::class)->latestMirror()));

        // straight from the pen drive: the restore road opens it by itself and leaves no open file behind
        $check = app(BackupService::class)->verify($this->root.'/pen/'.$run->file.'.lock');
        $this->assertGreaterThan(100, $check['tables']);
        $this->assertCount(1, (array) glob($this->root.'/pen/*'));
    }

    public function test_a_wrong_key_a_cut_or_a_changed_copy_never_opens_and_leaves_nothing(): void
    {
        $seal = app(BackupSeal::class);
        $plain = $this->root.'/plain';
        // three pieces and a bit
        file_put_contents($plain, random_bytes(3 * 1048576 + 77));
        $seal->seal($plain, $this->root.'/a.lock');
        $seal->unseal($this->root.'/a.lock', $this->root.'/back');
        $this->assertFileEquals($plain, $this->root.'/back');

        $whole = (string) file_get_contents($this->root.'/a.lock');
        $bad = [
            'cut in the middle' => substr($whole, 0, 1500000),
            'cut exactly after a piece' => substr($whole, 0, 10 + 8 + 24 + 2 * (1048576 + 17)),
            'one byte changed' => substr_replace($whole, chr(ord($whole[2000000]) ^ 1), 2000000, 1),
            'something added' => $whole.'x',
        ];
        foreach ($bad as $how => $bytes) {
            file_put_contents($this->root.'/bad.lock', $bytes);
            $this->assertRefused($seal, $this->root.'/bad.lock', $how);
        }

        config(['abos.backup.key' => BackupSeal::newKey()]);
        $this->assertRefused($seal, $this->root.'/a.lock', 'another key');
        config(['abos.backup.key' => null]);
        $this->assertRefused($seal, $this->root.'/a.lock', 'no key');
    }

    /** @return array<string, array{0: int}> */
    public static function sizes(): array
    {
        return ['empty' => [0], 'one byte' => [1], 'exactly one piece' => [1048576], 'one more' => [1048577]];
    }

    #[DataProvider('sizes')]
    public function test_every_size_comes_back_the_same(int $bytes): void
    {
        file_put_contents($this->root.'/p', $bytes > 0 ? random_bytes($bytes) : '');
        app(BackupSeal::class)->seal($this->root.'/p', $this->root.'/p.lock');
        app(BackupSeal::class)->unseal($this->root.'/p.lock', $this->root.'/q');
        $this->assertFileEquals($this->root.'/p', $this->root.'/q');
    }

    public function test_the_downloaded_file_is_locked_too_and_a_broken_key_gives_no_file(): void
    {
        $made = app(BackupService::class)->run(now());
        $url = route('backup.download', basename($made['file']));

        $sent = $this->get($url)->assertOk()->assertDownload(basename($made['file']).'.lock')->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $sent);
        $copy = $sent->getFile()->getPathname();
        $this->assertTrue(BackupSeal::isSealed($copy));
        app(BackupSeal::class)->unseal($copy, $this->root.'/back.gz');
        $this->assertFileEquals($made['file'], $this->root.'/back.gz');
        File::delete($copy);

        config(['abos.backup.key' => 'not-a-key']);
        $this->from(route('backup.index'))->get($url)->assertRedirect(route('backup.index'))->assertSessionHasErrors('backup');
    }

    public function test_a_broken_key_sends_no_open_copy_out_and_says_so(): void
    {
        $this->pen();
        config(['abos.backup.key' => 'not-a-key', 'abos.backup.mirror' => null]);
        $run = app(BackupRunner::class)->runNow(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->assertSame('partial', $run->status);
        $this->assertSame([], glob($this->root.'/pen/*'));
        $this->assertSame(__('backup::error.bad_key'), BackupDestination::query()->latest('id')->firstOrFail()->last_error);
        $this->get(route('backup.policy.index'))->assertOk()->assertSee('data-backup-lock="bad"', false);
    }

    public function test_without_a_key_everything_is_as_before(): void
    {
        config(['abos.backup.key' => '']);
        $this->pen();
        $run = app(BackupRunner::class)->runNow(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        foreach (['mirror', 'pen'] as $where) {
            $this->assertFileEquals($this->root.'/main/'.$run->file, $this->root.'/'.$where.'/'.$run->file);
        }
        $this->get(route('backup.policy.index'))->assertOk()->assertSee('data-backup-lock="off"', false);
        $this->get(route('backup.dr.index'))->assertOk()->assertDontSee('data-dr-lock', false);
    }

    public function test_the_screens_and_the_command_show_the_mark_never_the_key(): void
    {
        $mark = app(BackupSeal::class)->keyMark();
        $secret = substr((string) config('abos.backup.key'), 7);
        $this->get(route('backup.policy.index'))->assertOk()->assertSee($mark)->assertDontSee($secret);
        $this->get(route('backup.dr.index'))->assertOk()->assertSee($mark)->assertDontSee($secret);
        $this->artisan('abos:backup-key')->expectsOutputToContain($mark)->doesntExpectOutputToContain($secret)->assertSuccessful();

        config(['abos.backup.key' => null]);
        $this->artisan('abos:backup-key')->expectsOutputToContain('ABOS_BACKUP_KEY=base64:')->assertSuccessful();
    }

    private function assertRefused(BackupSeal $seal, string $file, string $how): void
    {
        try {
            $seal->unseal($file, $this->root.'/out');
            $this->fail('it opened: '.$how);
        } catch (RuntimeException) {
            $this->assertFileDoesNotExist($this->root.'/out', $how);
        }
    }

    private function pen(): void
    {
        BackupDestination::query()->create(['company_id' => CompanyContext::id(), 'name' => 'Pen drive', 'driver' => 'local', 'kind' => 'offline',
            'config' => ['path' => $this->root.'/pen'], 'is_active' => true]);
    }
}
