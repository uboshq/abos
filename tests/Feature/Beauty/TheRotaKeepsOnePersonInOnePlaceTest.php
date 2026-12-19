<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Rota\RotaEngine;
use App\Core\Engines\Rota\RotaRefused;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Shift;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ রোস্টার ইঞ্জিন: শিফট আর বিরতি (বিরতি শিফটের ভেতরে, একটার ওপর আরেকটা নয়), অন্য শাখায় বদলি কিন্তু একই সময়ে দুই শাখায় নয়,
 *   একই কর্মী-শাখা-দিনে একটাই শিফট (বদলালে সারি বাড়ে না), আগের সপ্তাহ নকল (আগে থেকে বসানো দিন বাদ), সপ্তাহের ছক আর ঘণ্টা।
 */
final class TheRotaKeepsOnePersonInOnePlaceTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->branch = (int) CompanyContext::branchId();
    }

    private function refused(callable $call): string
    {
        try {
            $call();
        } catch (RotaRefused $e) {
            return $e->reason;
        }
        $this->fail('⛔ রোস্টার "না" বলেনি।');
    }

    public function test_shifts_breaks_transfers_and_a_copied_week(): void
    {
        $rota = app(RotaEngine::class);
        $other = (int) Branch::query()->create(['code' => 'BW2', 'name_en' => 'Second salon', 'name_bn' => 'দ্বিতীয় সেলুন'])->id;
        $pro = Professional::query()->create(['display_name' => 'Tania', 'home_branch_id' => $this->branch, 'engagement' => 'staff']);
        $monday = CarbonImmutable::parse('2026-07-06'); // সোমবার
        $day = $monday->toDateString();

        $rota->put((int) $pro->id, $this->branch, $day, '10:00', '19:00', [['13:00', '14:00']], null);
        $rota->put((int) $pro->id, $this->branch, $day, '10:00', '20:00', [['13:00', '14:00'], ['17:00', '17:15']], null);
        $this->assertSame(1, Shift::query()->where('professional_id', $pro->id)->count(), '⛔ একই দিনে দ্বিতীয় শিফট-সারি।');

        $this->assertSame('bad_time', $this->refused(fn () => $rota->put((int) $pro->id, $this->branch, $day, '19:00', '10:00', [], null)));
        $this->assertSame('bad_break', $this->refused(fn () => $rota->put((int) $pro->id, $this->branch, $day, '10:00', '19:00', [['18:30', '19:30']], null)));
        $this->assertSame('bad_break', $this->refused(fn () => $rota->put((int) $pro->id, $this->branch, $day, '10:00', '19:00', [['13:00', '14:00'], ['13:30', '13:45']], null)));

        // বদলি: সেদিন সন্ধ্যায় অন্য শাখায় ঠিক আছে, কিন্তু একই সময়ে নয়
        $this->assertSame('overlap', $this->refused(fn () => $rota->put((int) $pro->id, $other, $day, '18:00', '21:00', [], null)));
        $rota->put((int) $pro->id, $other, $monday->addDay()->toDateString(), '11:00', '18:00', [], null);

        $grid = $rota->week($this->branch, $monday);
        $row = collect($grid['people'])->firstWhere('id', (int) $pro->id);
        $this->assertSame('shift', $row['cells'][$day]['kind']);
        $this->assertSame('elsewhere', $row['cells'][$monday->addDay()->toDateString()]['kind']);
        $this->assertSame(10 * 60 - 75, $row['minutes'], '⛔ সপ্তাহের ঘণ্টা থেকে বিরতি বাদ যায়নি।');

        // আগের সপ্তাহ নকল — আগে থেকে বসানো দিন বাদ
        $next = $monday->addWeek();
        $rota->put((int) $pro->id, $this->branch, $next->toDateString(), '12:00', '16:00', [], null);
        $this->assertSame(['copied' => 0, 'skipped' => 1], $rota->copyWeek($this->branch, $monday, $next, null));
        $this->assertSame('12:00', substr((string) Shift::query()->where('professional_id', $pro->id)->whereDate('date', $next->toDateString())->value('start'), 0, 5));

        $this->assertTrue($rota->remove((int) $pro->id, $this->branch, $day));
        $this->assertSame('nothing_to_copy', $this->refused(fn () => $rota->copyWeek($this->branch, $monday->subWeeks(3), $monday->subWeeks(2), null)));
    }
}
