<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Engines\Dashboard\DashboardEngine;
use App\Core\Engines\Dashboard\Listing;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Purchase\Models\PurchaseBill;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⛔ লাইভ 1.3.7 (২১ নভেম্বর ২০২৬): গ্রাফের বোর্ড ([[dashboard.viz-board]]) নতুন-ড্যাশবোর্ডের সুইচ (`abos.dashboards_v2`) চালু বা বন্ধ — দুই
 * অবস্থাতেই আঁকা হয়, অথচ কয়েকটা কার্ডের অঙ্ক সুইচ দেখত। সুইচ বন্ধে তাই "এই সময়ে কিছু নেই":
 *   · ক্রয় — "2026 সালে সবচেয়ে বেশি কেনা" (৳30.4 লাখ কেনার পরেও) আর "ক্রয়াদেশের পথ"
 *   · সরবরাহকারী — দেনার বয়স, সবচেয়ে বেশি দেনা, সময়মতো মাল
 *   · অনুমোদন — মডিউল ধরে, কার কাছে আটকে
 *   · মাস্টার ডেটা — ছয়টাই
 *   · সিস্টেম প্রশাসন — ছয়টার পাঁচটা কার্ডই নেই; নিরীক্ষা — চারটা ফাঁকা বা নেই
 *
 * দাবি (মালিকের OK, ৯ ডিসেম্বর ২০২৬ — দাবি ঘষে-মাজা, আলগা নয়): প্রতিটা বোর্ডে
 *   ১. সুইচ বন্ধের প্রতিটা কার্ড সুইচ চালুতেও আছে, চার্টগুলো একই আপেক্ষিক ক্রমে (চালু ⊇ বন্ধ; "এক নজরে" প্রথম পর্দার শেষে বসে, তাই
 *      তার জায়গা কার্ডের সংখ্যায় সরে — Mac swt, ৯ ডিসেম্বর ২০২৬: হিসাবের বোর্ড);
 *   ২. দুই অবস্থার একই কার্ড ফাঁকা হলে দুই অবস্থাতেই ফাঁকা — ফাঁকা কেবল তথ্য না থাকলে, সুইচের জন্য নয়;
 *   ৩. চালুতে বাড়তি কার্ড কেবল নিজের রূপের বোর্ড যা তুলে আনে ([[DashboardDefinition::onOwnBoard()]], মালিক ৭–৮ ডিসেম্বর:
 *      ৮/১২ চার্ট) — বাকি সূচকের "এক নজরে", বাকি চার্ট আর "নাম + অঙ্ক" তালিকা; বাড়তি শিরোনামগুলো **হুবহু** সংজ্ঞা থেকে গোনা
 *      সেই তালিকাই, "যা খুশি" নয়।
 * ⓘ কেন: সুইচ live আর demo দুই জায়গাতেই চালু; বোর্ড সুইচের সূচক-চার্টও তোলে, তাই চালুতে কার্ড বেশি হওয়াই নকশা। ভুল যা ধরতে
 *   এই দাবি (1.3.7) — সুইচ দেখে অঙ্ক ফাঁকা, বা সুইচে কার্ড হারানো — তা এখনো লাল।
 * ক্রয়ে বিপজ্জনক উপাত্ত: এ বছরের একটা নিশ্চিত বিল — দুই অবস্থাতেই "সবচেয়ে বেশি কেনা" ভরা।
 */
final class EveryGraphBoardDrawsTheSameWithTheSwitchOnOrOffTest extends TestCase
{
    use RefreshDatabase;

    private const BOARDS = ['purchase', 'supplier', 'approval', 'master_data', 'system_admin', 'governance', 'customer',
        'credit_control', 'hr', 'promotion', 'backup', 'documents', 'notification', 'assistant', 'accounts'];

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

