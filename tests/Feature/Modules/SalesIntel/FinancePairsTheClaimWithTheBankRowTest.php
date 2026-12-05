<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\BankLine;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Services\BankMatching;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ জমা ব্যাংকের সাথে মেলানো — নমুনা v4-এর পর্দা ১৬ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * হাতে মেলানো — নমুনার অঙ্কই (৩০ নভেম্বর – ৫ ডিসেম্বর):
 *   দাবি: রহমান DBBL-77120 ৪০,০০০ · মদিনা BK8H2Q19 ৩৫,০০০ · আল-আমিন CHQ 004512 ৪৮,০০০ · সোনালী নগদ ২০,০০০ (৩০-১১) = ১,৪৩,০০০
 *   ব্যাংক: ১ CASH DEP DBBL-77120 ৪০,০০০ · ২ BEFTN ADI INTERNAL ২,৫০,০০০ · ৩ BKASH SETTLE BK8H2Q19 ৩৫,০০০ · ৪ CASH DEP MIRPUR ১৯,৫০০
 *   রহমান হাতে পাকা → পাকা ৪০,০০০; মদিনা প্রস্তাব (সারি ৩) → ৩৫,০০০; এখনো মেলেনি ১,৪৩,০০০ − ৪০,০০০ − ৩৫,০০০ = ৬৮,০০০
 */
final class FinancePairsTheClaimWithTheBankRowTest extends TestCase
{
    use RefreshDatabase;

    private const STATEMENT = "date,description,credit\n"
        ."2026-12-01,CASH DEP DBBL-77120,40000\n"
        ."02-12-2026,BEFTN ADI INTERNAL,\"2,50,000\"\n"
        ."2026-12-02,CHARGES,-150\n"
        ."2026-12-03,BKASH SETTLE BK8H2Q19,35000\n"
        ."2026-12-04,CASH DEP MIRPUR,19500\n";

    private Company $company;

    private User $finance;

    private User $sr;

    /** @var array<string, Entry> */
    private array $claims = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-05 11:00:00');

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->finance = $this->person(['sales_intel.view', 'sales_intel.collection.match']);
        $this->sr = $this->person(['sales_intel.view', 'sales_intel.entry.create']);

