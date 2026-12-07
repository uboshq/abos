<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Services\PartyRegistry;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Note;
use App\Modules\Accounts\Services\NoteAccounts;
use App\Modules\Accounts\Services\NoteService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Hr\Models\Employee;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ ডেবিট আর ক্রেডিট নোটে পক্ষ কম — মালিক, ২ ডিসেম্বর ২০২৬: ডেবিট নোটে কেবল সরবরাহকারী আর ব্যক্তি, ক্রেডিট নোটে তার সাথে ডিলার;
 *   পরিশোধ ভাউচারের মতো কোম্পানির সব পক্ষ চাই — প্রিন্সিপাল ও অন্য সরবরাহকারী, পরিবহনকারী-হাম্মালি-সেবাদাতা, কর্মী, ব্যক্তি।
 *
 * ⭐ যা পাহারা দেয়:
 * - ভাউচারের প্রতিটা পক্ষের ধরন ক্রেডিট নোটে আছে, আর ডেবিটের দুই কাগজের কোনো একটায় — নতুন ধরন এলে নোট পিছিয়ে থাকে না;
 * - প্রতিটা ধরনের তালিকা ভাউচারের একই উৎসের সেই দলটাই (সরবরাহকারী দুই ভাগে — প্রিন্সিপাল আর সেবাদাতা — মিলে পুরো দল, কেউ দুবার নয়);
 * - তিন পাতাই সব ধরন দেখায়;
 * - কর্মীর নোট তাঁর অগ্রিমে (১১৩১), তাঁর নামে; পরিবহনকারীর নোট পরিবহনের দেনায় (২১১৬) — পরিশোধের একই খাত।
 */
