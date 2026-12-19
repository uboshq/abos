<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * sms_outbox.source was 16 long while the modules queued under longer names ('beauty_booking_code', 'commerce_subscription'):
 * on the demo (19 Dec 2026) every online booking died with a 500 at the phone code. Every name a module queues under must fit.
 */
final class EverySmsSourceFitsTheOutboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_source_name_written_in_the_code_fits_the_column(): void
    {
        $width = $this->width();
        $found = [];
        foreach ((new Finder)->files()->in(app_path())->name('*.php')->contains('SmsOutboxService') as $file) {
            $code = $file->getContents();
            // each call's arguments, cut at its own ");" - a plain cut, a lazy /s regex over whole files took minutes
            for ($at = strpos($code, '->queue('); $at !== false; $at = strpos($code, '->queue(', $at + 8)) {
                $args = substr($code, $at + 8, 600);
                $end = strpos($args, ');');
                $args = $end === false ? $args : substr($args, 0, $end);
                preg_match_all("/'([a-z][a-z0-9_]*)'\s*(?:,\s*(?:\(int\)|\\$|null\b|\d)|$)/", $args, $names);
                foreach ($names[1] as $name) {
                    $found[$name] = $file->getRelativePathname();
                }
            }
        }

        $this->assertArrayHasKey('beauty_booking_code', $found, 'the scan must see the online booking code - else it proves nothing');
        foreach ($found as $name => $where) {
            $this->assertLessThanOrEqual($width, strlen($name), "sms_outbox.source is {$width} long; '{$name}' ({$where}) does not fit");
        }
    }

    public function test_the_longest_names_go_into_the_outbox(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        foreach (['beauty_booking_code', 'beauty_portal_code', 'commerce_subscription'] as $source) {
            $row = app(SmsOutboxService::class)->queue('01715550201', 'code 123456', $source, 1);
            $this->assertSame($source, $row->fresh()->source);
        }
    }

    private function width(): int
    {
        foreach (Schema::getColumns('sms_outbox') as $column) {
            if ($column['name'] === 'source' && preg_match('/\((\d+)\)/', (string) $column['type'], $m) === 1) {
                return (int) $m[1];
            }
        }
        $this->fail('sms_outbox.source has no length');
    }
}
