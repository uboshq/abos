<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Demo;

use App\Core\Services\SettingsService;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\QuoteRequest;
use App\Modules\Commerce\Models\Referral;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\Subscription;
use App\Modules\Commerce\Models\TradeCatalog;
use App\Modules\Commerce\Models\TradeMember;
use App\Modules\Commerce\Services\QuoteRequests;
use App\Modules\Commerce\Services\Referrals;
use App\Modules\Commerce\Services\Subscriptions;
use App\Modules\Commerce\Services\TradeCatalogs;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Support\PartyKinds;
use Illuminate\Support\Facades\DB;

/**
 * Third batch of the sample shop (demo walk, 20 Dec 2026): the buyer-side screens - a friend brought by a friend, a monthly
 *   repeat order, a price asked for a bulk buy, and the trade (B2B) door of the shop with its people and own catalogue.
 *
 * Built on the orders [[CommerceDemoSeeder]] placed (note demo:<n>) and through the services the shop's own pages call:
 *   [[Referrals::attach()]], [[Subscriptions::start()]], [[QuoteRequests::ask()]] (a real sales quotation, only when the
 *   quotation screen is on), [[TradeCatalogs::save()]]. The shop's switches (referral, trade door) are set as the shop's
 *   settings page saves them; trade people are rows as their page writes them. The trade part runs only when the shop's
 *   branch already has an active trade (B2B) customer - none is made here.
 *
 * Not here: marketplace links (they need a real marketplace account and keys) and gateway settlements (they need a gateway's
 *   paid receipts) - a sample of either would show figures that never happened.
 *
 * Safe to run again: each row looked up first, one transaction, MARK written last.
 */
final class CommerceDemoBuyers
{
    public const MARK = 'commerce.demo_buyers_at';

    /** referral: the friend (order 4's buyer, new) was brought by order 0's buyer */
    private const BROUGHT = 4;

    private const BROUGHT_BY = 0;

    /** order 1's buyer repeats rice and oil every 30 days */
    private const REPEATS = 1;

    private const REPEAT_LINES = ['03' => '1', '04' => '2'];

    /** order 7's buyer asks a price for an office pantry */
    private const ASKS = 7;

    private const ASK_LINES = ['01' => '24', '02' => '12', '10' => '48'];

    /** name => [phone, role, order limit] */
    private const TRADE_PEOPLE = [
        'Shahid Alam' => ['01715550791', TradeMember::APPROVER, null],
        'Rubel Mia' => ['01715550792', TradeMember::BUYER, '25000'],
    ];

    private const TRADE_CODES = ['01', '02', '03', '04', '05', '06', '07', '08'];

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array{done: bool, made: array<string, int>} */
    /**
     * ⓘ The demo businesses use only 010 numbers (CO, 20 Dec 2026: a number that can't reach anyone - [[\Database\Seeders\DemoBusiness\BusinessFile]]);
     *   the sample shop of commerce:demo keeps its 0171 ones. Always 11 digits: the prefix replaces the first four.
     */
    private string $phonePrefix = '0171';

    public function usePhonePrefix(string $prefix): static
    {
        $this->phonePrefix = $prefix;

        return $this;
    }

    private function phone(string $number): string
    {
        return $this->phonePrefix.substr($number, 4);
    }

    public function run(): array
    {
        $shop = Storefront::query()->where('code', 'DEMOSHOP')->first();

        if ($shop === null || filled($this->settings->get(self::MARK))) {
            return ['done' => false, 'made' => []];
        }

        return DB::transaction(function () use ($shop): array {
            $made = [
                'referral' => $this->referral($shop),
                'repeat_order' => $this->repeat($shop),
                'price_asked' => $this->quote($shop),
                'trade' => $this->trade($shop),
            ];
            $this->settings->set(self::MARK, now()->toIso8601String());

            return ['done' => true, 'made' => $made];
        });
    }

    private function order(Storefront $shop, int $n): ?OnlineOrder
    {
        return OnlineOrder::query()->where('storefront_id', $shop->id)->where('note', 'demo:'.$n)->first();
    }