        $t = GeoUnit::query()->create(['level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        foreach ([['rahman', 'রহমান ট্রেডার্স', 'DBBL-77120', '40000', '2026-12-01', 'bank'], ['madina', 'নিউ মদিনা স্টোর', 'BK8H2Q19', '35000', '2026-12-01', 'mfs'],
            ['alamin', 'আল-আমিন ডিস্ট্রি.', 'CHQ 004512', '48000', '2026-12-03', 'cheque'], ['sonali', 'সোনালী ট্রেডিং', null, '20000', '2026-11-30', 'cash']] as [$key, $name, $ref, $amount, $date, $method]) {
            $d = Distributor::query()->create(['code' => 'D-'.$key, 'name' => $name, 'territory_id' => $t->id]);
            $e = new Entry(['kind' => 'collection', 'mode' => 'value', 'entry_date' => $date, 'distributor_id' => $d->id, 'source' => 'sr', 'reference' => $ref]);
            $e->forceFill(['status' => 'approved', 'gross_amount' => $amount, 'net_amount' => $amount, 'match_status' => 'claimed', 'method' => $method, 'created_by' => $this->sr->id])->save();
            $this->claims[$key] = $e;
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_statement_comes_in_once_skips_debits_and_a_bad_file_saves_nothing(): void
    {
        $this->actingAs($this->finance);
        $this->post(route('sales_intel.reconcile.import'), ['bank_name' => 'ডাচ-বাংলা', 'file' => UploadedFile::fake()->createWithContent('s.csv', self::STATEMENT)])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(4, BankLine::query()->count(), '⛔ খরচের সারিও এল, বা জমার সারি হারাল।');
        $this->assertSame('250000.0000', (string) BankLine::query()->where('description', 'BEFTN ADI INTERNAL')->value('amount'), 'কমা দেওয়া টাকা আর DD-MM-YYYY তারিখ চলে');

        $again = app(BankMatching::class)->import('ডাচ-বাংলা', array_map('str_getcsv', explode("\n", trim(self::STATEMENT))), $this->finance);
        $this->assertSame(0, $again['added'], '⛔ একই বিবরণী আবার আনলে সারি দুবার বসল।');
        $this->assertSame(4, BankLine::query()->count());

        try {
            app(BankMatching::class)->import('সোনালী', [['2026-12-01', 'OK ROW', '100'], ['2026-13-01', 'BAD DATE', '5']], $this->finance);
            $this->fail('⛔ ভুল তারিখসহ বিবরণী বসে গেল।');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('2', implode(' ', $e->errors()['file']));
        }
        $this->assertSame(0, BankLine::query()->where('bank_name', 'সোনালী')->count(), '⛔ ভুল ফাইলের ভালো সারি বসে গেল।');
    }

    public function test_the_page_proposes_the_exact_pair_and_the_totals_match_the_hand_case(): void
    {
        $this->statement();
        $rows = BankLine::query()->orderBy('id')->get()->values();
        $this->actingAs($this->finance);

        // ⓘ রহমান — হাতে জোড়া; BEFTN — এই মডিউলের নয়
        $this->post(route('sales_intel.reconcile.confirm', $rows[0]), ['entry_id' => $this->claims['rahman']->id])->assertSessionHasNoErrors();
        $this->post(route('sales_intel.reconcile.ours', $rows[1]), ['ours' => 0])->assertSessionHasNoErrors();

        $page = $this->get(route('sales_intel.reconcile.index', ['bank' => 'ডাচ-বাংলা', 'from' => '2026-11-30', 'to' => '2026-12-05']))->assertOk();
        $this->assertSame([$rows[2]->id => $this->claims['madina']->id], $page->viewData('proposals'), '⛔ প্রস্তাব রেফারেন্স+টাকা হুবহু মিলিয়ে নয়।');
        $t = $page->viewData('totals');
        foreach (['all' => '143000', 'matched' => '40000', 'proposed' => '35000', 'open' => '68000'] as $k => $v) {
            $this->assertSame(0, bccomp($t[$k], $v, 4), "⛔ {$k}: {$t[$k]}, হাতে {$v}");
        }
        $page->assertSee('প্রস্তাব → সারি 3')->assertSee('মেলেনি · 5 দিন')->assertSee('বিবরণীতে নেই')->assertSee('এই মডিউলের নয়')
            // ⓘ চার মোট নিচের অবস্থা-সারিতে বসে, যেটা কেবল যে রূপ চায় সেখানে আঁকা হয় — অঙ্ক উপরে viewData-তে হুবহু মেলানো
            ->assertSee('সব প্রস্তাব নিশ্চিত করুন (1টা)');

        $this->post(route('sales_intel.reconcile.confirm_all'), ['bank' => 'ডাচ-বাংলা', 'from' => '2026-11-30', 'to' => '2026-12-05'])->assertSessionHasNoErrors();
        $this->assertSame('matched', $this->claims['madina']->fresh()->getAttribute('match_status'), '⛔ "সব প্রস্তাব পাকা" দাবিকে "মিলেছে" করল না।');
        $this->assertSame($this->claims['madina']->id, (int) $rows[2]->fresh()->entry_id);
        $this->assertSame('claimed', $this->claims['alamin']->fresh()->getAttribute('match_status'), '⛔ প্রস্তাব ছাড়া দাবিও পাকা হলো।');
    }

    public function test_the_writer_never_confirms_and_amounts_must_be_exact_and_a_row_pairs_once(): void
    {
        $this->statement();
        $rows = BankLine::query()->orderBy('id')->get()->values();
        $matching = app(BankMatching::class);

        // ⛔ যিনি আদায় লিখলেন — চাবি থাকলেও নিজে পাকা নয়
        Permission::findOrCreate('sales_intel.collection.match', 'web');
        $this->sr->givePermissionTo('sales_intel.collection.match');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertRefused(fn () => $matching->confirm($rows[0], $this->claims['rahman'], $this->sr->fresh()), '⛔ লেখক নিজের আদায় নিজে পাকা করলেন।');

        // ⛔ টাকা আলাদা — মিরপুরের ১৯,৫০০ সোনালীর ২০,০০০-এর সাথে নয়
        $this->assertRefused(fn () => $matching->confirm($rows[3], $this->claims['sonali'], $this->finance), '⛔ টাকা না মিলেও জোড়া হলো।');

        $matching->confirm($rows[0], $this->claims['rahman'], $this->finance);
        $this->assertRefused(fn () => $matching->confirm($rows[0], $this->claims['madina'], $this->finance), '⛔ একই সারি দুটো দাবির সাথে।');
        $this->assertRefused(fn () => $matching->setOurs($rows[0], false, $this->finance), '⛔ পাকা সারি "এই মডিউলের নয়" হলো।');
        $this->assertSame(0, BankLine::query()->whereNull('entry_id')->where('status', 'matched')->count());
    }

    public function test_two_claims_with_the_same_reference_and_amount_are_never_proposed(): void
    {
        $this->statement();
        $m = $this->claims['madina'];
        $twin = new Entry(['kind' => 'collection', 'mode' => 'value', 'entry_date' => '2026-12-02', 'distributor_id' => $m->distributor_id, 'source' => 'sr', 'reference' => $m->reference]);
        $twin->forceFill(['status' => 'approved', 'gross_amount' => '35000', 'net_amount' => '35000', 'match_status' => 'claimed', 'method' => 'mfs', 'created_by' => $this->sr->id])->save();

        $page = $this->actingAs($this->finance)->get(route('sales_intel.reconcile.index', ['bank' => 'ডাচ-বাংলা', 'from' => '2026-11-30', 'to' => '2026-12-05']))->assertOk();
        $this->assertNotContains($this->claims['madina']->id, $page->viewData('proposals'), '⛔ দুই দাবির একটা আন্দাজে বাছা হলো।');
    }

    public function test_someone_without_the_finance_key_looks_but_never_pairs(): void
    {
        $this->statement();
        $line = BankLine::query()->orderBy('id')->firstOrFail();
        $this->actingAs($this->sr);
        $this->get(route('sales_intel.reconcile.index'))->assertOk()->assertDontSee('data-confirm-all', false);
        $this->post(route('sales_intel.reconcile.confirm', $line), ['entry_id' => $this->claims['rahman']->id])->assertForbidden();
        $this->post(route('sales_intel.reconcile.import'), ['bank_name' => 'X', 'file' => UploadedFile::fake()->createWithContent('s.csv', self::STATEMENT)])->assertForbidden();
        $this->assertSame('claimed', $this->claims['rahman']->fresh()->getAttribute('match_status'));
    }

    private function statement(): void
    {
        app(BankMatching::class)->import('ডাচ-বাংলা', array_map('str_getcsv', explode("\n", trim(self::STATEMENT))), $this->finance);
    }

    private function assertRefused(\Closure $act, string $why): void
    {
        try {
            $act();
        } catch (ValidationException) {
            return;
        }
        $this->fail($why);
    }

    private function person(array $keys): User
    {
        $user = User::factory()->create(['current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh() ?? $user;
    }
}
