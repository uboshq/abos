<?php

declare(strict_types=1);

namespace App\Modules\Pos\Demo;

use App\Core\DemoBusiness\DemoRun;
use App\Core\DemoBusiness\Steps\DemoStep;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Services\ShiftService;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ The counter side of a retail demo business (CO, 20 Dec 2026: the mobile, gadget, electronics and supershop demos left about
 *   twenty retail pages empty) - `database/demo/<kind>.php` 'extras'. The shop's own buying and selling runs from the file; here
 *   what retail:demo seeds ([[RetailDemoSeeder]]): offer drafts for every offer page, member tiers, a closed shift with three bills,
 *   a held bill and feedback, layaway and pre-order drafts, a tax-free bill, store credit and a tier request - plus two sold gift
 *   cards, which retail:demo does not make.
 * ⓘ Same path as the screens: every row through its own service; offers and orders stay drafts; nothing is sent (no SMS, no mail);
 *   no PIN is made for anyone - the demo gift cards carry none, so they work by number like an older card.
 * ⓘ Safe twice: the seeder's MARK and the gift cards' note. A part that stops is rolled back on its own (savepoint) and noted - the
 *   story the file already played stays.
 */
final class RetailDemoStep implements DemoStep
{
    /** ⓘ the demo gift cards - amount, and the note that finds them again */
    private const GIFT_CARDS = ['2000', '5000'];

    public function run(DemoRun $run): void
    {
        $till = app(CashTillService::class)->ensurePrimaryTill();

        $this->seeded($run, $till);
        $this->giftCards($run, $till);
    }

    private function seeded(DemoRun $run, CashTill $till): void
    {
        // ⓘ the seeder refuses an open shift of this user or till - then only the parts without the counter run
        $open = app(ShiftService::class)->openFor((int) $run->user->id) !== null
            || CounterShift::query()->open()->where('cash_till_id', $till->id)->exists();
        if ($open) {
            $run->note('retail: a shift is open on the main till or for the shop user - no counter bills, held bill or tax-free bill');
        }

        $seeder = app(RetailDemoSeeder::class);
        try {
            $added = DB::transaction(fn (): array => $seeder->run($run->company, $run->user, $open ? null : $till));
        } catch (\Throwable $e) {
            $run->note('retail: the retail rows stopped and were rolled back - '.$e->getMessage());

            return;
        }
        foreach ($added as $list => $n) {
            if ($n > 0) {
                $run->count('retail '.$list, $n);
            }
        }
        foreach ($seeder->notes() as $note) {
            $run->note('retail: '.$note);
        }
    }

    /** ⓘ [[GiftCardService::sell()]] - the gift card screen's own path: the buyer pays into the main till, 2151 holds the card */
    private function giftCards(DemoRun $run, CashTill $till): void
    {
        if ($till->account_id === null) {
            $run->note('retail: the main till has no account - no gift cards');

            return;
        }
        $cards = app(GiftCardService::class);
        $buyer = collect($run->customers)->first();

        foreach (self::GIFT_CARDS as $i => $amount) {
            $note = RetailDemoSeeder::MARK.': gift card '.($i + 1);
            if (GiftCard::query()->where('kind', GiftCard::GIFT)->where('note', $note)->exists()) {
                continue;
            }
            try {
                DB::transaction(function () use ($cards, $amount, $till, $note, $buyer): void {
                    $card = $cards->sell($amount, (int) $till->account_id, null, today()->addYear()->toDateString(), $note);
                    $cards->describe($card, ['buyer_name' => $buyer?->name(), 'message' => 'Happy shopping', 'delivery' => null], GiftCard::SOLD);
                });
                $run->count('retail gift_cards');
            } catch (\Throwable $e) {
                $run->note('retail: gift card '.($i + 1).' refused - '.$e->getMessage());
            }
        }
    }
}
