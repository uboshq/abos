<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\CostLayer;
use App\Modules\Inventory\Models\CostLayerUse;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Supplier\Models\Supplier;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

/**
 * ⭐ মজুদের স্তরের প্রতিটা সীমা — শূন্য আর ০.০০০১, লটের টান ও FIFO-তে পড়া, ফেরত, ফেরতের বাতিল, চালানের বাতিল, গড়ের খরচ
 * (Infection inf2f, ৩০ নভেম্বর ২০২৬: CostLayerService-এর ৪৩৯ mutant-এর ২৬৬টা টিকে ছিল, Skipped ০)।
 *
 * ⓘ প্রতিটা সংখ্যা হাতে গোনা (bcmath, কাটা — রাউন্ড নয়), পাশে হিসাব। ⓘ ফেরত আসা টাকা `assertSame` দিয়ে মেলানো — দশমিকের
 * ঘর এক বেশি হলেও ("12.35170") ধরা পড়ে। ⓘ মডেলে লেখা টাকা `decimal:4` কাস্টে রাউন্ড হয়, তাই ৫ম ঘরে ৫-এর বেশি থাকলে
 * (১.০০০৫ × ১২.৩৪৫৬ = ১২.৩৫১৭৭) ভুল স্কেলও সারিতে ধরা পড়ে।
 */
