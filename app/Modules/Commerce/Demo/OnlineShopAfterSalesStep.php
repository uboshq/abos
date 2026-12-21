<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Demo;

use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Services\SettingsService;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\CodBlock;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Review;
use App\Modules\Commerce\Models\Rider;
use App\Modules\Commerce\Models\RiderRun;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\CartReminders;
use App\Modules\Commerce\Services\CodBlocks;
use App\Modules\Commerce\Services\OnlineReturns;
use App\Modules\Commerce\Services\QuickCommerce;
use App\Modules\Commerce\Services\Reviews;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The online shop after the sale (CO, 20 Dec 2026: "fill the empty lists"), through the real services and nothing that leaves
 * the building - no SMS, mail or gateway:
 *   - reviews: the buyers of handed-over orders rate what they got ([[Reviews::write()]]), two answered and published, one left
 *     waiting for staff ([[Reviews::decide()]]);
 *   - abandoned carts: three carts kept without consent ([[CartReminders::capture()]]) - runDue()/remindOne() are never called, so no
 *     reminder goes out;
 *   - a cash-on-delivery block on one buyer ([[CodBlocks::block()]]);
 *   - a return asked on a handed-over order and left for a decision ([[OnlineReturns::request()]]);
 *   - the rider's pay settled ([[QuickCommerce::settle()]]) against the story's last row, the cash paid to him (head delivery).
 * ⓘ a refund is not shown: it goes back on an online payment, and only a real gateway makes one ([[OnlineReturns::refund()]]).
 * Run again, it finds what it made and adds nothing.
 */
final class OnlineShopAfterSalesStep implements DemoStep
{
    private const SHOP = 'DEMOSHOP';

    private const RIDER = 'Rafiq (demo rider)';

    /** phone (the file's 010 prefix), name, how many, which listed product (by place) */
    private const CARTS = [
        ['01000550401', 'Rumana Akter', 'qty' => '1', 'at' => 0],
        ['01000550402', 'Tanvir Ahmed', 'qty' => '2', 'at' => 1],
        ['01000550403', null, 'qty' => '1', 'at' => 2],
    ];

    /** rating, what the buyer wrote, the shop's answer (null = left for staff) */
    private const REVIEWS = [
        [5, 'Arrived the same evening, well packed. Exactly as shown.', 'Thank you - see you again soon.'],
        [4, 'Good quality. The rider called before coming, which helped.', 'Thanks for the kind words.'],
        [3, 'Fine, but the box was a little crushed.', null],
    ];

    public function run(DemoRun $run): void
    {
        if (! (bool) app(SettingsService::class)->get('commerce.enabled')) {
            $run->note('online after-sales skipped: Commerce is off for this company');

            return;
        }
        $shop = Storefront::query()->where('code', self::SHOP)->first();
        if ($shop === null) {
            $run->note('online after-sales skipped: the demo online shop is not there');

            return;
        }

        $this->tried($run, 'reviews', fn () => $this->reviews($run, $shop));
        $this->tried($run, 'abandoned carts', fn () => $this->carts($run, $shop));
        $this->tried($run, 'cash-on-delivery block', fn () => $this->codBlock($run));
        $this->tried($run, 'return request', fn () => $this->returnAsked($run, $shop));
        $this->tried($run, 'rider settlement', fn () => $this->riderPaid($run));
    }

    private function reviews(DemoRun $run, Storefront $shop): void
    {
        $reviews = app(Reviews::class);
        $buyers = OnlineOrder::query()->where('storefront_id', $shop->id)->where('status', OnlineOrderStatus::HANDED_OVER->value)
            // ⛔ not distinct() with orderBy('id'): MySQL 8 refuses an ORDER BY column outside a DISTINCT select (3065, mgo 20 Dec 2026)
            ->whereNotNull('customer_id')->orderBy('id')->pluck('customer_id')->unique()->values()->all();
        $n = Review::query()->where('storefront_id', $shop->id)->count();
        foreach ($buyers as $buyerId) {
            $buyer = Customer::query()->find($buyerId);
            if ($buyer === null) {
                continue;
            }
            foreach (array_keys($reviews->reviewable($shop, $buyer)) as $productId) {
                if ($n >= count(self::REVIEWS)) {
                    return;
                }
                [$rating, $body, $reply] = self::REVIEWS[$n];
                $review = $reviews->write($shop, $buyer, (int) $productId, $rating, $body);
                if ($reply !== null) {
                    $reviews->decide($review, Review::PUBLISHED, $reply, (int) $run->user->id);
                }
                $n++;
                $run->count('online reviews');
            }
        }
        if ($n < count(self::REVIEWS)) {
            $run->note(sprintf('online reviews: only %d - fewer goods were handed over than the plan', $n));
        }
    }

