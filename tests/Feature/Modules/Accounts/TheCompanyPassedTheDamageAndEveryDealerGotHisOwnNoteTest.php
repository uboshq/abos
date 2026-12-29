<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\DealerScope;
use App\Core\Services\ImportRunner;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\DamagePass;
use App\Modules\Accounts\Models\DamagePassLine;
use App\Modules\Accounts\Models\Note;
use App\Modules\Accounts\Services\AccountsSignature;
use App\Modules\Accounts\Services\DamagePassService;
use App\Modules\Accounts\Services\NoteService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\DealerBinding;
use App\Modules\Customer\Services\CustomerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WritesNotesAgainstBills;
use Tests\TestCase;

/**
 * ⭐ ড্যামেজ পাসের তালিকা — মালিক, ২৫ ডিসেম্বর ২০২৬: *"সবার ড্যামেজগুলো একসঙ্গে কোম্পানি থেকে পাস হয়ে আসলে একটা লিস্ট ওপেন হবে …
 * এন্ট্রিটা একসাথে দেবে, পোস্টিং আলাদা আলাদা সবগুলো পার্টির নামে হবে"* (পরামর্শ ক + খ; [[DamagePassService]])।
 *
 * ⓘ দাবি: (১) সুইচ বন্ধ থাকলে মেনু-সারি নেই, ঠিকানা বন্ধ; (২) এক এন্ট্রি → প্রতিটা পার্টির নিজের ক্রেডিট নোট, Dr ১১৫১ / Cr পার্টি;
 * (৩) সই একবার, পুরো তালিকায় — সইয়ের আগে খাতায় কিছু নয়; (৪) Excel থেকে খসড়া, (মাস, পাস নম্বর) ধরে এক তালিকা, ভুল সারিতে কিছুই না;
 * (৫) খসড়া বাতিল হয়, পোস্ট হওয়া তালিকা একসাথে নয়।
 */
final class TheCompanyPassedTheDamageAndEveryDealerGotHisOwnNoteTest extends TestCase
{
    use RefreshDatabase;
    use WritesNotesAgainstBills;

    private Customer $second;

    private Customer $third;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTheNoteScene();