    public function test_every_board_keeps_its_cards_and_empty_ones_with_the_switch_on_and_adds_only_the_folded_cards(): void
    {
        foreach (self::BOARDS as $module) {
            $off = $this->cards($module, false);
            $on = $this->cards($module, true);

            if ($off === null && $on === null) {
                continue; // ⓘ এই মডিউল এই সাইটে নেই
            }

            $this->assertNotSame([], $on, "দাবির ভিত্তি নেই — {$module}-এর পাতায় গ্রাফের বোর্ড নেই।");
            $off ??= [];
            $on ??= [];

            // ১. চালু ⊇ বন্ধ, একই আপেক্ষিক ক্রমে
            $this->assertSame([], array_values(array_diff(array_keys($off), array_keys($on))), "⛔ {$module}: সুইচ চালুতে বন্ধের কার্ড নেই।");
            // ⓘ "এক নজরে" (`kpis`) কার্ড নিজের রূপে প্রথম পর্দার শেষে বসে (মালিক, ৮ ডিসেম্বর ২০২৬; [[dashboard.viz-board]]) — চালুতে কার্ড
            //   বেশি হলে প্রথম পর্দার শেষটাও সরে, তাই ক্রম মাপা হয় চার্টের; "এক নজরে" থাকা আর ফাঁকা হওয়া নিচে আর উপরে মাপা
            $charts = fn (array $titles): array => array_values(array_filter($titles, fn (string $t): bool => ! str_starts_with($t, (string) __('core.viz.glance'))));
            $this->assertSame($charts(array_keys($off)), $charts(array_values(array_filter(array_keys($on), fn (string $t): bool => array_key_exists($t, $off)))),
                "⛔ {$module}: দুই অবস্থার চার্ট অন্য ক্রমে।");

            // ২. একই কার্ড, একই ফাঁকা
            // ⓘ ফাঁকা-ভরা মেলানো ক্রম ছাড়া — ক্রম উপরে চার্ট ধরে আলাদা মেলানো; "এক নজরে" নিজের রূপে প্রথম পর্দার শেষে যায় নকশামতো (Mac, ১০ ডিসেম্বর ২০২৬)
            $same = array_intersect_key($on, $off);
            $offSorted = $off;
            ksort($offSorted);
            ksort($same);
            $this->assertSame($offSorted, $same, "⛔ {$module}: কোনো কার্ড এক অবস্থায় ফাঁকা, অন্যটায় ভরা — অঙ্ক সুইচ দেখছে।");

            // ৩. বাড়তি কার্ড = বোর্ডে তুলে আনা জিনিস, যা বন্ধে নেই — হুবহু
            $extra = array_values(array_diff(array_keys($on), array_keys($off)));
            $folded = array_values(array_diff($this->folded($module), array_keys($off)));
            sort($extra);
            sort($folded);
            $this->assertSame($folded, $extra, "⛔ {$module}: সুইচ চালুতে বাড়তি কার্ড বোর্ডে তুলে আনা সূচক-চার্ট-তালিকার সাথে মেলে না।");
        }
    }

    public function test_the_top_suppliers_card_counts_this_years_confirmed_bills_with_the_switch_on(): void
    {
        $this->topSuppliersIsDrawn(true);
    }

    public function test_the_top_suppliers_card_counts_this_years_confirmed_bills_with_the_switch_off(): void
    {
        $this->topSuppliersIsDrawn(false);
    }

    private function topSuppliersIsDrawn(bool $v2): void
    {
        $bill = PurchaseBill::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNotNull('supplier_id')
            ->orderBy('id')->first()
            // ⓘ ডেমোর এই কোম্পানিতে বিল না থাকলে দাবিটা নিজেই একটা বসায় (Mac-রান ২১ নভেম্বর ২০২৬: ডেমোতে বিল নেই, দাবি কিছুই মাপত না)
            ?? $this->aBillOfOneSupplier();
        $this->assertNotNull($bill, 'দাবির ভিত্তি নেই — ডেমোতে সরবরাহকারী নেই।');
        PurchaseBill::query()->withoutGlobalScopes()->whereKey($bill->id)
            ->update(['status' => DocumentStatus::CONFIRMED, 'trx_date' => '2026-11-10', 'total' => '3040000', 'deleted_at' => null]);

        $cards = $this->cards('purchase', $v2);
        // ⓘ কার্ডের শিরোনাম নমুনার হুবহু, বছর নিচের লাইনে (ড্যাশবোর্ড যাচাই, ২৩ নভেম্বর ২০২৬)
        $title = __('purchase::dashboard.viz_top_suppliers');

        $this->assertArrayHasKey($title, $cards ?? [], 'দাবির ভিত্তি নেই — "সবচেয়ে বেশি কেনা" কার্ড পাতায় নেই।');
        $this->assertFalse($cards[$title], '⛔ এ বছরের নিশ্চিত বিল থাকতেও "সবচেয়ে বেশি কেনা" ফাঁকা (সুইচ '.($v2 ? 'চালু' : 'বন্ধ').')।');
    }