    private function carts(DemoRun $run, Storefront $shop): void
    {
        $listed = $shop->products()->where('published', true)->orderBy('id')->pluck('product_id')->values()->all();
        if ($listed === []) {
            $run->note('abandoned carts: the shop lists no goods');

            return;
        }
        $carts = app(CartReminders::class);
        foreach (self::CARTS as $cart) {
            if (Cart::query()->where('storefront_id', $shop->id)->where('phone', $cart[0])->exists()) {
                continue;
            }
            $productId = (int) $listed[$cart['at'] % count($listed)];
            // ⛔ no consent - the reminder never goes out, the list shows the cart all the same
            if ($carts->capture($shop, $cart[0], $cart[1], [['product_id' => $productId, 'qty' => $cart['qty']]], false, null) !== null) {
                $run->count('online abandoned carts');
            }
        }
    }

    private function codBlock(DemoRun $run): void
    {
        $buyer = $run->customers['C-004'] ?? null;
        if ($buyer === null || CodBlock::query()->where('customer_id', $buyer->id)->exists()) {
            return;
        }
        app(CodBlocks::class)->block($buyer, 'Refused two cash-on-delivery parcels at the door', (int) $run->user->id);
        $run->count('online cash-on-delivery blocks');
    }

    private function returnAsked(DemoRun $run, Storefront $shop): void
    {
        $returns = app(OnlineReturns::class);
        $asked = OnlineReturn::query()->pluck('online_order_id')->all();
        $orders = OnlineOrder::query()->where('storefront_id', $shop->id)->where('status', OnlineOrderStatus::HANDED_OVER->value)
            ->whereNotIn('id', $asked)->orderBy('id')->get();
        if (OnlineReturn::query()->where('status', OnlineReturn::REQUESTED)->exists()) {
            return;
        }
        foreach ($orders as $order) {
            if (! $returns->returnable($order)) {
                continue;
            }
            $room = array_filter($returns->room($order), fn ($qty) => bccomp((string) $qty, '1', 4) >= 0);
            if ($room === []) {
                continue;
            }
            // ⓘ left REQUESTED - the decision, the goods coming back and the money stay with the staff
            $returns->request($order, [['product_id' => (int) array_key_first($room), 'qty' => '1']], 'Wrong size - asks to change it', 'buyer');
            $run->count('online return requests');

            return;
        }
        $run->note('online return request: no handed-over order is still inside the return days');
    }

    private function riderPaid(DemoRun $run): void
    {
        $rider = Rider::query()->where('name', self::RIDER)->first();
        if ($rider === null || ! RiderRun::query()->where('rider_id', $rider->id)->where('status', RiderRun::DELIVERED)->whereNull('settled_at')->exists()) {
            return;
        }
        // ⓘ the story's last row pays him in cash (head delivery) - its voucher carries the row's mark as narration
        $last = count($run->file->story()) - 1;
        $settled = app(QuickCommerce::class)->settle($rider, 'Cash voucher '.$run->mark($last), (int) $run->user->id);
        $run->count('online rider drops settled', $settled);
    }

    /** One part at a time: a refusal (a signature this company asks for, a rule) is noted and the next part still runs. */
    private function tried(DemoRun $run, string $part, \Closure $do): void
    {
        try {
            DB::transaction($do);
        } catch (HeldForApproval|ValidationException $e) {
            $run->note(sprintf('online %s: stopped - %s', $part, $e->getMessage()));
        }
    }
}
