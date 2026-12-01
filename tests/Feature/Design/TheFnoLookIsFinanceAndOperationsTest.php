<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Core\Support\CompanyContext;
use App\Core\Support\PageCss;
use App\Core\Support\Ui;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ "F&O" = Microsoft Dynamics 365 Finance and Operations, ২০২৫-এর নেভি খোলস — Dynamics-এর দ্বিতীয় রূপ।
 *
 * মালিক, ২৭ নভেম্বর ২০২৬: "Dynamics 365 gets a SECOND look"; ৩০ নভেম্বর: "অরিজিনালে যা যা আছে 100% তাই তাই নেবা"।
 * মাপ: `E:\NEXUS ERP\design-references\looks\d365-finance-operations\CHECKLIST.md`।
 *
 * দাবিগুলো: রূপটা কারো ডিফল্ট নয়; নিজের ফাইলে আঁকে (নেভি বারে ওয়াফল + "ABOS", বাঁয়ে ৪৮px রেল); হোম F&O-র Dashboard,
 * আর হোমের পুরনো অংশ নিচে থেকেই যায় — কোনো সংখ্যা হারায় না।
 */
class TheFnoLookIsFinanceAndOperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->user = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    private function seeAs(string $look, string $route = 'dashboard'): string
    {
        $this->user->forceFill(['ui' => $look])->save();

        return (string) $this->actingAs($this->user)->get(route($route))->assertOk()->getContent();
    }

    public function test_it_is_a_choice_and_nobodys_default(): void
    {
        $this->assertArrayHasKey('fno', Ui::all());
        $this->assertNotSame('fno', Ui::DEFAULT, '⛔ F&O কারো ডিফল্ট নয় — এটা চেহারার পাতার একটা বাছাই।');
        $this->assertSame('Microsoft Dynamics 365 Finance and Operations', Ui::all()['fno']['imitates']);
        $this->assertContains('fno', Ui::APPEARANCE_ORDER);
        $this->assertSame(['resources/css/fno-look.css'], PageCss::look('fno'));
    }

    public function test_it_draws_its_own_bar_and_rail_and_names_only_abos(): void
    {
        $html = $this->seeAs('fno', 'sales.invoice.index');

        $this->assertStringContainsString("data-ui=\"fno\"", $html);
        $this->assertStringContainsString('data-fno-waffle', $html);
        $this->assertStringContainsString('data-fno-rail', $html);
        $this->assertMatchesRegularExpression('/data-fno-brand[^>]*>ABOS</', $html, '⛔ বারে পণ্যের নাম কেবল ABOS।');
        $this->assertStringNotContainsString('Finance and Operations', strip_tags($html), '⛔ পর্দায় অন্য কোম্পানির পণ্যের নাম নয়।');
    }

    public function test_the_home_is_the_dashboard_and_nothing_below_it_is_lost(): void
    {
        $html = $this->seeAs('fno');

        $this->assertStringContainsString('data-fno-dash', $html, 'F&O-র Dashboard আঁকা হয়নি।');
        $this->assertStringContainsString('data-fno-tiles', $html);
        $this->assertStringContainsString('data-home-units', $html, '⛔ হোমের পুরনো অংশ (চার্ট, সূচক, টাকার বাক্স) হারাল।');

        // ⓘ বাকি রূপে Dashboard আঁকা হয় না
        foreach (['rose', 'navy', 'blue', 'dynamic'] as $look) {
            $this->assertStringNotContainsString('data-fno-dash', $this->seeAs($look), "F&O-র Dashboard '{$look}' রূপেও বসল।");
        }
    }
}
