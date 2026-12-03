<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Posting\PostingEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Note;
use App\Modules\Accounts\Services\NoteAccounts;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * নোটের "অন্য পাশ" আগে থেকে বাছা ([[NoteAccounts::defaultOther()]]) — Infection-এর বেঁচে থাকা ৯টা মিউট্যান্টের পরীক্ষা (৩ ডিসেম্বর ২০২৬,
 * fe/notes-every-party; main-এ ২১টা বাঁচত)।
 *
 * ⭐ যা পাহারা দেয়:
 * - গ্রাহকের ক্রেডিট নোটে আগে বিক্রয় ফেরত (৪১১০) — ছাড় বা দাবি নয়; তিনটার কোনোটাই না থাকলে কিছু নয়, ভাঙে না;
 * - কেবল সেবাদাতার বেলায় পুরনো বিল দেখা হয় — একই নম্বরের ব্যক্তি বা কর্মীর বেলায় নয়;
 * - "শেষ বিল" মানে তাঁর পাওনা বাড়ানো (Cr) আর খরচে বসা (Dr) দাখিলা — তাঁকে দেওয়া টাকা বা খরচ ফেরতের দাখিলা নয়, যত নতুনই হোক;
 * - ৳১-এর বিলও বিল।
 * ⓘ দুইটা মিউট্যান্ট সমতুল্য, পরীক্ষায় মারা যায় না: `$partyId <= 0` বনাম `< 0` (০ নম্বরের পক্ষ হয় না), আর `(int)` বাদ দেওয়া
 *   (ডাটাবেজের সংযোগ সংখ্যাই ফেরায়)।
 */
final class ANoteGuessesItsOtherSideFromTheRightPastBillTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
    }

    public function test_a_customer_credit_note_defaults_to_sales_return_and_to_nothing_when_none_is_open(): void
    {
        $notes = app(NoteAccounts::class);
        $this->assertSame($this->id(StandardChart::SALES_RETURN), $notes->defaultOther(Note::KIND_CUSTOMER, Note::CREDIT, 0), '⛔ গ্রাহকের ক্রেডিট নোট বিক্রয় ফেরতে নয়');
        $this->assertSame($this->id(StandardChart::SALES), $notes->defaultOther(Note::KIND_CUSTOMER, Note::DEBIT, 0));

        Account::query()->whereIn('code', [StandardChart::SALES_RETURN, StandardChart::DISCOUNT_GIVEN, StandardChart::DAMAGE_CLAIM])->update(['is_group' => true]);   // ⓘ দল-খাতে দাখিলা বসে না — তালিকা খালি
        $this->assertNull(app(NoteAccounts::class)->defaultOther(Note::KIND_CUSTOMER, Note::CREDIT, 0), '⛔ কোনো খাত না থাকলে ভাঙল বা ভুল খাত দিল');
    }

    public function test_only_a_service_provider_reads_the_past_bills(): void
    {
        $provider = $this->provider();
        $this->bill($provider, $this->id(StandardChart::RENT), '900');

        $notes = app(NoteAccounts::class);
        $this->assertSame($this->id(StandardChart::RENT), $notes->defaultOther(Note::KIND_SERVICE_PROVIDER, Note::DEBIT, (int) $provider->id));
        // ⛔ একই নম্বরের ব্যক্তি বা কর্মী — সরবরাহকারীর বিল তাঁদের নয়
        $this->assertNull($notes->defaultOther(Note::KIND_PERSON, Note::DEBIT, (int) $provider->id), '⛔ ব্যক্তির নোট সরবরাহকারীর বিল থেকে খাত নিল');
        $this->assertNull($notes->defaultOther(Note::KIND_EMPLOYEE, Note::DEBIT, (int) $provider->id), '⛔ কর্মীর নোট সরবরাহকারীর বিল থেকে খাত নিল');
    }

    public function test_the_last_bill_is_one_that_raised_what_we_owe_even_for_one_taka(): void
    {
        $provider = $this->provider();
        $rent = $this->id(StandardChart::RENT);
        $other = (int) Account::query()->postable()->where('type', Account::EXPENSE)->where('id', '!=', $rent)->orderBy('code')->value('id');
        $cash = (int) Account::query()->where('money_kind', Account::CASH)->postable()->orderBy('code')->value('id');
        $payable = $this->id(StandardChart::VENDOR_PAYABLE);

        // ⓘ ৳১-এর বিল — বিলই
        $this->bill($provider, $rent, '1');
        $this->assertSame($rent, app(NoteAccounts::class)->defaultOther(Note::KIND_SERVICE_PROVIDER, Note::DEBIT, (int) $provider->id), '⛔ ৳১-এর বিল গোনা হলো না');

        // ⛔ নতুন দাখিলা, কিন্তু তাঁর পাওনা বাড়ায় না (তাঁকে দেওয়া, সাথে আরেক খরচ) — "শেষ বিল" নয়
        $this->post([[$payable, '50', '0', true], [$other, '50', '0', false], [$cash, '0', '100', false]], $provider);
        // ⛔ নতুন দাখিলা, পাওনা বাড়ায়, কিন্তু খরচটা ফেরত (Cr) — খরচে বসা নয়
        $this->post([[$cash, '150', '0', false], [$payable, '0', '100', true], [$other, '0', '50', false]], $provider);

        $this->assertSame($rent, app(NoteAccounts::class)->defaultOther(Note::KIND_SERVICE_PROVIDER, Note::DEBIT, (int) $provider->id),
            '⛔ শেষ বিল নয় — তাঁকে দেওয়া বা খরচ-ফেরতের দাখিলা থেকে খাত নিল');
    }

    private function provider(): Supplier
    {
        $type = PartyType::query()->firstOrCreate(['company_id' => $this->company->id, 'code' => 'TRANSPORT'], [
            'name_en' => 'Transport Vendor', 'name_bn' => 'পরিবহনকারী', 'applies_to' => PartyType::SUPPLIER, 'is_active' => true,
        ]);
        $provider = Supplier::query()->orderByDesc('id')->where('id', '!=', Supplier::query()->orderBy('id')->value('id'))
            ->whereNull('party_type_id')->firstOrFail();
        $provider->forceFill(['party_type_id' => $type->id])->save();

        return $provider;
    }

    /** সেবাদাতার বিল — খরচ Dr / তাঁর প্রদেয় Cr, তাঁর নামে */
    private function bill(Supplier $provider, int $expense, string $amount): void
    {
        $this->post([[$this->id(StandardChart::VENDOR_PAYABLE), '0', $amount, true], [$expense, $amount, '0', false]], $provider);
    }

    /** @param list<array{0: int, 1: string, 2: string, 3: bool}> $lines খাত, Dr, Cr, পক্ষের সারি কি না */
    private function post(array $lines, Supplier $provider): void
    {
        app(PostingEngine::class)->post(
            sourceType: 'test.note_guess',
            sourceId: ++$this->n,
            trxDate: now()->toDateString(),
            lines: array_map(fn (array $l) => ['account_id' => $l[0], 'debit' => $l[1], 'credit' => $l[2]]
                + ($l[3] ? ['party_type' => 'supplier', 'party_id' => (int) $provider->id] : []), $lines),
            documentNo: 'TEST-NG-'.$this->n,
        );
    }

    private function id(string $code): int
    {
        return (int) StandardChart::find($code)->id;
    }
}
