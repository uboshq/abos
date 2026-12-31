<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\CardCharge;
use App\Modules\Sales\Models\CardTerminal;
use App\Modules\Sales\Services\CardChargeService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কার্ড মেশিনের পাতা (মালিক, ৩১ ডিসেম্বর ২০২৬; [[CardMachineController]], [[CardTerminalService]])।
 *
 *   ⓵ মেশিন কেবল ব্যাংকের কার্ডে বাঁধে, এক নামে একটাই
 *   ⓶ জোড়া মেশিনের চাবি বানানোর পরে একবারই দেখা যায়; চাবিতে মেশিন সত্যিই ঢোকে, নতুন চাবিতে পুরনোটা মরে
 *   ⓷ চার্জ হয়ে গেলে ব্যাংক বদলায় না; চলতি চার্জে মেশিন বন্ধ হয় না
 *   ⓸ তালিকার ছাঁকনি সত্যিই ছাঁকে
 */
final class ACardMachineIsBoundToItsBankTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private PaymentMethod $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        $this->card = $this->bankCard('ECRONE');
    }

    private function bankCard(string $code): PaymentMethod
    {
        $bank = Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-'.$code, 'name_en' => $code, 'name_bn' => $code,
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);

        return PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => $code, 'name_en' => $code.' card', 'name_bn' => $code.' card',
            'kind' => 'bank', 'account_id' => $bank->id, 'needs_reference' => true, 'is_active' => true,
        ]);
    }

    private function add(string $name, string $driver, ?PaymentMethod $method = null): CardTerminal
    {
        $this->post(route('pos.card_machines.store'), ['name' => $name, 'payment_method_id' => ($method ?? $this->card)->id, 'driver' => $driver, 'terminal_ref' => 'TID-7'])
            ->assertSessionHasNoErrors();

        return CardTerminal::query()->where('name', $name)->sole();
    }

    public function test_a_machine_needs_a_bank_card_and_its_own_name(): void
    {
        $machine = $this->add('Front', 'manual');
        $this->assertTrue($machine->is_active);
        $this->assertNull($machine->secret, 'হাতে চালানো মেশিনের চাবি লাগে না');
        $this->assertTrue(app(CardChargeService::class)->requiresCharge($this->card), '⛔ মেশিন বাঁধা, তবু চার্জ ছাড়া কার্ডের টাকা চলে');

        $this->post(route('pos.card_machines.store'), ['name' => 'Front', 'payment_method_id' => $this->card->id, 'driver' => 'manual'])->assertSessionHasErrors('name');
        $cash = PaymentMethod::query()->where('kind', 'cash')->firstOrFail();
        $this->post(route('pos.card_machines.store'), ['name' => 'Cash', 'payment_method_id' => $cash->id, 'driver' => 'manual'])->assertSessionHasErrors('payment_method_id');
        $this->post(route('pos.card_machines.store'), ['name' => 'Odd', 'payment_method_id' => $this->card->id, 'driver' => 'magic'])->assertSessionHasErrors('driver');
        $this->assertSame(1, CardTerminal::query()->count());
    }

    public function test_the_key_is_shown_once_and_really_opens_the_machines_door(): void
    {
        $this->post(route('pos.card_machines.store'), ['name' => 'Linked', 'payment_method_id' => $this->card->id, 'driver' => 'signed_callback'])->assertSessionHasNoErrors();
        $machine = CardTerminal::query()->sole();
        $secret = (string) $machine->secret;
        $this->assertSame(64, strlen($secret));

        $page = route('pos.card_machines.edit', $machine);
        $this->get($page)->assertOk()->assertSee($secret);
        $this->get($page)->assertOk()->assertDontSee($secret)->assertSee((string) $machine->public_id);
        $this->get(route('pos.card_machines'))->assertOk()->assertDontSee($secret);

        $door = route('api.sales.api.card-terminals.next', ['company' => $this->company->public_id, 'terminal' => $machine->public_id]);
        $sign = fn (string $key): array => ['X-ABOS-Timestamp' => (string) time(), 'X-ABOS-Signature' => 'sha256='.hash_hmac('sha256', time().'.', $key)];
        $this->getJson($door, $sign($secret))->assertSuccessful();

        $this->put(route('pos.card_machines.update', $machine), ['name' => 'Linked', 'driver' => 'signed_callback', 'new_secret' => '1'])->assertSessionHasNoErrors();
        $this->assertNotSame($secret, (string) $machine->fresh()->secret);
        $this->getJson($door, $sign($secret))->assertUnauthorized();
    }

    public function test_a_used_machine_keeps_its_bank_and_a_running_charge_keeps_it_on(): void
    {
        $machine = $this->add('Busy', 'manual');
        $charge = app(CardChargeService::class)->start($machine->id, '250', 'B-1', $this->owner->id);
        $this->assertSame(CardCharge::SENT, $charge->status);

        $this->put(route('pos.card_machines.update', $machine), ['name' => 'Busy', 'payment_method_id' => $this->bankCard('ECRTWO')->id])->assertSessionHasErrors('payment_method_id');
        $this->post(route('pos.card_machines.toggle', $machine))->assertSessionHasErrors('terminal');
        $this->assertTrue($machine->fresh()->is_active);

        $charge->update(['status' => CardCharge::CANCELLED]);
        $this->post(route('pos.card_machines.toggle', $machine))->assertSessionHasNoErrors();
        $this->assertFalse($machine->fresh()->is_active);
        $this->assertSame($this->card->id, $machine->fresh()->payment_method_id);
    }

    public function test_the_filters_really_filter(): void
    {
        $hand = $this->add('Hand', 'manual');
        $linked = $this->add('Linked', 'signed_callback', $this->bankCard('ECRTWO'));
        $hand->update(['is_active' => false]);
        $row = fn (CardTerminal $m): string => 'data-card-machine="'.$m->id.'"';

        $this->get(route('pos.card_machines'))->assertOk()->assertSee($row($hand), false)->assertSee($row($linked), false);
        $this->get(route('pos.card_machines', ['state' => 'off']))->assertOk()->assertSee($row($hand), false)->assertDontSee($row($linked), false);
        $this->get(route('pos.card_machines', ['driver' => 'signed_callback']))->assertOk()->assertSee($row($linked), false)->assertDontSee($row($hand), false);
        $this->get(route('pos.card_machines', ['q' => 'ECRTWO']))->assertOk()->assertSee($row($linked), false)->assertDontSee($row($hand), false);
    }
}
