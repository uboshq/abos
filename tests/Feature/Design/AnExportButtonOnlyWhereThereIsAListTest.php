<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CSV/Excel/ছাপার বোতাম কেবল যেখানে নামানোর মতো একটা তালিকা আছে।
 *
 * ── ⚠️ কী ঘটছিল (Tab 3, ২৩ ডিসেম্বর ২০২৬, mgo ডেমোর ছাপা/এক্সপোর্ট-হাঁটা) ─────
 * ১৬ কোম্পানির প্রতিটা পাতা মালিক হয়ে খুলে, পাতার প্রতিটা ছাপা/PDF/এক্সপোর্ট লিংক একবার করে খোলা হলো।
 * 5xx শূন্য, খালি ফাইল শূন্য। ⛔ কিন্তু ১৬টা পাতায় "CSV"/"Excel" চাপলে ফাইলের বদলে **একই HTML পাতা**
 * ফিরত, আর কিছু বলত না: উপহারের পাতা (কার্ড), রোটা (ছক), ডকুমেন্টের ইনবক্স আর নম্বর-ধারা (নিজের
 * হাতে আঁকা টেবিল), চার্ট অব অ্যাকাউন্টস আর এলাকার গাছ, আর খালি তালিকা (নোটিফিকেশনের নিয়ম, ছাঁচ …)।
 *
 * ⭐ দুই সারাই:
 *   ১) যে পাতায় কখনো ধরার মতো টেবিল নেই, সেখানে বোতামটাই নেই (গাছে নেই, খোঁজার টেবিলে আছে)।
 *   ২) তবু কেউ ঠিকানায় `?export=` লিখলে বা তালিকা খালি থাকলে: একই পাতায় ফেরা, আর কারণটা পাতার
 *      উপরে ([[ExportListing]])। ⓘ খালি ফাইল নয় — আগের নিয়ম ([[ExportTest]])।
 */
final class AnExportButtonOnlyWhereThereIsAListTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function pagesWithoutATable(): array
    {
        return [
            'gifts (cards)' => ['promotion.gift.index'],
            'document inbox' => ['documents.inbox'],
            'number series' => ['master_data.series.index'],
            'chart of accounts tree' => ['accounts.coa.index'],
            'location tree' => ['master_data.location.index'],
        ];
    }

    #[DataProvider('pagesWithoutATable')]
    public function test_a_page_without_a_table_offers_no_file_button(string $route): void
    {
        $html = $this->get(route($route))->assertOk()->getContent();

        foreach (['export=csv', 'export=xlsx', 'export=print', 'export=pdf'] as $link) {
            $this->assertStringNotContainsString($link, (string) $html,
                "⛔ {$route}: '{$link}' বোতাম আছে, অথচ পাতায় নামানোর মতো টেবিল নেই — চাপলে কিছুই নামত না");
        }
    }

    /**
     * ⓘ বোতাম বন্ধ মানে ঠিকানাতেও বন্ধ ([[x-ui.toolbar]]-এর `refuse()`): `?export=csv` লিখলেও ফাইল নয়, পাতাটাই।
     */
    #[DataProvider('pagesWithoutATable')]
    public function test_asking_such_a_page_for_a_file_gives_no_file(string $route): void
    {
        $this->get(route($route, ['export' => 'csv']))
            ->assertOk()
            ->assertHeader('content-type', 'text/html; charset=UTF-8');
    }

    /**
     * ⭐ বোতাম আছে কিন্তু পাতায় টেবিল আঁকা হয়নি (ফর্ম, খালি তালিকা): একই পাতায় ফেরা, ঠিকানায় `export` ছাড়া, আর কারণটা পাতার উপরে।
     */
    public function test_a_file_asked_where_no_table_was_drawn_comes_back_with_the_reason(): void
    {
        // ⓘ একটা ফর্ম — বোতাম আছে (টুলবার নেই এমন পাতাতেও ঠিকানা লেখা যায়), টেবিল নেই
        $this->get(route('supplier.create', ['export' => 'xlsx']))
            ->assertRedirect(route('supplier.create'))
            ->assertSessionHasErrors(['export' => __('core.export.no_list_here')]);

        /*
         * ⓘ কারণটা পরের পাতায় পৌঁছায় session-এর flash হয়ে (উপরে দেখা: ঠিক এই কারণ, `export` ঘরে); এখানে সেই থলেটাই ভাগ করে দেখা
         *   যে layout-এর [[x-ui.errors]] ঘরহীন এই কারণটা বাক্সে আঁকে — [[AReasonWithNoFieldStillReachesThePageTest]]-এর একই পথ।
         */
        $reason = __('core.export.no_list_here');
        View::share('errors', (new ViewErrorBag)->put('default', new MessageBag(['export' => [$reason]])));
        // ⓘ HTTP অনুরোধে ShareErrorsFromSession থলেটা session থেকে আবার বসায়, তাই বাক্সটা সরাসরি আঁকা — layout যেটা বসায়
        $box = Blade::render('<x-ui.errors />');
        preg_match_all('#<div role="alert".*?</div>#s', $box, $boxes);
        $this->assertSame(1, array_sum(array_map(fn (string $one): int => substr_count($one, e($reason)), $boxes[0])),
            '⛔ ফাইল নামেনি, অথচ পাতা কারণটা বলল না');
    }

    /**
     * ⭐ গাছের পাতায় খুঁজলে টেবিল আসে — তখন বোতামও আসে, আর ফাইলও সত্যিকারের।
     */
    public function test_the_chart_of_accounts_search_still_downloads_its_table(): void
    {
        $html = (string) $this->get(route('accounts.coa.index', ['q' => 'cash']))->assertOk()->getContent();
        $this->assertStringContainsString('export=csv', $html);

        $this->get(route('accounts.coa.index', ['q' => 'cash', 'export' => 'csv']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    /**
     * ⓘ সাধারণ তালিকা আগের মতোই — বোতাম আছে, আর ফাইলটা CSV।
     */
    public function test_an_ordinary_list_still_downloads(): void
    {
        $this->get(route('supplier.index', ['export' => 'csv']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }
}
