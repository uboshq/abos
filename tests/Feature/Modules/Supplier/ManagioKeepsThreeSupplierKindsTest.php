<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Supplier;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Support\PartyKinds;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ Supplier kinds by edition (owner, 20 Dec 2026).
 *
 * ABOS/Adi: principal, manufacturer (new), direct supplier, individual seller, service provider, carrier.
 * Managio: only "Supplier" (the direct supplier's kind, shown under that name), individual seller and service provider.
 *
 * ⛔ Guards: Managio never offers principal, manufacturer or carrier - menu, form, active list; the direct supplier is called
 *   "Supplier" there on screen while the company's own list keeps its name; a shop's suppliers with no kind (most of them) and
 *   its direct suppliers are in Managio's one supplier list - and the purchase pickers - not lost; a principal from before still
 *   shows; ABOS keeps all six and the direct supplier stays with the service providers; the principal report row, principal
 *   claims and contracts are off in Managio.
 */
final class ManagioKeepsThreeSupplierKindsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app()->setLocale('bn');
        PartyType::query()->whereIn('code', array_keys(PartyKinds::SUPPLIER))->update(['is_active' => true]);
    }

    protected function tearDown(): void
    {
        config(['abos.edition' => 'abos']);
        PartyKinds::forget();
        parent::tearDown();
    }

    public function test_abos_keeps_all_six_and_the_direct_supplier_with_the_services(): void
    {
        $this->edition('abos');
        $this->assertSame(['VENDOR', 'MANUF', 'GENERAL', 'INDIV', 'SERVICE', 'TRANSPORT'], array_keys(PartyKinds::SUPPLIER));
        foreach (array_keys(PartyKinds::SUPPLIER) as $code) {
            $this->assertTrue(PartyKinds::isOn($code), "⛔ {$code} missing in ABOS");
        }
        $labels = $this->menuLabels();
        $this->assertContains('supplier::menu.kinds.MANUF', $labels);
        $this->assertContains('supplier::menu.kinds.GENERAL', $labels);
        $this->assertNotContains('supplier::menu.managio_list', $labels);
        $this->assertContains('supplier::principal.title', $labels);

        $direct = $this->supplier('GENERAL');
        $this->assertTrue(Supplier::query()->onlyServiceProviders()->whereKey($direct->id)->exists());
        $this->assertSame('সরাসরি সরবরাহকারী', PartyType::query()->where('code', 'GENERAL')->firstOrFail()->name());
    }

    public function test_managio_shows_three_kinds_and_keeps_every_supplier_in_its_one_list(): void
    {
        $untyped = Supplier::query()->create(['code' => 'T-NONE', 'name_en' => 'No Kind Traders', 'is_active' => true]);
        $direct = $this->supplier('GENERAL');
        $principal = $this->supplier('VENDOR');
        $courier = $this->supplier('SERVICE');

        $this->edition('managio');
        foreach (PartyKinds::SUPPLIERS_NOT_IN_MANAGIO as $code) {
            $this->assertFalse(PartyKinds::isOn($code), "⛔ {$code} still in the Managio menu");
            $this->assertFalse(PartyType::query()->shownHere()->where('code', $code)->exists(), "⛔ {$code} still offered in Managio");
        }
        foreach (['GENERAL', 'INDIV', 'SERVICE'] as $code) {
            $this->assertTrue(PartyKinds::isOn($code), "⛔ {$code} must stay in Managio");
        }

        $labels = $this->menuLabels();
        $this->assertContains('supplier::menu.managio_list', $labels);
        foreach (['supplier::menu.kinds.VENDOR', 'supplier::menu.kinds.MANUF', 'supplier::menu.kinds.TRANSPORT', 'supplier::menu.kinds.GENERAL',
            'supplier::principal.title'] as $row) {
            $this->assertNotContains($row, $labels, "⛔ Managio's menu shows {$row}");
        }

        // the screen name only - the company's list keeps its own
        $general = PartyType::query()->where('code', 'GENERAL')->firstOrFail();
        $this->assertSame('সরবরাহকারী', $general->name());
        $this->assertSame('Supplier', $general->name('en'));
        $this->assertSame('সরাসরি সরবরাহকারী', $general->name_bn);

        // ⛔ nobody is lost: no kind, direct supplier and an old principal are all in the one list (and the purchase pickers)
        $listed = Supplier::query()->onlySuppliers()->pluck('id')->all();
        foreach ([$untyped, $direct, $principal] as $supplier) {
            $this->assertContains($supplier->id, $listed, "⛔ {$supplier->name_en} left Managio's supplier list");
        }
        $this->assertNotContains($courier->id, $listed);
        $this->assertTrue(Supplier::query()->onlyServiceProviders()->whereKey($courier->id)->exists());

        $page = $this->get(route('supplier.create'))->assertOk();
        $this->assertSame(['GENERAL'], $page->viewData('partyTypes')->pluck('code')->all(), '⛔ the Managio form offers a hidden kind');
        $page->assertSee('নতুন সরবরাহকারী')->assertDontSee('নতুন প্রিন্সিপাল');
        $this->get(route('supplier.index'))->assertOk()->assertSee(e($direct->name_en), false)->assertSee(e($untyped->name_en), false);
    }

    /** ⓘ ২২ ডিসেম্বর ২০২৬ (মালিক): এক সফটওয়্যার, সবখানে সব চালু — কেবল কোম্পানির নিজের সুইচ বন্ধ করে */
    public function test_principal_claims_and_contracts_start_on_everywhere(): void
    {
        foreach (['abos' => true, 'managio' => true] as $edition => $on) {
            config(['abos.edition' => $edition]);
            $settings = collect([...(require base_path('app/Modules/Sales/module.php'))['settings'],
                ...(require base_path('app/Modules/Purchase/module.php'))['settings']])->keyBy('key');
            $this->assertSame($on, $settings['sales.distribution_screens']['default'], "sales.distribution_screens in {$edition}");
            $this->assertSame($on, $settings['purchase.screen_contracts']['default'], "purchase.screen_contracts in {$edition}");
        }
    }

    private function edition(string $edition): void
    {
        config(['abos.edition' => $edition]);
        /*
         * ⓘ মালিক, ২২ ডিসেম্বর ২০২৬ (এক সফটওয়্যার, e75fe8221): ধরন চলে কোম্পানির ব্যবসার পরিবারে, সংস্করণে নয় — ডেমোর TDEPOT
         *   নিজে ডিপো, তাই "Managio দোকান" মানে দোকানের ধরন বসানো (মুদি); ABOS-এ ধরন খালি, তখন সংস্করণের ডিফল্ট (ডিপো)
         */
        DB::table('companies')->where('id', $this->company->id)
            ->update(['business_type' => $edition === 'managio' ? 'grocery' : null, 'business_kinds' => null]);
        app()->forgetInstance('party-kinds.shop.'.$this->company->id);
        PartyKinds::forget();
    }

    private function supplier(string $code): Supplier
    {
        return Supplier::query()->create(['code' => 'T-'.$code, 'name_en' => ucfirst(strtolower($code)).' Test Co',
            'party_type_id' => PartyType::query()->where('code', $code)->firstOrFail()->id, 'is_active' => true]);
    }

    /** @return list<string> */
    private function menuLabels(): array
    {
        $out = [];
        foreach (app(MenuBuilder::class)->forUser($this->owner->fresh()) as $module) {
            foreach ($module['groups'] as $items) {
                foreach ($items as $item) {
                    $out[] = (string) ($item['key'] ?? '');
                }
            }
        }

        return $out;
    }
}
