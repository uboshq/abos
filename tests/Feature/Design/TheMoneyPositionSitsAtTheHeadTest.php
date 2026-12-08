<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * হোমের মাথা — মালিকের নকশা, ১ অক্টোবর ২০২৬; নতুন রূপ (পরিকল্পনা ২), ৫ অক্টোবর ২০২৬।
 *
 * ⭐ মাথার সারিতে ডানে "হাতে ও ব্যাংকে মোট" কার্ড (হাতে নগদ · MFS · ব্যাংক · পথে) — মালিক লাল দাগে রেখেছেন।
 * ⓘ বাঁয়ের বড় "ব্যবসার কমান্ড সেন্টার" লেখা পরিকল্পনা ২-এ উঠে গেছে (জায়গা খেত, কাজ ছিল না)।
 * ⓘ টাকার অবস্থান কোনো কালপর্বের নয় — আজ/মাস/বছর যেটাই বাছা হোক, কার্ডটা মাথায় থাকে।
 * ⛔ আর নিচের সারিতে কার্ডটা দ্বিতীয়বার আসে না: একই সংখ্যা দুই জায়গায় থাকলে মালিক ভাবেন দুইটা আলাদা টাকা।
 * ⚠️ যাঁর টাকার অনুমতি নেই, তাঁর মাথায় শুধু শিরোনাম — কার্ড নয়।
 * ⭐ ১৮ নভেম্বর ২০২৬: কার্ডটা মাথা থেকে চার্টের নিচে নেমেছে (মালিক, নীল প্যানেলের নমুনা) — প্রথম দাবিতে লেখা।
 */
