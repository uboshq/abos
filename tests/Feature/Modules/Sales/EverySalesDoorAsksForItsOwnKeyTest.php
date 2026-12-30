<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ বিক্রয়ের যে দরজা কোনো পরীক্ষা নাম ধরে ডাকত না — ৩০ ডিসেম্বর ২০২৬ ("Checklist — Sales, স্পেকের সাথে মিলিয়ে" §৩)।
 *
 * ⓘ চাবি আদৌ আছে কি না দেখে [[EveryRouteIsGuardedTest]]; এখানে দেখা হয় ঠিক চাবিটা কি না — টাকা ফেরত না-করার দরজায় দেখার চাবি
 *   বসে গেলে ওটা সবুজই থাকত। ⓘ ২৬ সেপ্টেম্বরে এমন দরজা ছিল ৩৭টা, এখন ৩১৩টার মধ্যে এই ১৯টা; নতুন কোনো দরজা কোথাও নাম ধরে ডাকা না
 *   হলে নিচের দ্বিতীয় পরীক্ষা লাল হয়।
 */
final class EverySalesDoorAsksForItsOwnKeyTest extends TestCase
{
    /** @var array<string, string> */
    private const KEYS = [
        'sales.customer_hold.release' => 'can:inventory.stock.hold',
        'sales.refund.show' => 'can:sales.refund.approve',
        'sales.refund.reject' => 'can:sales.refund.approve',
        'sales.pos.fresh' => 'can:sales.pos',
        'sales.pos.alive' => 'can:sales.pos',
        'sales.pos.card_charge.show' => 'can:sales.pos',
        'sales.pos.card_charge.cancel' => 'can:sales.pos',
        'sales.price_book.update' => 'can:sales.price_list.manage',
        'sales.price_book.items.destroy' => 'can:sales.price_list.manage',
        'sales.quotation.approve' => 'can:advance,quotation',
        'sales.quotation.reject' => 'can:advance,quotation',
        'sales.challan.cancel' => 'can:sales.challan.cancel',
        'sales.collection.cheque_bounce' => 'can:sales.collection.cancel',
        'sales.challan.edit' => 'can:update,challan',
        'sales.challan.offer.destroy' => 'can:promotion.apply',
        'sales.claim.match.unmatch' => 'can:sales.claim.match',
        'sales.scheme.update' => 'can:sales.scheme.manage',
        'sales.scheme.rule.remove' => 'can:sales.scheme.manage',
        'sales.scheme.cancel' => 'can:sales.scheme.manage',
        'sales.shipment.edit' => 'can:update,shipment',
        'sales.return.update' => 'can:update,return',
    ];

    public function test_each_of_these_doors_asks_for_its_own_key(): void
    {
        foreach (self::KEYS as $name => $key) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "⛔ রুট {$name} নেই");
            $this->assertContains($key, $route->gatherMiddleware(), "⛔ {$name} এখন চাবি {$key} চায় না");
        }
    }

    public function test_no_sales_door_is_left_that_no_test_names(): void
    {
        $said = '';
        foreach (File::allFiles(base_path('tests')) as $file) {
            $said .= $file->getExtension() === 'php' ? $file->getContents() : '';
        }

        $doors = collect(Route::getRoutes()->getRoutes())->map->getName()
            ->filter(fn ($name) => is_string($name) && str_starts_with($name, 'sales.'))->unique();

        $this->assertGreaterThan(250, $doors->count(), '⛔ বিক্রয়ের রুটই পাওয়া যায়নি — খোঁজটা অন্ধ।');
        $this->assertSame([], $doors->reject(fn (string $name) => str_contains($said, "'{$name}'") || str_contains($said, "\"{$name}\""))->values()->all(),
            '⛔ এই দরজা কোনো পরীক্ষা নাম ধরে ডাকে না — উপরের তালিকায় চাবিসহ বসান, বা দরজাটার নিজের পরীক্ষা লিখুন।');
    }
}
