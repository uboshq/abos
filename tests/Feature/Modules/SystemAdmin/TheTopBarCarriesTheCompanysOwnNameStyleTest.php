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
 * ⭐ টপ বারে কোম্পানির নাম (মালিক, ২০ ডিসেম্বর ২০২৬; ইউনিভার রূপ) — ফন্ট আর রং কোম্পানির প্রোফাইলে বাছা, পাতার মাথায় বসে।
 *
 * দাবি, আসল পাতা আর আসল দরজা দিয়ে:
 *  - প্রোফাইলে অংশটা আছে — নমুনা, প্রতিটা ফন্টের সারি, বারোটা রং, নিজের রঙের ঘর;
 *  - সংরক্ষণে দুইটা সেটিং এই কোম্পানির নামে বসে, আর পাতার মাথায় কেবল বাছা ফন্টের @font-face যায়, অন্য কোনোটার নয়;
 *  - ভুল রং বা তালিকার বাইরের ফন্ট ফেরে, কিছু বদলায় না;
 *  - প্রতিটা ফন্টের ফাইল আর লাইসেন্স সত্যিই সার্ভারে — বাইরের CDN নয়;
 *  - রূপের পাতা থেকে প্রোফাইলের অংশে যাওয়ার লিংক।
 */
final class TheTopBarCarriesTheCompanysOwnNameStyleTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->owner->forceFill(['locale' => 'bn'])->save();
    }

    public function test_the_profile_shows_the_preview_every_font_and_the_colours(): void
    {
        $html = (string) $this->actingAs($this->owner)->get(route('system_admin.company.edit', $this->company))->assertOk()->getContent();

        $this->assertStringContainsString('id="bar-name"', $html, '⛔ প্রোফাইলে "টপ বারে কোম্পানির নাম" অংশ নেই।');
        $this->assertStringContainsString('data-bar-preview', $html, '⛔ বারের নমুনা নেই।');
        $this->assertStringContainsString('action="'.route('system_admin.company.bar_name', $this->company->id).'"', $html);
        foreach (array_keys(BarName::fonts()) as $id) {
            $this->assertStringContainsString('data-font-row data-value="'.$id.'"', $html, "⛔ ফন্ট {$id} তালিকায় নেই।");
        }
        foreach (BarName::PRESETS as $colour) {
            $this->assertStringContainsString('data-swatch data-value="'.$colour.'"', $html, "⛔ রং {$colour} নেই।");
        }
        $this->assertStringContainsString('type="color"', $html, '⛔ নিজের রং বাছার ঘর নেই।');
        // ⓘ রং আর ফন্টের নমুনা পাতার নিজের <style>-এ — Blade-এ inline style নয়
        $this->assertStringContainsString("[data-font-row][data-value=\"hind-siliguri\"] [data-font-sample]{font-family:'BarName-hind-siliguri'", $html);
        $this->assertDoesNotMatchRegularExpression('/<section id="bar-name"[^>]*style=/', $html);
    }

    public function test_saving_sets_this_companys_choice_and_the_head_loads_only_that_font(): void
    {
        $this->actingAs($this->owner)
            ->put(route('system_admin.company.bar_name', $this->company->id), ['bar_name_font' => 'playfair-display', 'bar_name_colour' => '#B91C1C'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $settings = app(SettingsService::class);
        CompanyContext::forCompany($this->company->id, function () use ($settings): void {
            $this->assertSame('playfair-display', $settings->get(BarName::FONT));
            $this->assertSame('#b91c1c', $settings->get(BarName::COLOUR));
        });

        $html = (string) $this->actingAs($this->owner)->get(route('system_admin.company.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<style data-bar-name[^>]*>[^<]*BarName-playfair-display/', $html, '⛔ মাথায় বাছা ফন্ট নেই।');
        $this->assertStringContainsString('--bar-name-colour:#b91c1c', $html);
        $this->assertStringContainsString(asset('fonts/bar/playfair-display/'), $html, '⛔ ফন্ট নিজের সার্ভার থেকে নয়।');
        $this->assertStringNotContainsString('BarName-montserrat', $html, '⛔ না-বাছা ফন্টও মাথায় যাচ্ছে।');

        // ⓘ রূপের নিজেরটায় ফেরা — মাথায় আর কিছু নেই
        $this->actingAs($this->owner)
            ->put(route('system_admin.company.bar_name', $this->company->id), ['bar_name_font' => '', 'bar_name_colour' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('', CompanyContext::forCompany($this->company->id, fn (): string => BarName::css()));
    }

    public function test_a_bad_colour_or_an_unknown_font_is_refused(): void
    {
        foreach ([['bar_name_colour' => 'red;background:url(x)'], ['bar_name_font' => 'comic-sans']] as $bad) {
            $this->actingAs($this->owner)
                ->from(route('system_admin.company.edit', $this->company))
                ->put(route('system_admin.company.bar_name', $this->company->id), $bad)
                ->assertSessionHasErrors();
        }

        $this->assertSame('', CompanyContext::forCompany($this->company->id, fn (): string => (string) app(SettingsService::class)->get(BarName::COLOUR, '')));
        $this->assertSame('', CompanyContext::forCompany($this->company->id, fn (): string => (string) app(SettingsService::class)->get(BarName::FONT, '')));
    }

    public function test_every_font_is_on_this_server_with_its_licence(): void
    {
        $this->assertGreaterThanOrEqual(70, count(BarName::fonts()));
        foreach (BarName::fonts() as $id => $font) {
            $this->assertFileExists(public_path('fonts/bar/'.$id.'/OFL.txt'), "⛔ {$id}: লাইসেন্স নেই।");
            foreach ($font['files'] as $path) {
                $this->assertFileExists(public_path($path), "⛔ {$id}: {$path} নেই।");
                $this->assertStringStartsWith('wOF2', (string) file_get_contents(public_path($path), false, null, 0, 4), "⛔ {$path} woff2 নয়।");
            }
        }
    }

    public function test_the_looks_page_links_to_it(): void
    {
        $html = (string) $this->actingAs($this->owner)->get(route('system_admin.look.index'))->assertOk()->getContent();

        $this->assertStringContainsString('href="'.route('system_admin.company.profile').'#bar-name"', $html, '⛔ রূপের পাতা থেকে লিংক নেই।');
    }
}