final class TheMoneyPositionSitsAtTheHeadTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ⭐ ১৮ নভেম্বর ২০২৬ থেকে টাকার বাক্স মাথায় নয়, ৮টা চার্টের ঠিক নিচে, সূচকের পাশে — মালিক: "সব গ্রাফ একদম উপরে, শুরুর
     * পর্দাতেই" (নীল প্যানেলের নমুনা)। ⓘ ১ অক্টোবরের "মাথার সারিতে" দাবিটা এই নতুন সিদ্ধান্তে বদলেছে; বাকি সব একই — একবারই,
     * সব কালপর্বে, সূচকে দ্বিতীয়বার নয়।
     */
    public function test_the_owner_sees_the_money_position_once_right_under_the_charts_whatever_the_period(): void
    {
        [$owner] = $this->people();

        foreach (['today', 'month', 'year'] as $period) {
            $response = $this->actingAs($owner)->get(route('dashboard', ['period' => $period]))->assertOk();
            $html = (string) $response->getContent();

            $this->assertStringContainsString('data-command-head', $html, "{$period}: কমান্ড সেন্টারের মাথা নেই।");
            $this->assertStringNotContainsString(e(__('home.command_center')), $html, "{$period}: ⛔ পুরনো বড় শিরোনাম ফিরে এসেছে।");
            $this->assertSame(1, substr_count($html, 'data-money-position'), "{$period}: টাকার অবস্থানের কার্ড একবার নেই।");

            $label = $this->positionLabel($response->viewData('groups'));
            $this->assertNotNull($label, 'মালিকের জন্য হিসাব মডিউল টাকার অবস্থান দেয়নি।');

            $head = $this->between($html, 'data-command-head', '</section>');
            $this->assertStringNotContainsString('data-money-position', $head, "{$period}: ⛔ টাকার বাক্স আবার মাথায় — চার্ট নিচে নেমে যায়।");
            $unit = $this->between($html, 'data-home-unit="kpis"', 'data-home-unit="work"');
            $this->assertStringContainsString('data-money-position', $unit, "{$period}: টাকার বাক্স সূচকের ভাগে নেই।");
            $this->assertStringContainsString(e($label), $unit, "{$period}: \"{$label}\" সূচকের পাশের বাক্সে নেই।");
            $this->assertLessThan(strpos($html, 'data-money-position'), strpos($html, 'data-home-board-charts'),
                "{$period}: ⛔ টাকার বাক্স চার্টের আগে — মালিকের ক্রম চার্ট আগে।");
            $kpis = $this->between($html, 'data-kpis', '</section>');
            $this->assertStringNotContainsString(e($label), $kpis,
                "{$period}: \"{$label}\" মূল সূচকেও বসে গেছে — একই টাকা দুই জায়গায়।");
        }
    }

    public function test_someone_without_the_money_door_gets_the_heading_but_no_money_card(): void
    {
        [, $sales] = $this->people();

        $html = (string) $this->actingAs($sales)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-command-head', $html);
        $this->assertStringNotContainsString('data-money-position', $html, '⛔ টাকার অনুমতি ছাড়াই টাকার অবস্থান দেখা গেছে।');
    }

    /**
     * ⭐ ব্যবসার চিত্র — প্রতিটা মডিউলের প্রধান চার্ট হোমে, আর সেটা মডিউলের নিজের পর্দার প্রথম চার্টই।
     * ⛔ যে মডিউলের দরজা যাঁর জন্য বন্ধ, তাঁর হোমে সেই চার্ট নেই — বিক্রয়কর্মী হিসাবের চার্ট পান না।
     */
    public function test_each_module_lends_its_lead_chart_to_the_home_and_only_to_those_who_may_open_it(): void
    {
        [$owner, $sales] = $this->people();

        $response = $this->actingAs($owner)->get(route('dashboard'))->assertOk();
        $html = (string) $response->getContent();
        // ⓘ হোমে কেবল config-এর ৮টা মডিউলের চার্ট (পরিকল্পনা ২, ৫ অক্টোবর ২০২৬); বাকিগুলো নিজের পাতায়
        $rows = array_values(array_filter($response->viewData('overall'),
            fn (array $row) => $row['panel'] !== null && in_array($row['module'], config('abos.home_pictures'), true)));

        $this->assertNotEmpty($rows, 'মালিকের হোমে একটাও মডিউলের চার্ট নেই।');
        $this->assertStringContainsString('data-business-pictures', $html);

        $pictures = $this->between($html, 'data-business-pictures', '</section>');

        foreach ($rows as $row) {
            $door = route('module.dashboard', ['module' => $row['module']]);
            $this->assertStringContainsString('href="'.e($door).'"', $pictures, "\"{$row['module']}\"-এর চার্টে নিজের পর্দার দরজা নেই।");
            $this->actingAs($owner)->get($door)->assertOk();
            // ⓘ মডিউলের পুরো সংজ্ঞা, পাতার রূপ নয় — মালিকের চূড়ান্ত নমুনার পাতা (বোর্ড, ১০ নভেম্বর ২০২৬ রাত) চার্ট-তালিকা আঁকে না,
            //   কিন্তু হোম সেগুলো সংজ্ঞা থেকেই পড়ে ([[DashboardDefinition::forPage()]])
            //   হোমের বাছা সময়েই (আজ/এ মাস/এ বছর) — সময় মানা চার্টের নাম সময়ের সাথে বদলায় ([[HomePeriod::chosen()]])
            $own = \App\Core\Dashboard\HomePeriod::during((string) $response->viewData('period'),
                fn () => app(\App\Core\Engines\Dashboard\DashboardEngine::class)->for($row['module'], $owner));

            /*
             * ⭐ মডিউল হোমের জন্য একটা তালিকা চিহ্নিত করলে ([[Listing::$onHome]], মালিকের অনুমোদিত নমুনা, ২০ অক্টোবর ২০২৬ — অনুমোদনের
             * কার্ডে কাগজের তালিকা আর চিপ) কার্ডটা সেই তালিকার। ⓘ যাচাই একই কড়া: নামটা হোমে আছে, আর ওটা মডিউলের নিজের পাতারই
             * হোম-তালিকা — অন্য কোথাও থেকে নয়।
             */
            if (($row['listing'] ?? null) !== null) {
                $this->assertStringContainsString(e($row['listing']->label), $pictures, "\"{$row['module']}\"-এর হোম-তালিকার নাম হোমে নেই।");
                $ownHome = collect($own->listings)->first(fn ($l) => $l->onHome);
                $this->assertNotNull($ownHome, "\"{$row['module']}\": হোমে তালিকা, অথচ নিজের পাতায় হোমের জন্য চিহ্নিত তালিকা নেই।");
                $this->assertSame($ownHome->label, $row['listing']->label, "\"{$row['module']}\": হোমের তালিকা আর নিজের পাতার হোম-তালিকা আলাদা।");

                continue;
            }

            $this->assertStringContainsString(e($row['panel']->label), $pictures, "\"{$row['module']}\"-এর চার্টের নাম হোমে নেই।");
            $this->assertSame($own->panels[0]->label, $row['panel']->label, "\"{$row['module']}\": হোমের চার্ট আর নিজের পর্দার প্রথম চার্ট আলাদা।");
        }

        $salesRows = $this->actingAs($sales)->get(route('dashboard'))->assertOk()->viewData('overall');
        $this->assertNotContains('accounts', array_column($salesRows, 'module'), '⛔ বিক্রয়কর্মী হিসাবের চার্ট পেয়েছেন।');
    }

    /**
     * ⭐ হোমে প্রতিটা মডিউলের কেবল প্রথম চার্ট, config-এর ক্রমে — সুইচ চালু বা বন্ধ দুই অবস্থাতেই (পরিকল্পনা ২,
     * ৫ অক্টোবর ২০২৬)। ⛔ একটা মডিউলের পরের চার্ট হোমে নয় — আগে নতুন হোম সবগুলো আনত, আর হিসাব চারবার বসত।
     */
    public function test_the_home_shows_each_listed_module_once_with_its_first_chart(): void
    {
        [$owner] = $this->people();

        foreach ([true, false] as $on) {
            config(['abos.dashboards_v2' => $on]);
            $response = $this->actingAs($owner)->get(route('dashboard'))->assertOk();
            $html = (string) $response->getContent();
            $pictures = $this->between($html, 'data-business-pictures', '</section>');
            $later = 0;

            preg_match_all('/data-picture="([a-z_]+)"/', $pictures, $m);
            $this->assertSame(array_values(array_intersect(config('abos.home_pictures'), $m[1])), $m[1], '⛔ চার্ট config-এর ক্রমে নয়।');
            $this->assertSame(array_unique($m[1]), $m[1], '⛔ একটা মডিউলের চার্ট দুইবার।');

            foreach ($response->viewData('overall') as $row) {
                if (! in_array($row['module'], $m[1], true)) {
                    continue;
                }
                foreach ($row['panels'] as $i => $panel) {
                    if ($i === 0 || $panel->label === $row['panels'][0]->label) {
                        continue;
                    }
                    $later++;
                    $this->assertStringNotContainsString('<span class="block truncate text-2xs text-(--color-ink-muted)">'.e($panel->label).'</span>', $pictures,
                        "⛔ \"{$row['module']}\"-এর পরের চার্ট \"{$panel->label}\" হোমে।");
                }
            }

            $this->assertGreaterThan(0, $later, 'কোনো মডিউলের দ্বিতীয় চার্টই নেই — পরীক্ষাটা কিছু দেখেনি।');
        }
    }

    /**
     * ⭐ ব্যতিক্রম কেন্দ্র — যা আটকে আছে তার প্রতিটা একটা কার্ড, আর কার্ডে পদক্ষেপের দরজা।
     * ⛔ যেটার সংখ্যা শূন্য, সেটার কার্ড নেই — শুধু "বাকিগুলোতে কিছু নেই" এক লাইনে।
     */
    public function test_every_waiting_item_gets_a_card_with_a_door_in_the_exception_center(): void
    {
        [$owner] = $this->people();

        $response = $this->actingAs($owner)->get(route('dashboard'))->assertOk();
        $html = (string) $response->getContent();
        $todo = $response->viewData('groups')['todo'];
        // ⓘ মূল সূচকে যা আছে, ব্যতিক্রমে তা আর নয় (পরিকল্পনা ২) — নাম মিলিয়ে বাদ
        $kpiLabels = array_map(fn ($w) => $w->label, $response->viewData('groups')['kpi'] ?? []);

        $this->assertNotEmpty($todo);
        $this->assertStringContainsString('data-exception-center', $html);
        $center = $this->between($html, 'data-exception-center', '</section>');
        // ⓘ ১ নভেম্বর ২০২৬ থেকে অপেক্ষার প্রথম চারটা মাথার "আজ যা করতে হবে"-তে (মালিকের অনুমোদিত নমুনা) — দরজা সেখানে বা নিচের
        //   তালিকায়, ঠিক একটায়
        $strip = str_contains($html, 'data-home-today-work') ? $this->between($html, 'data-home-today-work', '</section>') : '';

        foreach ($todo as $widget) {
            if (in_array($widget->label, $kpiLabels, true)) {
                $this->assertStringNotContainsString('href="'.e($widget->href).'"', $center, "⛔ \"{$widget->label}\" মূল সূচকে আছে, ব্যতিক্রমেও বসেছে।");

                continue;
            }
            $digits = (int) preg_replace('/\D/', '', strtr($widget->value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));

            if ($digits > 0) {
                $doors = substr_count($center, 'href="'.e($widget->href).'"') + substr_count($strip, 'href="'.e($widget->href).'"');
                $this->assertSame(1, $doors, "\"{$widget->label}\" আটকে আছে, অথচ কার্ডে দরজা নেই — বা দুই জায়গায়।");
                $this->assertStringContainsString(e($widget->label), $center.$strip);
            } else {
                $this->assertStringNotContainsString('href="'.e($widget->href).'"', $center.$strip, "\"{$widget->label}\" শূন্য, তবু কার্ড বসেছে।");
            }
        }
    }

    /** @return array{0: User, 1: User} */
    private function people(): array
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        // ⓘ এই দাবি সাধারণ হোম/রেলের — ১৯ নভেম্বর ২০২৬ থেকে ডিফল্ট নতুন "ABOS" (রেল নেই, নিজের বোর্ড), তাই Dynamics 365-এ বাঁধা (৭ ডিসেম্বর ২০২৬ থেকে ABOS-এর পাঁচ রূপেই বোর্ড; D365-এ রেল আর সাধারণ হোম)
        return array_map(fn (User $u) => tap($u, fn (User $x) => $x->forceFill(['ui' => 'dynamic'])->save()), [
            User::query()->where('email', 'owner@abos.test')->firstOrFail(),
            User::query()->where('email', 'sales@abos.test')->firstOrFail(),
        ]);
    }

    /** @param array<string, list<\App\Core\Dashboard\Widget>> $groups */
    private function positionLabel(array $groups): ?string
    {
        foreach ($groups as $widgets) {
            foreach ($widgets as $widget) {
                if ($widget->tone === 'money' && $widget->parts !== []) {
                    return $widget->label;
                }
            }
        }

        return null;
    }

    private function between(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        $this->assertNotFalse($start);
        $end = strpos($html, $to, $start);

        return substr($html, $start, $end === false ? null : $end - $start);
    }
}
