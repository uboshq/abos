<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\ProcessBand;
use App\Core\Support\Ui;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ "Dynamic" = Business Central — আর BC-র তালিকার মাথায় ধাপের তীর-পটি নেই, তাই এখানেও নেই।
 *
 * ── কী বদলাল, ৩০ নভেম্বর ২০২৬ ───────────────────────────────────────
 * মালিক: *"অরিজিনালে যা যা আছে 100% তাই তাই নেবা … একটা বিন্দু যদি এরকম থাকে, এই বিন্দুটার ওইভাবেই সেম সেম করবা"*।
 * ২৯ আগস্টের তীর-পটি এসেছিল DMS-এর D365 **Unified Interface** নকল থেকে ("A real chevron bar … per stage"); ১৯ নভেম্বর
 * রূপটা Business Central হয়েছে ("ok final"), আর BC-র Sales Invoices / Customers তালিকায় ([[d365-business-central/CHECKLIST]]
 * #১৪–১৯) এমন কোনো পটি নেই। তাই পটিটা গেল — কোনো সংখ্যা হারায়নি: প্রতিটা ধাপের গোনা তালিকার ছাঁকনিতে আর ডানের FactBox-এ।
 *
 * ⓘ ধাপ গোনার যন্ত্র ([[ProcessBand]]) রয়ে গেছে — চারটা তালিকা এখনো ধাপ পাঠায়; নিচের দুইটা দাবি সেই যন্ত্রটাকে সৎ রাখে।
 */
class DynamicIsBusinessCentralWithNoStageBandTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->user = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $this->customer = Customer::query()->firstOrFail();
    }

    private function makeInvoice(string $qty = '1', string $rate = '100'): SalesInvoice
    {
        return app(SalesInvoiceService::class)->create(
            [
                'customer_id' => $this->customer->id,
                'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
                'trx_date' => now()->toDateString(),
            ],
            [['product_id' => Product::query()->firstOrFail()->id, 'qty' => $qty, 'rate' => $rate]],
        );
    }

    private function seeAs(string $look): string
    {
        $this->user->forceFill(['ui' => $look])->save();

        return (string) $this->actingAs($this->user)
            ->get(route('sales.invoice.index'))->getContent();
    }

    /** ⭐ Dynamic-এর বিক্রয় বিলের তালিকায় তীর-পটি নেই — BC-তে নেই বলে (মালিক, ৩০ নভেম্বর ২০২৬)। */
    public function test_dynamic_draws_no_stage_band_because_business_central_has_none(): void
    {
        $this->makeInvoice();

        $this->assertSame('none', Ui::band('dynamic'), '⛔ Dynamic আবার তীর-পটি চাইছে — BC-তে ওটা নেই।');

        $html = $this->seeAs('dynamic');

        $this->assertStringNotContainsString('data-process-band', $html,
            '⛔ Dynamic-এ ধাপের তীর-পটি আঁকা হল — Business Central-এর তালিকায় এটা নেই (CHECKLIST d365-business-central)।');

        // ⓘ সংখ্যা হারায়নি — বিলটা তালিকাতেই আছে
        $this->assertStringContainsString(SalesInvoice::query()->latest('id')->value('document_no'), $html);
    }

    /** ⭐ আর কোনো রূপও পটিটা আঁকে না — নকলগুলো ১০০% আসল, ABOS-এর নিজের তিনটাতেও এটা কখনো ছিল না। */
    public function test_no_look_draws_the_stage_band(): void
    {
        $this->makeInvoice();

        $drawn = [];

        foreach (Ui::keys() as $look) {
            if (str_contains($this->seeAs($look), 'data-process-band')) {
                $drawn[] = $look;
            }
        }

        $this->assertSame([], $drawn, '⛔ ধাপের তীর-পটি আঁকা হল: '.implode(', ', $drawn));
    }

    /**
     * তীরের সংখ্যাটা সত্যি — আর তালিকার সাথেই মেলে।
     *
     * ── কেন এটাই আসল দাবি ────────────────────────────────────────────
     * একটা তীর আঁকা সহজ। ওর ভেতরের সংখ্যাটা **ঠিক** রাখা কঠিন, আর
     * ভুল হলে সেটা সবচেয়ে খারাপ ধরনের ভুল: পর্দায় বড় করে লেখা একটা
     * সংখ্যা যেটা কেউ মিলিয়ে দেখে না।
     */
    public function test_each_arrow_counts_what_its_own_list_shows(): void
    {
        $this->makeInvoice();
        $this->makeInvoice();

        $confirmed = $this->makeInvoice();
        app(SalesInvoiceService::class)->confirm($confirmed);

        $stages = ProcessBand::forStatuses(
            SalesInvoice::query(),
            [
                ['status' => DocumentStatus::DRAFT, 'label' => 'draft'],
                ['status' => DocumentStatus::CONFIRMED, 'label' => 'confirmed'],
            ],
            'sales.invoice.index',
            [],
            null,
        );

        $byLabel = collect($stages)->keyBy('label');

        $this->assertSame(2, $byLabel['draft']['count']);
        $this->assertSame(1, $byLabel['confirmed']['count']);

        /*
         * আর তীরে ক্লিক করলে সত্যিই ওই ধাপটাই আসে। লিংকটা কাজ না
         * করলে সংখ্যাটা একটা মৃত সংখ্যা — [[FigureLinksTest]]-এর
         * একই নিয়ম।
         */
        $body = (string) $this->actingAs($this->user)->get($byLabel['confirmed']['url'])->getContent();

        $this->assertStringContainsString($confirmed->document_no, $body);
    }

    /**
     * প্রথম তীরের বাঁ কিনারা সমান, শেষটার ডান কিনারা সমান।
     *
     * একটা সারির প্রথম তীরের বাঁয়ে খাঁজ থাকলে ওটা দেখায় যেন আগে
     * আরেকটা ধাপ ছিল যেটা কেটে ফেলা হয়েছে। শেষটার ডানে ডগা থাকলে
     * মনে হয় সারিটা এখানেই শেষ নয়।
     */
    public function test_the_first_and_last_arrow_are_flat_on_the_outside(): void
    {
        $first = ProcessBand::chevronPoints(0, 3);
        $middle = ProcessBand::chevronPoints(1, 3);
        $last = ProcessBand::chevronPoints(2, 3);

        $this->assertStringNotContainsString('14px 50%', $first,
            'প্রথম তীরের বাঁয়েও খাঁজ কাটা হয়েছে।');

        $this->assertStringContainsString('14px 50%', $middle);
        $this->assertStringContainsString('100% 50%', $middle);

        $this->assertStringNotContainsString('100% 50%', $last,
            'শেষ তীরের ডানেও ডগা রাখা হয়েছে।');
        $this->assertStringContainsString('14px 50%', $last);

        // একটাই ধাপ হলে দুই দিকই সমান — অর্ধেক তীর কিছু বোঝায় না
        $only = ProcessBand::chevronPoints(0, 1);
        $this->assertStringNotContainsString('50%', $only);
    }
}
