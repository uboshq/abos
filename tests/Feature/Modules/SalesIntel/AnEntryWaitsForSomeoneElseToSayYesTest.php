<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Services\EntryService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * এন্ট্রির পথ — সেলস ইন্টেলিজেন্স ধাপ ৩ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - সুইচ বন্ধ: মোট টাকায় চলে; সুইচ চালু: মোট টাকা ফেরত যায় (প্রাইমারি আর সেকেন্ডারি আলাদা সুইচ)।
 * - একই দিন, একই ডিস্ট্রিবিউটর, একই ধরন — দুই পথ মেশে না।
 * - জমার পরে বদল নয়; অনুমোদনের ছক না থাকলে নিজে পাশ নয় — "জমা" থেকে যায়।
 * - নিজের এন্ট্রিতে নিজে সিদ্ধান্ত নয়; ফেরত আর বাতিলে কারণ লাগে; অন্য কেউ অনুমোদন দিলে "অনুমোদিত"।
 * - পণ্য ধরে এন্ট্রির টাকা সারি থেকে — নমুনার ৳46,500।
 */
final class AnEntryWaitsForSomeoneElseToSayYesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $sr;

    private Distributor $distributor;

    private EntryService $entries;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->sr = User::factory()->create();
        $this->sr->companies()->attach($company->id, ['is_active' => true]);
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);

        $this->entries = app(EntryService::class);
    }

    /** @return array<string, mixed> */
    private function value(string $kind = 'secondary', string $date = '2026-12-01'): array
    {
        return ['kind' => $kind, 'mode' => 'value', 'entry_date' => $date, 'distributor_id' => $this->distributor->id, 'source' => 'sr',
            'gross' => '47760', 'return' => '1260', 'discount' => '0'];
    }

    public function test_the_switch_decides_whether_a_total_alone_is_accepted(): void
    {
        $entry = $this->entries->save($this->value(), $this->sr);
        $this->assertSame('46500.0000', $entry->net_amount);
        $this->assertSame('draft', $entry->status);

        app(SettingsService::class)->set('sales_intel.secondary_product_required', true);

        try {
            $this->entries->save($this->value(date: '2026-12-02'), $this->sr);
            $this->fail('⛔ সুইচ চালু, তবু মোট টাকা গ্রহণ হল');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mode', $e->errors());
        }

        // ⓘ প্রাইমারির সুইচ আলাদা — সেটা বন্ধ, তাই প্রাইমারিতে মোট টাকা চলে
        $this->assertSame('116659.2000', $this->entries->save(['gross' => '119040', 'return' => '0', 'discount' => '2380.80'] + $this->value('primary', '2026-12-02'), $this->sr)->net_amount);
    }

    public function test_the_two_ways_never_mix_on_one_day(): void
    {
        $this->entries->save($this->value(), $this->sr);
        $product = Product::query()->firstOrFail();

        $this->expectException(ValidationException::class);
        $this->entries->save(['kind' => 'secondary', 'mode' => 'product', 'entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id, 'source' => 'sr',
            'lines' => [['product_id' => $product->id, 'qty' => 10, 'rate' => '45']]], $this->sr);
    }

    public function test_product_lines_give_the_money_of_the_approved_sample(): void
    {
        $product = Product::query()->firstOrFail();
        $entry = $this->entries->save(['kind' => 'secondary', 'mode' => 'product', 'entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id, 'source' => 'sr',
            'lines' => [
                ['product_id' => $product->id, 'qty' => 240, 'qty_returned' => 12, 'qty_free' => 12, 'rate' => '45'],
                ['product_id' => $product->id, 'qty' => 96, 'rate' => '160'],
                ['product_id' => $product->id, 'qty' => 480, 'qty_returned' => 24, 'rate' => '30'],
                ['product_id' => $product->id, 'qty' => 360, 'rate' => '20'],
            ]], $this->sr);

        $this->assertSame('47760.0000', $entry->gross_amount);
        $this->assertSame('1260.0000', $entry->return_amount);
        $this->assertSame('46500.0000', $entry->net_amount);
        $this->assertSame(4, $entry->lines()->count());
        $this->assertSame('10260.0000', $entry->lines()->value('amount'));
    }

    public function test_a_submitted_entry_waits_and_only_someone_else_decides(): void
    {
        $entry = $this->entries->submit($this->entries->save($this->value(), $this->sr), $this->sr);
        $this->assertSame('submitted', $entry->status, '⛔ ছক নেই বলে নিজে পাশ হয়ে গেল');

        foreach ([
            fn () => $this->entries->save($this->value(), $this->sr, $entry),           // জমার পরে বদল
            fn () => $this->entries->decide($entry, $this->sr, 'approved'),             // নিজের এন্ট্রি (চাবিও নেই)
            fn () => $this->entries->decide($entry, $this->owner, 'returned', '  '),    // কারণ ছাড়া ফেরত
            fn () => $this->entries->decide($entry, $this->owner, 'rejected'),          // কারণ ছাড়া বাতিল
        ] as $i => $wrong) {
            try {
                $wrong();
                $this->fail("⛔ ধাপ {$i} আটকাল না");
            } catch (ValidationException) {
                $this->assertSame('submitted', $entry->fresh()?->status);
            }
        }

        $this->entries->decide($entry, $this->owner, 'approved');
        $this->assertSame('approved', $entry->fresh()?->status);
        $this->assertSame($this->owner->id, (int) $entry->fresh()?->getAttribute('decided_by'));
    }

    public function test_a_sent_back_entry_can_be_fixed_and_sent_again(): void
    {
        $entry = $this->entries->submit($this->entries->save($this->value(), $this->sr), $this->sr);
        $this->entries->decide($entry, $this->owner, 'returned', 'ফেরতের টাকা মেলেনি');
        $this->assertSame('returned', $entry->fresh()?->status);

        $fixed = $this->entries->save(['return' => '1620'] + $this->value(), $this->sr, $entry->fresh());
        $this->assertSame('draft', $fixed->status);
        $this->assertSame('46140.0000', $fixed->net_amount);
        $this->assertSame('submitted', $this->entries->submit($fixed, $this->sr)->status);
        $this->assertSame(1, Entry::query()->count(), '⛔ সংশোধনে নতুন এন্ট্রি তৈরি হল — একই এন্ট্রি বদলানোর কথা');
    }
}