    /** ⓘ PHP turns a key like '12' into the integer 12 (only '01'-'09' stay strings) - so a code suffix may come as either */
    private function product(int|string $suffix): Product
    {
        return Product::query()->where('code', 'CDM-'.str_pad((string) $suffix, 2, '0', STR_PAD_LEFT))->firstOrFail();
    }

    private function referral(Storefront $shop): int
    {
        $friend = $this->order($shop, self::BROUGHT);
        $by = $this->order($shop, self::BROUGHT_BY);

        if ($friend === null || $by === null || Referral::query()->where('storefront_id', $shop->id)->exists()) {
            return 0;
        }
        if (! (bool) $shop->referral_on) {
            $shop->forceFill(['referral_on' => true, 'referral_reward' => '100', 'referral_min_order' => '500'])->save();
        }
        app(Referrals::class)->attach($shop->fresh(), Customer::query()->findOrFail($friend->customer_id), $friend, (int) $by->customer_id);

        return Referral::query()->where('storefront_id', $shop->id)->count();
    }

    private function repeat(Storefront $shop): int
    {
        $first = $this->order($shop, self::REPEATS);

        if ($first === null || Subscription::query()->where('storefront_id', $shop->id)->where('customer_id', $first->customer_id)->exists()) {
            return 0;
        }
        $lines = [];
        foreach (self::REPEAT_LINES as $suffix => $qty) {
            $lines[] = ['product_id' => (int) $this->product($suffix)->id, 'qty' => $qty];
        }
        app(Subscriptions::class)->start($shop, Customer::query()->findOrFail($first->customer_id), $first, 30, $lines);

        return 1;
    }

    private function quote(Storefront $shop): int
    {
        $asker = $this->order($shop, self::ASKS);
        $quotes = app(QuoteRequests::class);

        if ($asker === null || ! $quotes->open() || QuoteRequest::query()->where('storefront_id', $shop->id)->where('customer_id', $asker->customer_id)->exists()) {
            return 0;
        }
        $lines = [];
        foreach (self::ASK_LINES as $suffix => $qty) {
            $product = $this->product($suffix);
            $lines[] = ['product_id' => (int) $product->id, 'rate' => (string) $product->sale_price, 'qty' => $qty];
        }
        $quotes->ask($shop, Customer::query()->findOrFail($asker->customer_id), $lines, 'Office pantry - monthly, delivered to Motijheel', null);

        return 1;
    }

    /** the trade door, two people of one trade customer and that customer's own catalogue - only on an existing B2B customer */
    private function trade(Storefront $shop): int
    {
        $customer = Customer::query()->where('branch_id', $shop->branch_id)->where('is_active', true)
            ->whereHas('partyType', fn ($q) => $q->whereIn('segment', [PartyKinds::B2B, PartyKinds::CHANNEL]))->orderBy('id')->first();

        if ($customer === null) {
            return 0;
        }
        if (! (bool) $shop->trade_open) {
            $shop->forceFill(['trade_open' => true])->save();
        }
        $shop = $shop->fresh();
        $made = 0;

        foreach (self::TRADE_PEOPLE as $name => [$phone, $role, $limit]) {
            $phone = $this->phone($phone);
            $taken = TradeMember::query()->where('branch_id', $customer->branch_id)->where('phone', $phone)->exists()
                || Customer::query()->where('branch_id', $customer->branch_id)->where('phone', $phone)->exists();
            if ($taken || TradeMember::query()->where('customer_id', $customer->id)->count() >= TradeMember::MAX_PER_CUSTOMER) {
                continue;
            }
            TradeMember::query()->create(['company_id' => $shop->company_id, 'branch_id' => $customer->branch_id, 'customer_id' => $customer->id,
                'name' => $name, 'phone' => $phone, 'role' => $role, 'order_limit' => $role === TradeMember::APPROVER ? null : $limit,
                'is_active' => true, 'created_by' => auth()->id()]);
            $made++;
        }

        if (! TradeCatalog::query()->where('storefront_id', $shop->id)->where('customer_id', $customer->id)->exists()) {
            app(TradeCatalogs::class)->save($shop, $customer, null, true, implode("\n", array_map(fn (string $s) => 'CDM-'.$s, self::TRADE_CODES)), auth()->id());
            $made++;
        }

        return $made;
    }
}
