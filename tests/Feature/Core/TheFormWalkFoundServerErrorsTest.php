<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Hr\Models\PayrollRun;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * ⛔ মালিকের নির্দেশে mgo ডেমোর হাঁটা, ধাপ ২ (২৩ ডিসেম্বর ২০২৬): প্রতিটা ফর্ম পাতার নিজের মান দিয়ে জমা — যেখানে ৫০০ এল, তার পাহারা।
 *   ব্যবহারকারীর ভুল বা পুরনো পাতা সার্ভারের ভুল নয়: পর্দায় কথা, ৫০০ নয়।
 */
final class TheFormWalkFoundServerErrorsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    /** ১ · আগেই সই হওয়া কাগজে "না" / "অনুমোদন" / "ফেরত" — পুরনো পাতা বা দুই ট্যাব থেকে; আগে ৫০০ (RuntimeException) */
    public function test_a_paper_already_settled_answers_in_words_not_500(): void
    {
        $run = PayrollRun::create([
            'company_id' => $this->company->id, 'document_no' => 'PRL-WALK-1', 'month' => now()->format('Y-m'),
            'trx_date' => now()->toDateString(), 'gross_total' => '9000', 'deduction_total' => '0', 'net_total' => '9000',
            'employee_count' => 1, 'created_by' => $this->owner->id,
        ]);
        $done = Approval::create([
            'company_id' => $this->company->id, 'approvable_type' => PayrollRun::class, 'approvable_id' => $run->id,
            'module' => 'hr', 'action' => 'payroll', 'amount' => '9000', 'status' => Approval::APPROVED,
            'current_level' => 1, 'requested_by' => $this->owner->id, 'requested_at' => now(),
        ]);

        $inbox = route('approval.inbox.index');
        $this->from($inbox)->post(route('approval.inbox.reject', $done->id), ['remarks' => 'Too late'])
            ->assertRedirect($inbox)->assertSessionHasErrors(['approval' => __('approval::message.already_decided')]);
        $this->from($inbox)->post(route('approval.inbox.approve', $done->id))
            ->assertRedirect($inbox)->assertSessionHasErrors('approval');
        $this->from($inbox)->post(route('approval.inbox.send_back', $done->id), ['remarks' => 'Fix it'])
            ->assertRedirect($inbox)->assertSessionHasErrors('approval');

        $this->assertSame(Approval::APPROVED, $done->fresh()->status, '⛔ সই হওয়া কাগজের অবস্থা বদলে গেল।');
    }

    /** ২ · জার্নালের টাকার ঘরে অঙ্ক নয় এমন কিছু — নিয়মের ভুল-বার্তা, ৫০০ নয় (আগে bccomp() ValueError) */
    public function test_a_journal_line_with_words_for_money_is_a_rule_error(): void
    {
        $this->post(route('accounts.voucher.store', Voucher::JOURNAL), [
            'trx_date' => now()->toDateString(),
            'narration' => 'Form walk',
            'lines' => [
                ['account_id' => '', 'debit' => 'Demo walk 1a2b3', 'credit' => ''],
                ['account_id' => '', 'debit' => '', 'credit' => 'abc'],
            ],
        ])->assertRedirect()->assertSessionHasErrors(['lines.0.debit', 'lines.1.credit']);
    }

    /** ৩ · অভিযোগের নম্বর কোম্পানি জুড়ে — এক শাখা বাছা অবস্থায়ও অন্য শাখার শেষ নম্বরের পরেরটা (আগে আবার TKT-000001, unique-এ ৫০০) */
    public function test_a_ticket_number_counts_every_branch_even_when_one_is_picked(): void
    {
        $home = (int) $this->company->defaultBranch()?->id;
        $away = Branch::query()->create(['company_id' => $this->company->id, 'code' => 'WALK-B', 'name_en' => 'Walk branch', 'is_active' => true]);
        $desk = app(TicketDesk::class);

        $first = $desk->open($this->company->id, ['subject' => 'Screen', 'contact_mobile' => '01700000001', 'branch_id' => $home]);

        // ⓘ হেডারে অন্য শাখা বাছা — প্রথম অভিযোগটা দেয়ালের বাইরে
        $this->owner->forceFill(['view_all_branches' => false, 'current_branch_id' => $away->id])->save();
        CompanyContext::set($this->company->id, $away->id);
        $this->actingAs($this->owner->fresh());

        $second = $desk->open($this->company->id, ['subject' => 'Battery', 'contact_mobile' => '01700000002', 'branch_id' => $away->id]);

        $this->assertNotSame($first->ticket_no, $second->ticket_no, '⛔ দুই শাখার অভিযোগ একই নম্বর পেল।');
    }

    /**
     * ৪ · প্রতিটা "exists:/unique:" নিয়মের টেবিল সত্যিই আছে — বিউটির কোর্স আর আগাম বিক্রি `taxes` খুঁজত (টেবিলটা `mdm_taxes`), আর কর
     *   বাছলেই ৫০০। ⓘ নিয়মটা কেবল মান থাকলে চলে, তাই খালি ফর্মের পরীক্ষা এটা ধরে না — এখানে কোড পড়ে সব নিয়ম একসাথে।
     */
    public function test_every_exists_and_unique_rule_names_a_table_that_is_there(): void
    {
        $missing = [];
        foreach ((new Finder)->files()->in(app_path())->name('*.php') as $file) {
            $code = (string) file_get_contents($file->getPathname());
            preg_match_all("/Rule::(?:exists|unique)\\(\\s*'([a-z0-9_]+)'/", $code, $a);
            preg_match_all("/['\"|](?:exists|unique):([a-z0-9_]+)[,'\"|]/", $code, $b);
            foreach (array_unique(array_merge($a[1], $b[1])) as $table) {
                if (! Schema::hasTable($table)) {
                    $missing[] = $table.' ← '.str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                }
            }
        }

        $this->assertSame([], $missing, "⛔ যাচাইয়ের নিয়ম এমন টেবিল খোঁজে যা নেই — মান এলেই ৫০০:\n".implode("\n", $missing));
    }
}
