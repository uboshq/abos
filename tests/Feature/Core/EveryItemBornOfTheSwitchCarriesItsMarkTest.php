<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Engines\Dashboard\DashboardEngine;
use App\Core\Engines\Dashboard\Listing;
use App\Core\Module\ModuleRegistry;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⛔ Mac run r156e (৯ ডিসেম্বর ২০২৬, 1.5.6 প্রার্থী f7468dbf2): নিজের রূপের গ্রাফের বোর্ড ([[DashboardDefinition::onOwnBoard()]])
 * পাতার বাকি সূচক, চার্ট আর "নাম + অঙ্ক" তালিকা বোর্ডে তোলে। ক্রয়ের "এ মাসের ফেরত" আর "সইয়ের অপেক্ষায় বিল" তৈরিই হয় কেবল
 * নতুন-ড্যাশবোর্ডের সুইচ চালু থাকলে — তাই "এক নজরে" কার্ডটা সুইচ চালুতে ছিল, বন্ধে নেই
 * ([[EveryGraphBoardDrawsTheSameWithTheSwitchOnOrOffTest]] লাল; live 1.5.5-এ এরা টাইল ছিল, বোর্ডে নয়)।
 *
 * সারাই: এমন জিনিসে চিহ্ন [[Stat::$onlyWithNewBoards]] — বোর্ড চিহ্ন-ওয়ালা জিনিস তোলে না, সেগুলো আগের মতো নিজের জায়গায়।
 *
 * দাবি (প্রতিটা মডিউল, যার পাতায় মাথায় গ্রাফের বোর্ড আছে): বোর্ডে উঠতে পারে এমন প্রতিটা জিনিস — বোর্ডের `covers`-এ নেই এমন
 * সূচক আর চার্ট, আর "নাম + অঙ্ক" তালিকা — চিহ্নিত **ঠিক তখনই**, যখন সুইচ বন্ধে সংজ্ঞায় ঐ নামের জিনিসটা নেই।
 * চিহ্ন ভুলে গেলে লাল, আর অকারণে চিহ্ন দিলেও লাল (তাহলে বোর্ড থেকে বিনা কারণে একটা কার্ড সরে যেত)।
 */
final class EveryItemBornOfTheSwitchCarriesItsMarkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-21 12:00:00'));
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_every_item_that_could_reach_the_board_is_marked_exactly_when_the_switch_gives_it_birth(): void
    {
        $engine = app(DashboardEngine::class);
        /** @var User $user */
        $user = auth()->user();
        $wrong = [];
        $boards = 0;

        foreach (app(ModuleRegistry::class)->all() as $module) {
            if ($module->dashboard === null) {
                continue;
            }

            config(['abos.dashboards_v2' => false]);
            $off = $engine->for($module->code, $user);
            config(['abos.dashboards_v2' => true]);
            $on = $engine->for($module->code, $user);

            $board = collect($on->sections)->first(fn (array $s) => $s['view'] === 'dashboard.viz-board' && ($s['place'] ?? 'bottom') === 'top');
            if ($board === null || $on->board) {
                continue; // ⓘ বোর্ড নেই (বা পাতা কেবল বোর্ড) — কিছুই ওঠে না
            }
            $boards++;
            $covered = array_flip(array_map('strval', $board['covers'] ?? []));

            $born = fn (array $offItems, string $label): bool => ! in_array($label, array_map(fn ($i) => $i->label, $offItems), true);
            $check = function (string $kind, object $item, array $offItems) use ($module, $born, &$wrong): void {
                $isBorn = $born($offItems, $item->label);
                if ($item->onlyWithNewBoards !== $isBorn) {
                    $wrong[] = "{$module->code} · {$kind} \"{$item->label}\" — ".($isBorn ? 'সুইচে জন্মায়, চিহ্ন নেই' : 'সুইচ ছাড়াও আছে, তবু চিহ্ন');
                }
            };

            foreach ($on->stats as $stat) {
                if (! isset($covered[$stat->label])) {
                    $check('সূচক', $stat, $off->stats);
                }
            }
            foreach ($on->panels as $panel) {
                if (! isset($covered[$panel->label])) {
                    $check('চার্ট', $panel, $off->panels);
                }
            }
            foreach ($on->listings as $listing) {
                if (! isset($covered[$listing->label]) && self::couldBeChart($listing)) {
                    $check('তালিকা', $listing, $off->listings);
                }
            }
        }

        config(['abos.dashboards_v2' => false]);

        $this->assertGreaterThan(0, $boards, 'দাবির ভিত্তি নেই — কোনো মডিউলের পাতায় মাথায় গ্রাফের বোর্ড পাওয়া গেল না।');
        $this->assertSame([], $wrong, "⛔ চিহ্ন (onlyWithNewBoards) সুইচের সাথে মেলে না:\n".implode("\n", $wrong));
    }

    /**
     * [[DashboardDefinition::chartable()]]-এর গড়ন — সারির সংখ্যা বাদে: ডেমোতে আজ এক সারি থাকলেও কাল দুই সারিতে তালিকাটা বোর্ডে উঠবে,
     * তাই চিহ্নের দাবি গড়ন দেখে, উপাত্ত দেখে নয়।
     */
    private static function couldBeChart(Listing $l): bool
    {
        return count($l->columns) === 2 && $l->note === null && $l->total === null && ! $l->hero
            && count(array_filter($l->columns, fn (array $c): bool => ($c['numeric'] ?? false) === true)) === 1;
    }
}