    /** একটা সরবরাহকারীর একটা বিল — খসড়া হিসেবে বসে, উপরে নিশ্চিত করা হয় */
    private function aBillOfOneSupplier(): ?PurchaseBill
    {
        $supplier = \App\Modules\Supplier\Models\Supplier::query()->orderBy('id')->first();
        $warehouse = \App\Modules\Inventory\Models\Warehouse::query()->orderBy('id')->first();
        $year = \App\Models\FinancialYear::query()->orderByDesc('id')->first();

        if ($supplier === null || $warehouse === null || $year === null) {
            return null;
        }

        return PurchaseBill::query()->create([
            'branch_id' => CompanyContext::branchId() ?? $warehouse->branch_id,
            'financial_year_id' => $year->id,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'document_no' => 'PBL-T'.random_int(10000, 99999),
            'supplier_bill_no' => 'TOP-1',
            'trx_date' => '2026-11-10',
            'subtotal' => '3040000',
            'discount' => '0',
            'tax' => '0',
            'total' => '3040000',
            'ait_amount' => '0',
            'vds_amount' => '0',
            'status' => DocumentStatus::DRAFT,
        ]);
    }

    /**
     * সুইচ চালুতে নিজের রূপের বোর্ড যে কার্ডগুলো তুলে আনে — সংজ্ঞা থেকে গোনা, পাতা থেকে নয় ([[DashboardDefinition::onOwnBoard()]]-এর
     * নিয়ম): বোর্ডের `covers`-এ নেই এমন সূচক চারটা করে "এক নজরে" কার্ডে, বাকি চার্ট নিজের নামে, আর "নাম + অঙ্ক" তালিকা (দুই ঘর,
     * একটা সংখ্যার, অন্তত দুই সারি; নোট-মোট-নায়ক নয়)। মাথায় বোর্ড না থাকলে, বা পাতা কেবল বোর্ড হলে — কিছুই নয়।
     *
     * @return list<string>
     */
    private function folded(string $module): array
    {
        config(['abos.dashboards_v2' => true]);
        /** @var User $user */
        $user = auth()->user();
        $def = app(DashboardEngine::class)->for($module, $user);

        $board = collect($def->sections)->first(fn (array $s): bool => $s['view'] === 'dashboard.viz-board' && ($s['place'] ?? 'bottom') === 'top');
        if ($board === null || $def->board) {
            return [];
        }
        $covered = array_flip(array_map('strval', $board['covers'] ?? []));
        $open = fn (array $items): array => array_values(array_filter($items, fn (object $i): bool => ! isset($covered[$i->label])));

        $stats = $open($def->stats);
        $panels = $open($def->panels);
        $ranked = array_filter($open($def->listings), fn (Listing $l): bool => count($l->columns) === 2 && $l->note === null && $l->total === null
            && ! $l->hero && $l->rows->count() >= 2 && count(array_filter($l->columns, fn (array $c): bool => ($c['numeric'] ?? false) === true)) === 1);

        $titles = [];
        foreach (array_keys(array_chunk($stats, 4)) as $i) {
            $titles[] = $i === 0 ? __('core.viz.glance') : __('core.viz.glance').' · '.($i + 1);
        }

        return [...$titles, ...array_map(fn (object $p): string => $p->label, $panels), ...array_map(fn (Listing $l): string => $l->label, array_values($ranked))];
    }

    /**
     * পাতার গ্রাফের কার্ড — শিরোনাম => ফাঁকা কি না; পাতা না থাকলে null।
     *
     * @return array<string, bool>|null
     */
    private function cards(string $module, bool $v2): ?array
    {
        config(['abos.dashboards_v2' => $v2]);
        $response = $this->get(route('module.dashboard', ['module' => $module]));

        if ($response->status() === 404) {
            return null;
        }

        $html = (string) $response->assertOk()->getContent();
        $out = [];

        foreach (array_slice(explode('class="viz-card"', $html), 1) as $chunk) {
            $card = substr($chunk, 0, (int) strpos($chunk, '</section>'));
            preg_match('~<h2[^>]*>(.*?)</h2>~su', $card, $m); // ⓘ নিজের রূপে <h2 title="…">
            $out[html_entity_decode(trim($m[1] ?? ''))] = str_contains($card, 'data-viz-empty');
        }

        return $out;
    }
}
