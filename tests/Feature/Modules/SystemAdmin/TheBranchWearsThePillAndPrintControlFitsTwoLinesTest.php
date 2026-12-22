<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SystemAdmin;

use App\Core\Services\SettingsService;
use App\Core\Support\BarName;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মালিক, ২০ ডিসেম্বর ২০২৬ (demo-র print-control-এর ছবি):
 *  ১) Univer বারে নামের চারপাশে বাক্স নয় — বাক্স কেবল শাখার পিলে, বারের মাঝে; শাখার রং বাছা যায় (খালি = সাদা)।
 *  ২) ছাপার নিয়ন্ত্রণের মাথা দুই লাইনে — শিরোনাম আর কাগজের ট্যাব এক লাইনে; "কার জন্য" (কোম্পানি · শাখা), মাপ আর ছাপার ভাষা পরের এক সারিতে।
 */
final class TheBranchWearsThePillAndPrintControlFitsTwoLinesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_branch_colour_is_saved_and_reaches_the_bar(): void
    {
        $this->put(route('system_admin.company.bar_name', $this->company->id), ['bar_name_font' => '', 'bar_name_colour' => '', 'bar_branch_colour' => '#FDE047'])
            ->assertSessionHasNoErrors();
        $this->assertSame('#fde047', CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->get(BarName::BRANCH_COLOUR)));
        $this->assertStringContainsString('--bar-branch-colour:#fde047', CompanyContext::forCompany($this->company->id, fn (): string => BarName::css()));

        $this->put(route('system_admin.company.bar_name', $this->company->id), ['bar_branch_colour' => 'metal:gold'])->assertSessionHasErrors('bar_branch_colour');

        $profile = (string) $this->get(route('system_admin.company.edit', $this->company))->assertOk()->getContent();
        $this->assertStringContainsString('data-branch-colours', $profile, '⛔ প্রোফাইলে "শাখার রং" নেই।');
        $this->assertStringContainsString('name="bar_branch_colour"', $profile);
    }

    public function test_univer_draws_the_box_on_the_branch_only_centred(): void
    {
        $css = (string) file_get_contents(resource_path('css/blue-look.css'));

        $this->assertMatchesRegularExpression('/\[data-company-branch\] > button,\s*:root\[data-ui=\'blue\'\] header\[data-topbar\] \[data-company-branch\] > button:hover \{\s*background: transparent !important; border: 0 !important; box-shadow: none !important;/', $css,
            '⛔ নামের চারপাশে আবার বাক্স।');
        $this->assertMatchesRegularExpression('/\[data-shell-branch\] \{[^}]*align-self: center;[^}]*border-radius: 999px !important;[^}]*color: var\(--bar-branch-colour, var\(--color-ink-inverse\)\) !important;[^}]*border: 1\.5px solid/s', $css,
            '⛔ শাখা গোল পিলে, বারের মাঝে, নিজের রঙে (না বাছলে সাদা) নয়।');
        $this->assertStringContainsString("[data-company-text] { flex-direction: row !important; align-items: center !important;", $css, '⛔ শাখা আবার নিচের দিকে বসে।');
    }

    public function test_print_control_head_fits_in_two_lines_and_keeps_every_control(): void
    {
        $html = (string) $this->get(route('system_admin.print_control', ['paper' => 'invoice', 'size' => 'a4']))->assertOk()->getContent();

        // লাইন ১ — শিরোনাম আর কাগজের ট্যাব এক মাথায়
        $this->assertMatchesRegularExpression('/data-print-head(?:(?!data-print-toolbar).)*data-page-title(?:(?!data-print-toolbar).)*data-print-papers/s', $html,
            '⛔ কাগজের ট্যাব শিরোনামের লাইনে নেই।');
        // লাইন ২ — কার জন্য (কোম্পানি · শাখা), মাপ, ভাষা — এক সারিতে, নকশার আগে
        // ⓘ একই দাবি, regex ছাড়া — বড় পাতায় `(?:(?!…).)*` PCRE-র JIT স্ট্যাক শেষ করত (rest2 রান, ২২ ডিসেম্বর ২০২৬)
        $this->assertTrue($this->inOrder($html, [
            ['data-print-toolbar', []],
            ['data-print-for', ['data-pc-cards', 'data-print-cards']],
            ['name="company_id"', ['data-print-sizes']],
            ['name="branch"', ['data-print-sizes']],
            ['data-print-sizes', ['data-print-language']],
            ['data-print-language', ['data-print-language']],
        ]), '⛔ "কার জন্য", মাপ আর ভাষা এক সারিতে নেই।');
        $this->assertStringContainsString('data-print-language-info', $html, '⛔ ভাষার ব্যাখ্যা ⓘ-তে নেই।');
        $this->assertStringContainsString('select name="branch" data-go', $html);
        foreach (['a4', 'a5', 'thermal'] as $size) {
            $this->assertStringContainsString(e(route('system_admin.print_control', ['paper' => 'invoice', 'size' => $size])), $html, "⛔ মাপ {$size}-এর লিংক নেই।");
        }
    }

    public function test_switching_company_from_print_control_comes_back_to_it(): void
    {
        $this->post(route('company.switch'), ['company_id' => $this->company->id, 'then' => 'print_control'])
            ->assertRedirect(route('system_admin.print_control'));
        $this->post(route('company.switch'), ['company_id' => $this->company->id])->assertRedirect(route('dashboard'));
        $this->post(route('company.switch'), ['company_id' => $this->company->id, 'then' => 'https://evil.example'])->assertSessionHasErrors('then');
    }

    /**
     * ⓘ ধাপগুলো এই ক্রমে আছে কি, আর দুই ধাপের মাঝে নিষেধের কোনো শব্দ নেই — `/a(?:(?!x).)*b/s`-এর মতোই, কিন্তু JIT ছাড়া।
     *   প্রতিটা প্রথম ধাপ থেকে চেষ্টা; পরের ধাপ সবচেয়ে কাছেরটা (কাছেরটাতেই মাঝখান সবচেয়ে ছোট, তাই নিষেধ পেরোনোর সম্ভাবনাও কম)।
     *
     * @param  list<array{0: string, 1: list<string>}>  $steps  [ধাপ, এই ধাপের আগের ফাঁকে যা থাকতে পারবে না]
     */
    private function inOrder(string $html, array $steps): bool
    {
        [$first] = array_shift($steps);

        for ($at = strpos($html, $first); $at !== false; $at = strpos($html, $first, $at + 1)) {
            $pos = $at + strlen($first);
            $ok = true;

            foreach ($steps as [$needle, $forbidden]) {
                $next = strpos($html, $needle, $pos);
                if ($next === false) {
                    return false;
                }
                $gap = substr($html, $pos, $next - $pos);
                foreach ($forbidden as $word) {
                    if (str_contains($gap, $word)) {
                        $ok = false;
                        break 2;
                    }
                }
                $pos = $next + strlen($needle);
            }

            if ($ok) {
                return true;
            }
        }

        return false;
    }
}
