<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Sales\Services\ShiftService;
use Illuminate\Testing\TestResponse;

/**
 * ⭐ এক কাউন্টার (মালিক, ২৪ ডিসেম্বর ২০২৬: "রিটেইল ম্যানেজমেন্ট আলাদা মডিউল, সেলস আলাদা, ব্যাকএন্ডে ইঞ্জিন একটা") — অফিসের
 *   সাদা পর্দা (`sales::pos.index`) আর নেই; `sales.pos.index` সবসময় নতুন কাউন্টার, আর কাউন্টার খোলে কেবল খোলা শিফটে।
 *   আগে যে পরীক্ষা অফিসের পর্দা থেকে তালিকা (products, features, parked) পড়ত, এখন সেই একই তালিকা কাউন্টার থেকে পড়ে।
 *
 * ⓘ শিফট খোলে এখনকার মানুষের নামে (`auth()`), কেবল তাঁর আগে থেকে খোলা শিফট না থাকলে — একই পরীক্ষায় বারবার ডাকা যায়।
 */
trait OpensTheCounter
{
    /** @param  array<string, mixed>  $query */
    protected function counterPage(array $query = []): TestResponse
    {
        $this->openTheCounter();

        return $this->get(route('sales.pos.index', ['counter' => 1] + $query));
    }

    protected function openTheCounter(): void
    {
        $id = (int) auth()->id();
        $this->assertGreaterThan(0, $id, 'ⓘ পরীক্ষার শর্ত: কাউন্টার খোলার আগে কেউ ঢুকে আছেন (actingAs)');

        if (app(ShiftService::class)->openFor($id) !== null) {
            return;
        }

        $till = app(CashTillService::class)->create(['name_en' => 'Test counter '.$id, 'name_bn' => 'পরীক্ষার কাউন্টার '.$id, 'holder_id' => $id]);
        app(ShiftService::class)->open($till, '0');
    }
}