        $customers = app(CustomerService::class);
        $this->second = $customers->create(['name_en' => 'Damage Sub Dealer', 'credit_limit' => 0, 'credit_days' => 0]);
        $this->third = $customers->create(['name_en' => 'Damage Third Dealer', 'credit_limit' => 0, 'credit_days' => 0]);
    }

    public function test_switched_off_the_row_is_hidden_and_the_door_is_shut(): void
    {
        $this->assertFalse(app(DamagePassService::class)->isOn(), '⛔ ড্যামেজ পাস ডিফল্টে চালু — সবার জন্য দরকার নেই।');
        $this->assertNotContains(__('accounts::damage_pass.menu'), $this->menuLabels(), '⛔ সুইচ বন্ধ, তবু মেনুতে ড্যামেজ পাস।');
        $this->get(route('accounts.damage_pass.index'))->assertNotFound();

        $this->expectException(ValidationException::class);
        app(DamagePassService::class)->create(['claim_month' => '2026-11', 'lines' => [['customer_id' => $this->customer->id, 'amount' => '100']]]);
    }

    public function test_one_entry_gives_every_party_its_own_credit_note_on_the_claim_account(): void
    {
        $this->switchOn();
        $this->assertContains(__('accounts::damage_pass.menu'), $this->menuLabels(), '⛔ সুইচ চালু, তবু মেনুতে সারি নেই।');
        $this->get(route('accounts.damage_pass.index'))->assertOk();
        $this->get(route('accounts.damage_pass.create'))->assertOk()->assertSee('data-damage-pass-row="14"', false)
            ->assertSee(route('system_admin.import.index', ['kind' => 'damage_pass']), false);

        $answer = $this->post(route('accounts.damage_pass.store'), [
            'claim_month' => '2026-11', 'pass_ref' => 'CO-DMG-77', 'pass_date' => now()->toDateString(), 'narration' => 'November damage',
            'submit' => 'send',
            'lines' => [
                ['customer_id' => $this->customer->id, 'amount' => '1250.50', 'remark' => 'broken cartons'],
                ['customer_id' => '', 'amount' => '', 'remark' => ''],
                ['customer_id' => $this->second->id, 'amount' => '300', 'product_id' => $this->product->id, 'qty' => '6'],
                ['customer_id' => $this->third->id, 'amount' => '49.50'],
            ],
        ]);

        $pass = DamagePass::query()->latest('id')->firstOrFail();
        $answer->assertRedirect(route('accounts.damage_pass.show', ['pass' => $pass->id]))->assertSessionHasNoErrors();

        $this->assertTrue($pass->isConfirmed(), '⛔ তালিকা পোস্ট হয়নি।');
        $this->assertSame(3, $pass->line_count, '⛔ খালি সারিও তালিকায় উঠল।');
        $this->assertMoney('1600.00', (string) $pass->total);
        $this->assertSame(0, LedgerEntry::query()->where('source_type', DamagePass::drillSourceType())->count(), '⛔ তালিকা নিজে খাতায় বসল — বসার কথা নোটের।');

        $expected = [(int) $this->customer->id => '1250.50', (int) $this->second->id => '300.00', (int) $this->third->id => '49.50'];

        foreach ($pass->lines as $line) {
            $note = Note::query()->findOrFail($line->note_id);

            $this->assertSame($note->document_no, $line->note_no);
            $this->assertTrue($note->isConfirmed(), "⛔ সারি {$line->line_no}-এর নোট খসড়াই রইল — তালিকার সই নোটে পৌঁছায়নি।");
            $this->assertSame(Note::CREDIT, $note->direction);
            $this->assertSame('customer', $note->party_type);
            $this->assertSame((int) $line->customer_id, (int) $note->party_id, '⛔ নোট অন্য পার্টির নামে।');
            $this->assertSame('damage_claim', $note->reason);
            $this->assertStringContainsString($pass->document_no, (string) $note->narration, '⛔ নোট থেকে তালিকায় ফেরার নম্বর নেই।');
            $this->assertMoney($expected[(int) $line->customer_id], (string) $note->total);

            $this->assertMoney($expected[(int) $line->customer_id],
                $this->sideOn(Note::drillSourceType(), (int) $note->id, StandardChart::DAMAGE_CLAIM, 'debit'), '⛔ ১১৫১-এ ড্যামেজ দাবি বসেনি।');
            $credited = bcadd((string) LedgerEntry::query()->where('source_type', Note::drillSourceType())->where('source_id', $note->id)
                ->where('party_type', 'customer')->where('party_id', $line->customer_id)->sum('credit'), '0', 4);
            $this->assertMoney($expected[(int) $line->customer_id], $credited, '⛔ পার্টির পাওনা কমেনি — পোস্টিং তার নিজের নামে হয়নি।');
        }

        $this->assertSame(3, Note::query()->where('reason', 'damage_claim')->distinct()->count('party_id'), '⛔ প্রতিটা পার্টির আলাদা নোট হয়নি।');

        $page = $this->get(route('accounts.damage_pass.show', ['pass' => $pass->id]))->assertOk();
        foreach ($pass->lines as $line) {
            $page->assertSee((string) $line->note_no);
        }
    }

    public function test_the_list_asks_for_one_signature_and_nothing_reaches_the_books_before_it(): void
    {
        $this->switchOn();
        ApprovalFlow::query()->where('company_id', $this->company->id)->where('module', AccountsSignature::MODULE)
            ->where('action', AccountsSignature::DAMAGE_PASS)->delete();
        $flow = ApprovalFlow::query()->create(['company_id' => $this->company->id, 'module' => AccountsSignature::MODULE,
            'action' => AccountsSignature::DAMAGE_PASS, 'is_active' => true]);
        ApprovalFlowStep::query()->create(['approval_flow_id' => $flow->id, 'level' => 1,
            'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->owner->id]);
        ApprovalEngine::flowsChanged();

        // ⓘ লেখেন হিসাবরক্ষক — সই মালিকের
        $this->actingAs(User::query()->where('email', 'accounts@abos.test')->firstOrFail());
        $passes = app(DamagePassService::class);
        $pass = $passes->post($passes->create(['claim_month' => '2026-10', 'pass_ref' => 'CO-DMG-10', 'lines' => [
            ['customer_id' => $this->customer->id, 'amount' => '500'],
            ['customer_id' => $this->second->id, 'amount' => '250'],
        ]]));

        $this->assertTrue($pass->fresh()->isDraft(), '⛔ সই ছাড়াই তালিকা পোস্ট হলো।');
        $this->assertSame(0, $pass->lines()->whereNotNull('note_id')->count(), '⛔ সইয়ের আগেই নোট তৈরি হলো।');

        $approvals = Approval::query()->where('approvable_type', (new DamagePass)->getMorphClass())->where('approvable_id', $pass->id)->get();
        $this->assertCount(1, $approvals, '⛔ এক তালিকায় একটার বেশি সই চাওয়া হলো।');
        $this->assertMoney('750.00', (string) $approvals->first()->amount, '⛔ সইয়ের অঙ্ক তালিকার মোট নয়।');

        $this->get(route('accounts.damage_pass.index', ['stage' => 'waiting']))->assertOk()->assertSee($pass->document_no);

        $this->actingAs($this->owner);
        app(ApprovalEngine::class)->approve($approvals->first(), $this->owner);

        $fresh = DamagePass::query()->findOrFail($pass->id);
        $this->assertTrue($fresh->isConfirmed(), '⛔ মালিক সই দিলেন, অথচ তালিকা খসড়াই রইল।');
        $this->assertSame(2, $fresh->lines()->whereNotNull('note_id')->count());
        $this->assertSame(2, Note::query()->whereIn('id', $fresh->lines()->pluck('note_id'))->where('status', 'confirmed')->count());
        $this->assertSame(0, Approval::query()->where('approvable_type', (new Note)->getMorphClass())
            ->whereIn('approvable_id', $fresh->lines()->pluck('note_id'))->count(), '⛔ প্রতিটা নোটে আবার আলাদা সই চাওয়া হলো।');
    }

    public function test_the_companys_excel_makes_one_draft_per_month_and_pass_and_a_bad_row_saves_nothing(): void
    {
        $this->switchOn();
        $codes = [$this->customer->fresh()->code, $this->second->fresh()->code, $this->third->fresh()->code];
        $this->assertArrayHasKey('damage_pass', app(ImportRunner::class)->available());

        $before = DamagePass::query()->count();
        $bad = app(ImportRunner::class)->run('damage_pass', $this->csv([
            ['2026-11', 'P-1', $codes[0], '100', '', '', ''],
            ['2026-11', 'P-1', 'NO-SUCH-CUSTOMER', '50', '', '', ''],
        ]));
        $this->assertNotSame([], $bad['failed'] ?? [], '⛔ নেই এমন গ্রাহকের সারি ধরা পড়েনি।');
        $this->assertSame($before, DamagePass::query()->count(), '⛔ একটা সারি ভুল, তবু অর্ধেক তালিকা বসল।');

        $good = app(ImportRunner::class)->run('damage_pass', $this->csv([
            ['2026-11', 'P-1', $codes[0], '1,200.00', $this->product->code, '4', 'torn'],
            ['2026-11', 'P-1', $codes[1], '300', '', '', ''],
            ['2026-12', 'P-2', $codes[2], '৭৫', '', '', ''],
        ]));
        $this->assertSame([], $good['failed'] ?? [], json_encode($good));

        $made = DamagePass::query()->with('lines')->orderBy('id')->get()->slice($before)->values();
        $this->assertCount(2, $made, '⛔ (মাস, পাস নম্বর) ধরে দুটো তালিকা হওয়ার কথা।');
        $this->assertSame(['2026-11', '2026-12'], $made->pluck('claim_month')->all());
        $this->assertTrue($made->every(fn (DamagePass $p) => $p->isDraft()), '⛔ Excel থেকে সরাসরি খাতায় উঠল — খসড়া হওয়ার কথা।');
        $this->assertMoney('1500.00', (string) $made[0]->total);
        $this->assertMoney('75.00', (string) $made[1]->total, '⛔ বাংলা অঙ্ক পড়া যায়নি।');
        $this->assertSame((int) $this->product->id, (int) $made[0]->lines->first()->product_id);
        $this->assertSame(0, Note::query()->where('reason', 'damage_claim')->count(), '⛔ আনার সময়েই নোট তৈরি হলো।');
    }

    public function test_a_draft_is_cancelled_but_a_posted_list_goes_back_only_note_by_note(): void
    {
        $this->switchOn();
        $passes = app(DamagePassService::class);

        $draft = $passes->create(['claim_month' => '2026-09', 'lines' => [['customer_id' => $this->customer->id, 'amount' => '80']]]);
        $this->post(route('accounts.damage_pass.cancel', ['pass' => $draft->id]), ['cancel_reason' => 'wrong month'])->assertSessionHasNoErrors();
        $this->assertTrue($draft->fresh()->isCancelled());

        $posted = $passes->post($passes->create(['claim_month' => '2026-09', 'lines' => [['customer_id' => $this->customer->id, 'amount' => '80']]]));
        $this->assertTrue($posted->isConfirmed());

        $this->post(route('accounts.damage_pass.cancel', ['pass' => $posted->id]), ['cancel_reason' => 'try'])
            ->assertSessionHasErrors('cancel_reason');
        $this->assertTrue($posted->fresh()->isConfirmed(), '⛔ পোস্ট হওয়া তালিকা একসাথে বাতিল হলো — নোটগুলো খাতায় রয়ে যেত।');
    }

    public function test_a_party_of_another_company_or_a_zero_amount_is_refused(): void
    {
        $this->switchOn();

        try {
            app(DamagePassService::class)->create(['claim_month' => '2026-11', 'lines' => [
                ['customer_id' => 999999, 'amount' => '10'],
                ['customer_id' => $this->second->id, 'amount' => '0'],
            ]]);
            $this->fail('⛔ অচেনা পার্টি আর শূন্য টাকা মেনে নেওয়া হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines.0.customer_id', $e->errors());
            $this->assertArrayHasKey('lines.1.amount', $e->errors());
        }

        $this->assertSame(0, DamagePass::query()->count());
    }

    public function test_the_same_pass_is_not_taken_twice_but_a_reversed_or_cancelled_one_can_come_again(): void
    {
        $this->switchOn();
        $passes = app(DamagePassService::class);
        $entry = ['claim_month' => '2026-11', 'pass_ref' => 'P-9', 'lines' => [['customer_id' => $this->customer->id, 'amount' => '400']]];

        $first = $passes->create($entry);
        $this->assertRefused(fn () => $passes->create($entry), 'pass_ref');

        $file = [['2026-11', 'P-9', $this->customer->fresh()->code, '400', '', '', '']];
        $again = app(ImportRunner::class)->run('damage_pass', $this->csv($file));
        $this->assertNotSame([], $again['failed'] ?? [], '⛔ একই পাস Excel থেকে দ্বিতীয়বার উঠল।');
        $this->assertSame(1, DamagePass::query()->count());

        // ⓘ একই পাসের বাকি অংশ — অন্য পার্টি — দ্বিতীয় তালিকায় চলে
        $passes->create(['lines' => [['customer_id' => $this->second->id, 'amount' => '400']]] + $entry);

        $passes->cancel($first, 'typed wrong');
        $second = $passes->post($passes->create($entry));
        $this->assertRefused(fn () => $passes->create($entry), 'pass_ref');

        app(NoteService::class)->cancel(Note::query()->findOrFail($second->lines()->firstOrFail()->note_id), 'wrong party');
        $this->assertTrue($passes->create($entry)->isDraft(), '⛔ নোট উল্টানোর পরেও পাসটা আবার তোলা গেল না।');
    }

    public function test_an_odd_figure_is_refused_in_words_and_never_breaks_the_page(): void
    {
        $this->switchOn();

        foreach (['1e5', '0.001', '-5', 'abc', '9999999999999999'] as $odd) {
            $this->post(route('accounts.damage_pass.store'), ['claim_month' => '2026-11', 'submit' => 'draft',
                'lines' => [['customer_id' => $this->customer->id, 'amount' => $odd]]])->assertSessionHasErrors('lines.0.amount');
        }

        $this->assertSame(0, DamagePass::query()->count());
        $this->assertSame('1250.50', DamagePassService::figure('১,২৫০.৫০', 2));
        $this->assertSame('1250.50', DamagePassService::figure('1250.4999999999', 2));
    }

    public function test_more_rows_keeps_what_was_typed(): void
    {
        $this->switchOn();

        $this->followingRedirects()->post(route('accounts.damage_pass.store'), ['claim_month' => '2026-11', 'submit' => 'more',
            'lines' => array_fill(0, 15, ['customer_id' => '', 'amount' => '', 'remark' => 'typed-before-more'])])
            ->assertOk()->assertSee('typed-before-more')->assertSee('data-damage-pass-row="29"', false);

        $this->assertSame(0, DamagePass::query()->count(), '⛔ "আরও সারি" চাপতেই তালিকা জমা হলো।');
    }

    public function test_a_salesman_opens_only_a_list_whose_every_dealer_is_his(): void
    {
        $this->switchOn();
        $passes = app(DamagePassService::class);
        $mixed = $passes->create(['claim_month' => '2026-11', 'lines' => [
            ['customer_id' => $this->second->id, 'amount' => '10'], ['customer_id' => $this->third->id, 'amount' => '20'],
        ]]);
        $own = $passes->create(['claim_month' => '2026-11', 'lines' => [['customer_id' => $this->second->id, 'amount' => '30']]]);

        $salesman = User::query()->where('email', 'salesman@abos.test')->firstOrFail();
        DealerBinding::query()->create(['company_id' => $this->company->id, 'user_id' => $salesman->id,
            'customer_id' => $this->second->id, 'starts_on' => now()->subDay()->toDateString()]);
        app(SettingsService::class)->set(DealerScope::SWITCH, true);
        app(SettingsService::class)->flush();
        $this->actingAs($salesman);
        app(DealerScope::class)->forget();
        $this->assertTrue(app(DealerScope::class)->walled(), 'বিক্রয়কর্মী দেয়ালের বাইরে — দাবিটা ফাঁকা।');

        $this->assertNull(DamagePass::query()->find($mixed->id), '⛔ অন্যের ডিলারের টাকা বিক্রয়কর্মী দেখলেন।');
        $this->assertNotNull(DamagePass::query()->find($own->id), '⛔ নিজের ডিলারের তালিকাও হারাল।');
        $this->assertSame([(int) $this->second->id], DamagePassLine::query()->distinct()->pluck('customer_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(2, $mixed->lines()->count(), '⛔ পোস্ট অর্ধেক সারি দেখত — বাকি ডিলারের নোট হতো না।');
    }

    private function assertRefused(callable $act, string $field): void
    {
        try {
            $act();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());

            return;
        }

        $this->fail('⛔ একই পাস দ্বিতীয়বার নেওয়া হলো — ডিলারের পাওনা দুবার কমত।');
    }

    private function switchOn(): void
    {
        $settings = app(SettingsService::class);
        $settings->set(DamagePassService::SETTING, true);
        $settings->flush();
    }

    /** @return list<string> মেনুর প্রতিটা সারির লেখা, যত গভীরেই থাকুক ([[TheNotesHaveThreeMenuRowsTest]]-এর একই হাঁটা) */
    private function menuLabels(): array
    {
        $labels = [];
        $walk = function (array $rows) use (&$walk, &$labels): void {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                if (isset($row['label']) && is_string($row['label'])) {
                    $labels[] = $row['label'];
                }
                $walk($row);
            }
        };
        $walk(app(MenuBuilder::class)->forUser($this->owner->fresh()));

        return $labels;
    }

    /** @param  list<list<string>>  $rows */
    private function csv(array $rows): UploadedFile
    {
        $out = "claim_month,pass_ref,customer_code,amount,product_code,qty,remark\n";

        foreach ($rows as $row) {
            $out .= implode(',', array_map(fn ($cell) => str_contains($cell, ',') ? '"'.$cell.'"' : $cell, $row))."\n";
        }

        $path = tempnam(sys_get_temp_dir(), 'dmp').'.csv';
        file_put_contents($path, $out);

        return new UploadedFile($path, 'damage-pass.csv', 'text/csv', null, true);
    }
}
