<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\ListColumns;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ চওড়া তালিকা খোলে সর্বোচ্চ ৭ কলামে, বাকি "কলাম" মেনুতে (মালিক, ৩০ ডিসেম্বর ২০২৬; [[ListColumns]])।
 *
 * ভাঙার উপায়: [[ListColumns::DEFAULTS]]-এর একটা পর্দার নাম ভুল লিখলে, বা একটা কলাম বাদ দিলে — লাল।
 */
final class AWideListOpensWithSevenColumnsTest extends TestCase
{
    use RefreshDatabase;

    /** সারির নিজের কাজ আর ক্রমিক — তথ্যের কলাম নয় */
    private const NOT_FACTS = ['sl', 'serial', 'pick', 'actions', 'action', 'password'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_every_named_screen_exists_and_never_hides_the_customers_place(): void
    {
        foreach (ListColumns::DEFAULTS as $screen => $byKind) {
            $this->assertTrue(Route::has($screen), "⛔ {$screen} নামে কোনো পর্দা নেই — নিয়মটা কোনোদিন খাটবে না");
            foreach ($byKind as $hidden) {
                $this->assertSame([], array_intersect($hidden, ['point', 'document_no', 'name', 'name_en', 'status']), "{$screen}: সারি চেনার কলাম লুকানো");
            }
        }
        $this->assertNotContains('branch', ListColumns::DEFAULTS['customer.index']['*']);
    }

    public function test_the_main_lists_open_with_at_most_seven_and_one_click_brings_all_back(): void
    {
        foreach (['customer.index', 'supplier.index', 'inventory.product.index', 'purchase.bill.index', 'sales.invoice.index', 'sales.challan.index', 'system_admin.user.index'] as $screen) {
            [$shown, $hidden] = $this->columnsOf((string) $this->get(route($screen))->assertOk()->getContent());
            $this->assertNotSame([], $hidden, "{$screen}: কিছুই লুকানো নেই");
            $this->assertLessThanOrEqual(ListColumns::MOST_SHOWN, count($shown), "⛔ {$screen} খোলে ".count($shown).' কলামে: '.implode(', ', $shown));

            [, $none] = $this->columnsOf((string) $this->get(route($screen, ['hide' => '']))->assertOk()->getContent());
            $this->assertSame([], $none, "⛔ {$screen}: সব কলাম চাইলেও কিছু লুকানো রইল");
        }
    }

    /** ⛔ সাত কলাম পর্দার নিয়ম, ফাইলের নয় — Excel/CSV-এ সব কলাম; কোম্পানি নিজে লুকালে তবেই নেই */
    public function test_a_file_carries_every_column_unless_the_company_hid_it(): void
    {
        $header = fn (): string => explode("\n", (string) $this->get(route('supplier.index', ['export' => 'csv']))->assertOk()->getContent())[0];
        $hidden = ListColumns::DEFAULTS['supplier.index']['*'];
        $this->assertNotSame([], $hidden);

        $whole = substr_count($header(), ',');
        ListColumns::save('supplier.index', $hidden);
        app(SettingsService::class)->flush();

        $this->assertGreaterThan(substr_count($header(), ','), $whole, '⛔ শুরুতে লুকানো কলাম ফাইল থেকেও চুপচাপ বাদ।');
    }

    /** @return array{0: list<string>, 1: list<string>} "কলাম" মেনুর টিক দেওয়া আর না-দেওয়া */
    private function columnsOf(string $html): array
    {
        preg_match_all('/<input type="checkbox" name="show\[\]" value="([^"]+)"([^>]*)>/', $html, $boxes, PREG_SET_ORDER);
        $this->assertNotEmpty($boxes, '"কলাম" মেনু নেই');
        $facts = array_filter($boxes, fn (array $box) => ! in_array($box[1], self::NOT_FACTS, true));

        return [
            array_values(array_map(fn (array $box) => $box[1], array_filter($facts, fn (array $box) => str_contains($box[2], 'checked')))),
            array_values(array_map(fn (array $box) => $box[1], array_filter($facts, fn (array $box) => ! str_contains($box[2], 'checked')))),
        ];
    }
}