final class TheCostLayersGuardEveryEdgeTest extends TestCase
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

    public function test_zero_is_refused_and_one_ten_thousandth_goes_through(): void
    {
        $costs = $this->costs();
        $p = $this->product();

        $this->assertThrows(fn () => $costs->receive($p, '0', '10', 'test_receipt', 1), RuntimeException::class);
        $this->assertThrows(fn () => $costs->receive($p, '1', '-0.0001', 'test_receipt', 1), RuntimeException::class);

        // ⓘ ০.০০০১ মাল, দর শূন্য (বিনামূল্যের মাল) — দুটোই বৈধ
        $costs->receive($p, '0.0001', '0', 'test_receipt', 1, 'GRN-1');
        $this->assertSame(0, bccomp($costs->qtyOnHand($p), '0.0001', 4), '⛔ ০.০০০১ মাল স্তরে বসল না।');

        $this->assertThrows(fn () => $costs->issue($p, '0', 'test_sale', 1), RuntimeException::class);
        $this->assertSame('0.0000', $costs->issue($p, '0.0001', 'test_sale', 1, 'S-1')['cost'], '⛔ ০.০০০১ মাল বেরোল না।');

        $this->assertThrows(fn () => $costs->returnToLayers($p, '0', 'test_sale', 1, 'test_return', 2), RuntimeException::class);
        $this->assertSame('0.0000', $costs->returnToLayers($p, '0.0001', 'test_sale', 1, 'test_return', 2, 'SR-2'), '⛔ ০.০০০১ মাল ফিরল না।');

        // ⓘ স্তরে ১, চাওয়া ১.০০০১ — বাকি ০.০০০১-এর দর নেই, থামে আর বার্তায় ঠিক সেই ভগ্নাংশ
        $q = $this->product();
        $costs->receive($q, '1', '10', 'test_receipt', 3, 'GRN-3');
        $this->assertRefused('product_id', '0.0001', fn () => $costs->issue($q, '1.0001', 'test_sale', 3, 'S-3'));

        // ⓘ ১ বেরিয়েছে, ফিরতে চায় ১.০০০১ — ০.০০০১ বেশি, থামে
        $costs->issue($q, '1', 'test_sale', 4, 'S-4');
        $this->assertRefused('product_id', '', fn () => $costs->returnToLayers($q, '1.0001', 'test_sale', 4, 'test_return', 5, 'SR-5'));
    }

    public function test_a_layer_keeps_its_lot_its_supplier_and_its_day(): void
    {
        $costs = $this->costs();
        $p = $this->product();
        $lot = $this->lot($p, 'L-KEEP');
        $supplier = (int) Supplier::query()->value('id');

        $with = $costs->receive($p, '2', '10', 'test_receipt', 6, 'GRN-6', '2026-01-15', $lot, $supplier);
        $without = $costs->receive($p, '2', '10', 'test_receipt', 7, 'GRN-7', '2026-01-16');

        $this->assertSame([(int) $lot->id, $supplier], [(int) $with->fresh()->batch_id, (int) $with->fresh()->supplier_id], '⛔ স্তর লট বা সরবরাহকারী হারাল।');
        $this->assertSame([null, null], [$without->fresh()->batch_id, $without->fresh()->supplier_id], '⛔ লটহীন স্তরে লট/সরবরাহকারী বসল।');
        $this->assertSame('2026-01-15', Carbon::parse((string) $with->fresh()->getRawOriginal('trx_date'))->toDateString(), '⛔ স্তর কাগজের দিন হারাল।');
    }

    public function test_a_lot_short_of_its_own_layer_draws_the_rest_by_fifo_and_says_so(): void
    {
        $costs = $this->costs();

        // ⓘ লটের নিজের স্তরেই কুলায়: ১.০০০৫ × ১২.৩৪৫৬ = ১২.৩৫১৭৭ → ১২.৩৫১৭
        $own = $this->product();
        $ownLot = $this->lot($own, 'L-OWN');
        $costs->receive($own, '1.0005', '12.3456', 'test_receipt', 8, 'GRN-8', null, $ownLot);
        $drawn = $costs->issue($own, '1.0005', 'test_sale', 8, 'S-8', null, $ownLot);
        $this->assertSame('12.3517', $drawn['cost'], '⛔ লটের নিজের স্তরের খরচ দশমিকের ঘরে ভুল।');
        $this->assertFalse((bool) $drawn['uses'][0]->fresh()->fallback, '⛔ লটের নিজের টানে "FIFO-তে পড়েছে" চিহ্ন বসল।');

        // ⓘ লটে ২@১০, লটহীন ৩@৭; চাওয়া ২.০০০১ — ২ লট থেকে (২০), ০.০০০১ FIFO থেকে (০.০০০৭)
        $p = $this->product();
        $lot = $this->lot($p, 'L-SHORT');
        $costs->receive($p, '2', '10', 'test_receipt', 9, 'GRN-9', now()->subDays(3), $lot);
        $costs->receive($p, '3', '7', 'test_receipt', 10, 'GRN-10', now()->subDays(2));

        $drawn = $costs->issue($p, '2.0001', 'test_sale', 9, 'LOT-1', null, $lot);

        $this->assertSame('20.0007', $drawn['cost'], '⛔ লট আর FIFO-র খরচ যোগ হল না।');
        $this->assertCount(2, $drawn['uses'], '⛔ দুই স্তরের টান দুই সারিতে নেই।');
        $this->assertSame([false, true], [(bool) $drawn['uses'][0]->fresh()->fallback, (bool) $drawn['uses'][1]->fresh()->fallback],
            '⛔ কোন টান FIFO-তে পড়েছে, সেই চিহ্ন ভুল সারিতে।');

        $mark = AuditTrail::query()->where('action', 'lot_cost_fell_back')->where('auditable_id', $lot->id)->sole();
        $this->assertStringContainsString('LOT-1: 0.0001 of ', (string) $mark->reason, '⛔ লটের ঘাটতির চিহ্নে কাগজ বা ভগ্নাংশ নেই।');
    }

    public function test_fifo_takes_the_oldest_without_a_lot_and_the_lotless_first_with_one(): void
    {
        $costs = $this->costs();

        // ⓘ পুরনো স্তর লট B-র (০.৫@১০), নতুনটা লটহীন (০.৫@২০); লট C-র কোনো স্তর নেই
        $p = $this->product();
        $b = $this->lot($p, 'L-B');
        $c = $this->lot($p, 'L-C');
        $costs->receive($p, '0.5', '10', 'test_receipt', 11, 'GRN-11', now()->subDays(5), $b);
        $costs->receive($p, '0.5', '20', 'test_receipt', 12, 'GRN-12', now()->subDay());

        $this->assertSame('5.0000', $costs->costOf($p, '0.5'), '⛔ লট ছাড়া FIFO সবচেয়ে পুরনোটা নিল না।');
        $this->assertSame('10.0000', $costs->costOf($p, '0.5', $c), '⛔ অন্য লটের জন্য লটহীন স্তর আগে এল না।');

        $this->assertSame('10.0000', $costs->issue($p, '0.5', 'test_sale', 11, 'S-11', null, $c)['cost'], '⛔ লট C লট B-র স্তর খেয়ে ফেলল।');
        $this->assertSame('5.0000', $costs->issue($p, '0.5', 'test_sale', 12, 'S-12')['cost'], '⛔ অর্ধেক মালের স্তর FIFO-তে দেখা গেল না।');
    }

    public function test_a_draw_stops_exactly_where_the_quantity_ends(): void
    {
        $costs = $this->costs();

        // ⓘ ১@১০ আর ১@২০; ঠিক ১ চাইলে এক সারি — দ্বিতীয় স্তরে শূন্যের সারি নয়
        $one = $this->twoLayers('1', '1');
        $drawn = $costs->issue($one, '1', 'test_sale', 13, 'S-13');
        $this->assertSame(['10.0000', 1], [$drawn['cost'], count($drawn['uses'])], '⛔ ঠিক ১ চেয়ে দ্বিতীয় স্তরেও সারি পড়ল।');

        // ⓘ ১.০০০৫ = ১০ + ০.০০০৫ × ২০ = ১০.০১
        $half = $this->twoLayers('1', '1');
        $this->assertSame('10.0040', $costs->costOf($half, '1.0002'), '⛔ গণনায় ০.০০০২ বাকি থাকতে টান থামল।');
        $this->assertSame('10.0100', $costs->costOf($half, '1.0005'), '⛔ গণনায় শেষের ০.০০০৫ হারাল।');
        $this->assertSame('10.0080', $costs->costOf($half, '1.0004'), '⛔ গণনায় শেষের ০.০০০৪ হারাল।');
        $drawn = $costs->issue($half, '1.0005', 'test_sale', 14, 'S-14');
        $this->assertSame(['10.0100', 2], [$drawn['cost'], count($drawn['uses'])], '⛔ টানে শেষের ০.০০০৫ হারাল।');

        // ⓘ প্রথম স্তর ১.০০০৪, চাওয়া ১.০০০৫ — প্রথম থেকে ১.০০০৪ (১০.০০৪), দ্বিতীয় থেকে ০.০০০১ (০.০০২)
        $near = $this->twoLayers('1.0004', '1');
        $this->assertSame('10.0060', $costs->costOf($near, '1.0005'), '⛔ গণনায় স্তরের চেয়ে বেশি টানল।');
        $this->assertSame('10.0060', $costs->issue($near, '1.0005', 'test_sale', 15, 'S-15')['cost'], '⛔ টানে স্তরের চেয়ে বেশি টানল।');
        $this->assertSame(0, bccomp((string) CostLayer::query()->where('product_id', $near->id)->min('qty_remaining'), '0', 4), '⛔ স্তর ঋণাত্মক হল।');

        // ⓘ প্রথম স্তরে কেবল ০.০০০৪@১০ — তবু মাল: ০.০০৪ + ০.৯৯৯৬ × ২০ = ১৯.৯৯৬
        $tiny = $this->twoLayers('0.0004', '1');
        $this->assertSame('19.9960', $costs->costOf($tiny, '1'), '⛔ ০.০০০৪-এর স্তর "খালি" ধরা হল।');

        // ⓘ ১.০০০৫ × ১২.৩৪৫৬ = ১২.৩৫১৭৭ — খরচ ১২.৩৫১৭, সারিতেও ১২.৩৫১৭ (রাউন্ড হয়ে ১২.৩৫১৮ নয়)
        $odd = $this->product();
        $costs->receive($odd, '1.0005', '12.3456', 'test_receipt', 16, 'GRN-16');
        $this->assertSame('12.3517', $costs->valueOnHand($odd), '⛔ তাকের মূল্য দশমিকের ঘরে ভুল।');
        $drawn = $costs->issue($odd, '1.0005', 'test_sale', 16, 'S-16');
        $this->assertSame('12.3517', $drawn['cost']);
        $this->assertSame(0, bccomp((string) $drawn['uses'][0]->fresh()->amount, '12.3517', 4), '⛔ টানের সারির টাকা দশমিকের ঘরে ভুল।');
    }

    public function test_a_cost_estimate_beyond_the_lot_and_the_layers(): void
    {
        $costs = $this->costs();

        // ⓘ লট B-তে ১.০০০৪@১০, লটহীন ১@২০; চাওয়া ২.০০০৫ — লট ১.০০০৪, লটহীন ১, বাকি ০.০০০১ গড়ে
        //    (মূল্য ৩০.০০৪ ÷ মাল ২.০০০৪ = ১৪.৯৯৯) — লট B-র স্তর দ্বিতীয়বার গোনা নয়: ১০.০০৪ + ২০ + ০.০০১৪৯৯ = ৩০.০০৫৪
        $p = $this->product();
        $b = $this->lot($p, 'L-EST');
        $costs->receive($p, '1.0004', '10', 'test_receipt', 17, 'GRN-17', now()->subDays(2), $b);
        $costs->receive($p, '1', '20', 'test_receipt', 18, 'GRN-18', now()->subDay());
        $this->assertSame('30.0054', $costs->costOf($p, '2.0005', $b), '⛔ লটের স্তর দুবার গোনা হল, বা গড়ের অংশ হারাল।');

        // ⓘ লট B ১@১০, লটহীন ১@২০; চাওয়া ১.০০০৪ — বাকি ০.০০০৪ লটহীন স্তর থেকে (০.০০৮), গড় থেকে নয়
        $q = $this->product();
        $qb = $this->lot($q, 'L-EST2');
        $costs->receive($q, '1', '10', 'test_receipt', 19, 'GRN-19', now()->subDays(2), $qb);
        $costs->receive($q, '1', '20', 'test_receipt', 20, 'GRN-20', now()->subDay());
        $this->assertSame('10.0080', $costs->costOf($q, '1.0004', $qb), '⛔ লটের পরে ০.০০০৪ FIFO-তে গেল না।');

        // ⓘ স্তরে কেবল ১@১০; চাওয়া ১.০০০৪ — বাকি ০.০০০৪ গড়ে (১০) → ১০.০০৪
        $r = $this->product();
        $costs->receive($r, '1', '10', 'test_receipt', 21, 'GRN-21');
        $this->assertSame('10.0040', $costs->costOf($r, '1.0004'), '⛔ স্তরের বাইরের ০.০০০৪-এর খরচ হারাল।');

        // ⓘ কোনো স্তর নেই — খরচ শূন্য, শূন্য দিয়ে ভাগ নয়
        $this->assertSame('0.0000', $costs->costOf($this->product(), '5'), '⛔ খালি পণ্যে খরচ শূন্য এল না।');
    }

    public function test_a_paper_without_a_number_is_named_by_its_source_in_the_later_layer_mark(): void
    {
        $costs = $this->costs();
        $p = $this->product();
        $costs->receive($p, '3', '10', 'test_receipt', 22, 'GRN-22', now()->subDay());
        $costs->issue($p, '3', 'test.sale', 7, null, now()->subDays(3));

        $mark = AuditTrail::query()->where('action', 'cost_from_later_layer')->where('auditable_id', $p->id)->sole();
        $this->assertStringStartsWith('test.sale#7 (', (string) $mark->reason, '⛔ নম্বরহীন কাগজের নাম চিহ্নে নেই।');
        $this->assertStringContainsString(': 3 of ', (string) $mark->reason, '⛔ গোটা সংখ্যার শেষে ".0000" বা "." রইল।');
    }

    public function test_a_return_finds_every_fraction_the_paper_drew(): void
    {
        $costs = $this->costs();

        // ⓘ ০.৫ বেরিয়েছে, ০.৫ ফেরে — অর্ধেকের টানও টান
        $half = $this->product();
        $costs->receive($half, '10', '10', 'test_receipt', 41, 'GRN-41');
        $costs->issue($half, '0.5', 'test_sale', 41, 'S-41');
        $this->assertSame('5.0000', $costs->returnToLayers($half, '0.5', 'test_sale', 41, 'test_return', 42, 'SR-42'));

        // ⓘ একই বিলে একই স্তর থেকে দুই সারি (২.০০০৫ + ৩) — ফেরে ৫.০০০৫: ৫.০০০৫ × ১২.৩৪৫৬ = ৬১.৭৩৪১৭২ → ৬১.৭৩৪১
        $two = $this->product();
        $costs->receive($two, '20', '12.3456', 'test_receipt', 43, 'GRN-43');
        $costs->issue($two, '2.0005', 'test_sale', 43, 'S-43');
        $costs->issue($two, '3', 'test_sale', 43, 'S-43');
        $this->assertSame('61.7341', $costs->returnToLayers($two, '5.0005', 'test_sale', 43, 'test_return', 44, 'SR-44'),
            '⛔ একই স্তরের দুই টান যোগ হল না, বা ফেরতের টাকা দশমিকের ঘর হারাল।');
        $row = CostLayerUse::query()->where('source_type', 'test_return')->where('source_id', 44)->sole();
        $this->assertSame([0, 0], [bccomp((string) $row->qty, '-5.0005', 4), bccomp((string) $row->amount, '-61.7341', 4)], '⛔ ফেরতের সারি ভুল।');
        $this->assertSame(0, bccomp((string) CostLayer::query()->where('product_id', $two->id)->value('qty_remaining'), '20', 4), '⛔ স্তরে ফেরা মাল ভুল।');

        // ⓘ ৩@১০ (পুরনো) আর ১.০০০৪@২০; বিল ৪.০০০৪ টেনেছে। ফেরত ১.০০০৫ — আগে নতুনটা ১.০০০৪ (২০.০০৮), তারপর ০.০০০১ পুরনোয় (০.০০১)
        $p = $this->twoLayers('3', '1.0004');
        $costs->issue($p, '4.0004', 'test_sale', 45, 'S-45');
        $this->assertSame('20.0090', $costs->returnToLayers($p, '1.0005', 'test_sale', 45, 'test_return', 46, 'SR-46'));
        $this->assertSame(2, CostLayerUse::query()->where('source_type', 'test_return')->where('source_id', 46)->count());

        // ⓘ একই ছবি, ফেরত ঠিক ১.০০০৪ — এক সারি; তারপর ০.০০০১ — নতুন স্তর ফুরিয়েছে, পুরনোয় এক সারি
        $q = $this->twoLayers('3', '1.0004');
        $costs->issue($q, '4.0004', 'test_sale', 49, 'S-49');
        $this->assertSame('20.0080', $costs->returnToLayers($q, '1.0004', 'test_sale', 49, 'test_return', 50, 'SR-50'));
        $this->assertSame(1, CostLayerUse::query()->where('source_type', 'test_return')->where('source_id', 50)->count(), '⛔ শেষ হওয়ার পরও শূন্যের সারি।');
        $this->assertSame('0.0010', $costs->returnToLayers($q, '0.0001', 'test_sale', 49, 'test_return', 51, 'SR-51'));
        $this->assertSame(1, CostLayerUse::query()->where('source_type', 'test_return')->where('source_id', 51)->count(), '⛔ ফুরোনো স্তরে শূন্যের সারি।');

        // ⓘ ২.০০০৫ বেরিয়েছে, ২ ফিরেছে — বাকি ০.০০০৫ এখনো ফিরতে পারে
        $r = $this->product();
        $costs->receive($r, '10', '10', 'test_receipt', 52, 'GRN-52');
        $costs->issue($r, '2.0005', 'test_sale', 52, 'S-52');
        $this->assertSame('20.0000', $costs->returnToLayers($r, '2', 'test_sale', 52, 'test_return', 53, 'SR-53'));
        $this->assertSame('0.0050', $costs->returnToLayers($r, '0.0005', 'test_sale', 52, 'test_return', 54, 'SR-54'), '⛔ শেষের ০.০০০৫ ফিরতে পারল না।');
    }

    public function test_a_return_after_a_bill_edit_and_after_a_cancelled_return(): void
    {
        $costs = $this->costs();

        // ⓘ বিল ৪ টেনেছিল, সম্পাদনায় ৪ উল্টে ১ নতুন করে — বিলের হাতে এখন ১; ২ ফেরত থামে, ১ ফেরে
        $p = $this->product();
        $costs->receive($p, '10', '10', 'test_receipt', 55, 'GRN-55');
        $costs->issue($p, '4', 'test_sale', 55, 'S-55');
        $costs->returnToLayers($p, '4', 'test_sale', 55, 'test_sale:cancel', 55, 'S-55');
        $costs->issue($p, '1', 'test_sale', 55, 'S-55');
        $this->assertRefused('product_id', '', fn () => $costs->returnToLayers($p, '2', 'test_sale', 55, 'test_return', 56, 'SR-56'));
        $this->assertSame('10.0000', $costs->returnToLayers($p, '1', 'test_sale', 55, 'test_return', 57, 'SR-57'));

        // ⓘ ৪.০০০৫ ফিরল, ফেরত বাতিল (৪০.০০৫ তোলা), আবার বাতিল ডাকলে কিছু নয়; তারপর একই মাল আবার ফিরতে পারে
        $q = $this->product();
        $costs->receive($q, '10', '10', 'test_receipt', 58, 'GRN-58');
        $costs->issue($q, '4.0005', 'test_sale', 58, 'S-58');
        $this->assertSame('40.0050', $costs->returnToLayers($q, '4.0005', 'test_sale', 58, 'test_return', 59, 'SR-59'));
        $this->assertSame('40.0050', $costs->undoReturn('test_return', 59, now()->toDateString()), '⛔ ফেরত বাতিলে ভগ্নাংশ হারাল।');
        $this->assertSame('0', $costs->undoReturn('test_return', 59, now()->toDateString()), '⛔ দ্বিতীয় বাতিল আবার তুলল।');
        $this->assertSame(1, CostLayerUse::query()->where('source_type', 'test_return:cancel')->where('source_id', 59)->count(), '⛔ দ্বিতীয় বাতিলে সারি পড়ল।');
        $this->assertSame('40.0050', $costs->returnToLayers($q, '4.0005', 'test_sale', 58, 'test_return', 60, 'SR-60'), '⛔ বাতিল ফেরতকে "আগে ফিরেছে" ধরল।');

        // ⓘ ফেরার পর স্তরে ঠিক ফেরা মালটুকু (৪.০০০৫) পড়ে আছে — বাতিল চলে; ০.০০০১ কম (৪.০০০৪) থাকলে থামে
        $exact = $this->product();
        $costs->receive($exact, '10', '10', 'test_receipt', 61, 'GRN-61');
        $costs->issue($exact, '4.0005', 'test_sale', 61, 'S-61');
        $costs->returnToLayers($exact, '4.0005', 'test_sale', 61, 'test_return', 62, 'SR-62');
        $costs->issue($exact, '5.9995', 'test_sale', 63, 'S-63');
        $this->assertSame('40.0050', $costs->undoReturn('test_return', 62, now()->toDateString()), '⛔ ঠিক যতটা ছিল, ততটায় বাতিল থামল।');

        $short = $this->product();
        $costs->receive($short, '10', '10', 'test_receipt', 64, 'GRN-64');
        $costs->issue($short, '4.0005', 'test_sale', 64, 'S-64');
        $costs->returnToLayers($short, '4.0005', 'test_sale', 64, 'test_return', 65, 'SR-65');
        $costs->issue($short, '5.9996', 'test_sale', 66, 'S-66');
        $this->assertRefused('status', 'SR-65', fn () => $costs->undoReturn('test_return', 65, now()->toDateString()));
    }

    public function test_a_cancel_after_a_new_price_and_at_every_fraction(): void
    {
        $costs = $this->costs();

        // ⓘ ৫.০০০৫@১২.৩৪৫৬ এল, দাম বদলে ১৩ — পুরনো স্তর খালি (চিহ্নে ৫.০০০৫ × ১২.৩৪৫৬ = ৬১.৭৩৪১), নতুন স্তর ৫.০০০৫@১৩
        $p = $this->product();
        $costs->receive($p, '5.0005', '12.3456', 'test_receipt', 71, 'GRN-71');
        $costs->revalue('test_receipt', 71, $p->id, '13', now()->toDateString());
        $mark = CostLayerUse::query()->where('source_type', 'test_receipt:revalue')->where('source_id', 71)->sole();
        $this->assertSame(0, bccomp((string) $mark->amount, '61.7341', 4), '⛔ দাম-বদলের চিহ্নের টাকা রাউন্ড হল।');

        // ⓘ বাতিল — দুই স্তরই "ছোঁয়া নয়"; খালি করার সারি কেবল নতুনটায়: ৫.০০০৫ × ১৩ = ৬৫.০০৬৫
        $this->assertSame(2, $costs->cancelLayers('test_receipt', 71, now()->toDateString()), '⛔ নতুন দামে সরানো মাল "ছোঁয়া" ধরা হল।');
        $cancel = CostLayerUse::query()->where('source_type', 'test_receipt:cancel')->where('source_id', 71)->sole();
        $this->assertSame(0, bccomp((string) $cancel->amount, '65.0065', 4), '⛔ বাতিলের সারির টাকা দশমিকের ঘর হারাল।');
        $this->assertSame(0, bccomp((string) CostLayer::query()->where('product_id', $p->id)->sum('qty_remaining'), '0', 4), '⛔ বাতিলের পর স্তরে মাল রইল।');
        // ⓘ দ্বিতীয় বাতিল: নতুন স্তর আগেই বাতিল (বাদ), পুরনোটা খালি — থামে না, নতুন সারিও নয়
        $this->assertSame(1, $costs->cancelLayers('test_receipt', 71, now()->toDateString()), '⛔ দ্বিতীয় বাতিল আগের বাতিল চিনল না।');
        $this->assertSame(1, CostLayerUse::query()->where('source_type', 'test_receipt:cancel')->where('source_id', 71)->count(), '⛔ দ্বিতীয় বাতিলে সারি পড়ল।');

        // ⓘ ৫.০০০৫-এর ০.০০০৪ বেরিয়েছে — ছোঁয়া, বাতিল থামে
        $q = $this->product();
        $costs->receive($q, '5.0005', '10', 'test_receipt', 72, 'GRN-72');
        $costs->issue($q, '0.0004', 'test_sale', 72, 'S-72');
        $this->assertRefused('status', 'GRN-72', fn () => $costs->cancelLayers('test_receipt', 72, now()->toDateString()));

        // ⓘ ০.০০০৪-এর চালান — ছোট হলেও মাল, বাতিলে খালি হয়
        $r = $this->product();
        $costs->receive($r, '0.0004', '10', 'test_receipt', 73, 'GRN-73');
        $this->assertSame(1, $costs->cancelLayers('test_receipt', 73, now()->toDateString()));
        $this->assertSame(0, bccomp($costs->qtyOnHand($r), '0', 4), '⛔ ০.০০০৪-এর চালান বাতিলে খালি হল না।');
        $this->assertSame(1, CostLayerUse::query()->where('source_type', 'test_receipt:cancel')->where('source_id', 73)->count());
    }

    public function test_a_new_price_skips_an_empty_layer_but_not_the_ones_after_it(): void
    {
        $costs = $this->costs();

        // ⓘ একই চালানে ২@১০ আর ৩@১০; ২ বেরিয়েছে (প্রথম স্তর খালি) — দাম ১১: তাকের ৩ নতুন দামে → ৩৩
        $p = $this->product();
        $costs->receive($p, '2', '10', 'test_receipt', 81, 'GRN-81');
        $costs->receive($p, '3', '10', 'test_receipt', 81, 'GRN-81');
        $costs->issue($p, '2', 'test_sale', 81, 'S-81');
        $costs->revalue('test_receipt', 81, $p->id, '11', now()->toDateString());

        $this->assertSame('33.0000', $costs->valueOnHand($p), '⛔ খালি স্তরে এসে থেমে গেল — পরের স্তর নতুন দাম পেল না।');
    }

    private function assertRefused(string $field, string $says, \Closure $act): void
    {
        try {
            $act();
            $this->fail('⛔ থামার কথা, থামল না।');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($says, (string) ($e->errors()[$field][0] ?? '∅'), "⛔ থামার বার্তায় \"{$says}\" নেই।");
        }
    }

    /** একই পণ্যে দুই স্তর: পুরনোটা @১০, নতুনটা @২০। */
    private function twoLayers(string $older, string $newer): Product
    {
        $p = $this->product();
        $this->costs()->receive($p, $older, '10', 'test_receipt', 90, 'GRN-90', now()->subDays(2));
        $this->costs()->receive($p, $newer, '20', 'test_receipt', 91, 'GRN-91', now()->subDay());

        return $p;
    }

    private function lot(Product $p, string $no): Batch
    {
        return Batch::query()->create(['product_id' => $p->id, 'batch_no' => $no.'-'.$p->id, 'expiry_date' => now()->addYear()->toDateString(), 'mrp' => '100']);
    }

    private function product(): Product
    {
        return Product::query()->create(['code' => 'EG-'.mb_substr(md5(uniqid('', true)), 0, 8), 'name_en' => 'Edge probe',
            'name_bn' => 'সীমার নমুনা', 'unit_id' => Unit::query()->where('code', 'PCS')->firstOrFail()->id, 'is_active' => true]);
    }

    private function costs(): CostLayerService
    {
        return app(CostLayerService::class);
    }
}
