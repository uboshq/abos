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
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Database\Seeders\DemoSeeder;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারে পাঠানো ঝুলে থাকা বিলের তালিকা — কে পাঠালেন, সবার নাম এক প্রশ্নে (CO ce36ec4eb, Apollo রিভিউয়ের গ)।
 * ⛔ আগে প্রতিটা বিলে আলাদা User::find — তিন বিলে তিন প্রশ্ন, তিরিশে তিরিশ।
 * ⓘ গোনা কেবল সেই প্রশ্নগুলো, যেগুলো `users` ছোঁয় **আর** পাঠানো তিনজনের কারো id বহন করে — পাতার বাকি users-প্রশ্ন
 *   (মেনু, নিজের বাক্স) পাঠানো লোকদের ধরে না, তাই গোনায় আসে না।
 */
final class TheHeldListNamesItsSendersInOneQueryTest extends TestCase
{
    use RefreshDatabase;
    use OpensTheCounter;

    public function test_three_bills_from_three_senders_cost_one_users_query_and_keep_their_names(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $senders = collect(['Floor Rana', 'Floor Mitu', 'Floor Sabbir'])->map(function (string $name) use ($company): User {
            $user = User::factory()->create(['name' => $name, 'current_company_id' => $company->id]);
            $user->companies()->attach($company->id, ['is_active' => true]);

            return $user;
        });

        foreach ($senders as $i => $sender) {
            $this->post(route('sales.pos.park'), [
                'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
                'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
                'to_counter' => '1',
            ])->assertSessionHasNoErrors()->assertRedirect();

            // ⓘ পাঠালেন মাঠের লোক — এখানে মালিক পাঠিয়ে পরে নাম বদলানো (পাঠানোর পথ নিজের টেস্টে, [[ABillSentToTheCounterWaitsForTheCashierTest]])
            SalesInvoice::query()->whereNotNull('parked_at')->latest('id')->firstOrFail()->forceFill(['to_counter_by' => $sender->id])->save();
        }

        $ids = $senders->pluck('id')->map(fn ($id): int => (int) $id)->all();

        // ⓘ শিফট খোলা আগে — গোনা কেবল কাউন্টারের পাতার নিজের প্রশ্ন (অফিসের পর্দা নেই, ২৪ ডিসেম্বর ২০২৬)
        $this->openTheCounter();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $page = $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk();
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $senderQueries = collect($log)->filter(fn (array $q): bool => preg_match('/\bfrom [`"]?users[`"]?/i', $q['query']) === 1
            && collect($q['bindings'])->contains(fn ($b): bool => is_numeric($b) && in_array((int) $b, $ids, true)));

        $this->assertCount(1, $senderQueries, '⛔ পাঠানো লোকদের নাম আলাদা আলাদা প্রশ্নে এল (N+1)।');

        $sent = collect($page->viewData('parked'))->filter(fn (object $bill): bool => $bill->to_counter);
        $this->assertCount(3, $sent);
        $this->assertEqualsCanonicalizing(['Floor Rana', 'Floor Mitu', 'Floor Sabbir'], $sent->pluck('by')->all());
    }
}