final class ANoteOffersEveryPartyTheVoucherOffersTest extends TestCase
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
        app(StandardChart::class)->install();
    }

    public function test_every_party_kind_of_the_voucher_is_offered_on_the_notes(): void
    {
        $kindsOf = fn (string $type) => array_values(array_unique(array_map(fn (string $k) => Note::KINDS[$k], Note::TYPE_KINDS[$type])));
        $debitSide = array_unique([...$kindsOf(Note::TYPE_CDN), ...$kindsOf(Note::TYPE_DN)]);

        foreach (app(PartyRegistry::class)->types() as $type) {
            $this->assertContains($type, $kindsOf(Note::TYPE_CN), "⛔ ক্রেডিট নোটে '{$type}' পক্ষ নেই, অথচ ভাউচারে আছে");
            $this->assertContains($type, $debitSide, "⛔ ডেবিট নোটে '{$type}' পক্ষ নেই, অথচ ভাউচারে আছে");
        }
    }

    public function test_each_kind_lists_the_voucher_s_own_parties(): void
    {
        $this->provider('TRANSPORT', 'P-TR');
        $voucher = collect(app(PartyRegistry::class)->forPicker(evenInactiveWithABalance: true))
            ->mapWithKeys(fn (array $g) => [$g['type'] => array_map(fn ($o) => (int) $o['id'], $g['options'])]);
        $notes = app(NoteAccounts::class);
        $ids = fn (string $kind) => array_map(fn ($o) => (int) $o['id'], $notes->partyOptions($kind));

        foreach ([Note::KIND_CUSTOMER, Note::KIND_EMPLOYEE, Note::KIND_PERSON] as $kind) {
            $this->assertEqualsCanonicalizing($voucher[Note::KINDS[$kind]] ?? [], $ids($kind), "⛔ '{$kind}'-এর তালিকা ভাউচারের নয়");
        }

        $suppliers = $ids(Note::KIND_SUPPLIER);
        $providers = $ids(Note::KIND_SERVICE_PROVIDER);
        $this->assertSame([], array_values(array_intersect($suppliers, $providers)), '⛔ একই সরবরাহকারী দুই ধরনে');
        $this->assertEqualsCanonicalizing($voucher['supplier'], [...$suppliers, ...$providers], '⛔ দুই ভাগ মিলে ভাউচারের পুরো সরবরাহকারী দল নয়');
        $this->assertNotSame([], $providers, 'পরিবহনকারী সেবাদাতার তালিকায় নেই');
    }

    public function test_the_three_note_pages_show_every_kind(): void
    {
        foreach (['cn' => [Note::KIND_CUSTOMER, Note::KIND_SUPPLIER, Note::KIND_SERVICE_PROVIDER, Note::KIND_EMPLOYEE, Note::KIND_PERSON],
            'dn' => [Note::KIND_SUPPLIER, Note::KIND_SERVICE_PROVIDER, Note::KIND_EMPLOYEE, Note::KIND_PERSON]] as $page => $kinds) {
            $shown = collect($this->get(route('accounts.note.'.$page.'.create'))->assertOk()->viewData('kinds'))->pluck('key')->all();
            $this->assertSame($kinds, $shown, "⛔ {$page}-এর পাতায় সব ধরন নেই");

            foreach ($kinds as $kind) {
                $this->get(route('accounts.note.'.$page.'.create', ['kind' => $kind]))->assertOk()->assertSee(__('accounts::note.kind_'.$kind));
            }
        }
    }

    public function test_an_employee_note_moves_the_employee_advance_in_their_name(): void
    {
        $employee = Employee::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->company->defaultBranch()?->id,
            'code' => 'E-77', 'name_en' => 'Rafiq Driver', 'joining_date' => '2026-01-01']);
        $income = (int) Account::query()->postable()->where('type', Account::INCOME)->orderBy('code')->value('id');

        $service = app(NoteService::class);
        $note = $service->confirm($service->create(['direction' => Note::DEBIT, 'party_kind' => Note::KIND_EMPLOYEE, 'party_id' => $employee->id,
            'other_account_id' => $income, 'trx_date' => now()->toDateString(), 'amount' => '500', 'reason' => 'other']));

        $this->assertSame('employee', $note->party_type);
        $this->assertSame(Note::TYPE_DN, $note->note_type, 'কর্মীর ডেবিট নোট সরবরাহকারী-পাশের ডেবিট নোটের কাগজে');
        $lines = LedgerEntry::query()->where('source_type', 'note')->where('source_id', $note->id)->get();
        $advance = $lines->firstWhere('account_id', StandardChart::find(StandardChart::EMPLOYEE_ADVANCE)->id);
        $this->assertNotNull($advance, '⛔ কর্মীর নোট তাঁর অগ্রিমে (১১৩১) বসেনি');
        $this->assertSame(0, bccomp((string) $advance->debit, '500', 4));
        $this->assertSame(['employee', (int) $employee->id], [(string) $advance->party_type, (int) $advance->party_id], '⛔ অগ্রিমের সারি কর্মীর নামে নয়');
        $this->assertSame(0, bccomp((string) $lines->firstWhere('account_id', $income)->credit, '500', 4));
    }

    public function test_a_transporter_note_moves_the_transport_payable(): void
    {
        $transporter = $this->provider('TRANSPORT', 'P-TR2');
        $rent = (int) StandardChart::find(StandardChart::TRANSPORT_PAYABLE)->id;
        // ⓘ তাঁর বকেয়া পরিবহনের দেনায় (ভাড়ার বিল: খরচ Dr / ২১১৬ Cr, তাঁর নামে) — নোট সেখানেই কমায় ([[NoteAccounts::controls()]]: বকেয়া যেখানে)
        app(\App\Core\Engines\Posting\PostingEngine::class)->post(sourceType: 'test.note_party', sourceId: 1, trxDate: now()->toDateString(), lines: [
            ['account_id' => $rent, 'debit' => '0', 'credit' => '900', 'party_type' => 'supplier', 'party_id' => (int) $transporter->id],
            ['account_id' => (int) StandardChart::find(StandardChart::RENT)->id, 'debit' => '900', 'credit' => '0'],
        ], documentNo: 'TEST-TR-1');
        $service = app(NoteService::class);
        $expense = (int) Account::query()->postable()->where('type', Account::EXPENSE)->orderBy('code')->value('id');
        $note = $service->confirm($service->create(['direction' => Note::DEBIT, 'party_kind' => Note::KIND_SERVICE_PROVIDER, 'party_id' => $transporter->id,
            'control_account_id' => $rent, 'other_account_id' => $expense, 'trx_date' => now()->toDateString(), 'amount' => '300', 'reason' => 'other']));

        $line = LedgerEntry::query()->where('source_type', 'note')->where('source_id', $note->id)->where('account_id', $rent)->firstOrFail();
        $this->assertSame(0, bccomp((string) $line->debit, '300', 4), '⛔ পরিবহনকারীর ডেবিট নোট তাঁর দেনা কমায়নি');
        $this->assertSame(['supplier', (int) $transporter->id], [(string) $line->party_type, (int) $line->party_id]);
    }

    private function provider(string $code, string $supplierCode): Supplier
    {
        // ⓘ ডেমোর একজন ধরনহীন সরবরাহকারীকে পরিবহনকারী বানানো — [[ANoteCouldOnlyReachTwoKindsOfPartyTest]]-এর একই পথ ($supplierCode কেবল নাম)
        $type = PartyType::query()->firstOrCreate(['company_id' => $this->company->id, 'code' => $code], [
            'name_en' => 'Transport Vendor', 'name_bn' => 'পরিবহনকারী', 'applies_to' => PartyType::SUPPLIER, 'is_active' => true,
        ]);
        $provider = Supplier::query()->orderByDesc('id')->where('id', '!=', Supplier::query()->orderBy('id')->value('id'))
            ->whereNull('party_type_id')->firstOrFail();
        $provider->forceFill(['party_type_id' => $type->id])->save();

        return $provider;
    }
}
