<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\KindSetting;
use App\Modules\Sales\Models\RefillReminder;
use App\Modules\Sales\Services\CounterFeatures;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ আবার কেনার SMS (অ্যাপোলো, মালিক ১৮ ডিসেম্বর ২০২৬) — ফার্মেসি-ধরনের কাউন্টারে দিন দিলে অপেক্ষার সারি; দিন এলে
 *   [[RefillReminders]] সারিটা অপেক্ষা থেকে সরায় (SMS চালু থাকলে পাঠায়, নইলে "বাদ")।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - ফার্মেসি-ধরন ছাড়াও সারি বানালে — দ্বিতীয় পরীক্ষা লাল।
 * - দিনের হিসাব ভুল হলে — প্রথম পরীক্ষা লাল।
 * - দিন আসার আগেই, বা দিন এলেও না সরালে — তৃতীয় পরীক্ষা লাল।
 */
final class AMedicineBuyerIsRemindedToBuyAgainTest extends TestCase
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
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    private function pharmacyOn(): void
    {
        $kind = BusinessKind::query()->where('key', CounterFeatures::PHARMACY_KIND)->first()
            ?? BusinessKind::query()->create(['key' => CounterFeatures::PHARMACY_KIND, 'name_bn' => 'ফার্মেসি', 'name_en' => 'Pharmacy', 'sort' => 99, 'is_active' => true]);
        $kind->forceFill(['is_active' => true])->save();
        KindSetting::query()->create(['company_id' => $this->company->id, 'business_kind_id' => $kind->id, 'enabled' => true]);
    }

    private function sell(string $key): void
    {
        $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
            'refill' => ['days' => '7', 'phone' => '01711-000000'],
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_a_pharmacy_bill_with_days_waits_for_its_day(): void
    {
        $this->pharmacyOn();
        $this->sell('rf-1');

        $row = RefillReminder::query()->firstOrFail();
        $this->assertSame(now()->addDays(7)->toDateString(), $row->due_on->toDateString());
        $this->assertSame('01711000000', $row->phone);
        $this->assertSame(RefillReminder::WAITING, $row->status);
    }

    public function test_without_the_pharmacy_kind_nothing_waits(): void
    {
        $this->sell('rf-2');

        $this->assertSame(0, RefillReminder::query()->count());
    }

    public function test_the_command_moves_a_row_only_when_its_day_has_come(): void
    {
        $this->pharmacyOn();
        $this->sell('rf-3');

        $this->artisan('abos:refill-reminders')->assertSuccessful();
        $this->assertSame(RefillReminder::WAITING, RefillReminder::query()->firstOrFail()->status, '⛔ দিন আসার আগেই সরল');

        $this->travel(8)->days();
        $this->artisan('abos:refill-reminders')->assertSuccessful();
        $this->assertNotSame(RefillReminder::WAITING, RefillReminder::query()->firstOrFail()->status, '⛔ দিন এলেও অপেক্ষায় রইল');
    }
}
