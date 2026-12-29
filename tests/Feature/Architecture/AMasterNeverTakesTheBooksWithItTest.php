<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Support\SafeForeignKeys;
use App\Models\FinancialYear;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ⛔ একটা মূল সারি (অর্থবছর, খাত, পণ্য, গ্রাহক, কর্মী…) মুছলে টাকা, মজুদ বা সইয়ের প্রমাণ সাথে যায় না — ২৭ সেপ্টেম্বরের অডিট ক §৪
 * ("হিসাবের টেবিলে CASCADE → RESTRICT + পাহারা"); ৩০ ডিসেম্বর ২০২৬।
 *
 * ⓘ আগে `ledger_entries.financial_year_id` CASCADE ছিল: একটা বছরের সারি মুছলে তার পুরো খতিয়ান নীরবে চলে যেত।
 * ⓘ [[SETTINGS_ONLY]]-এর টেবিল কেবল মূল সারির নিজের সেটিংস — সাথে গেলে কোনো প্রমাণ হারায় না। নতুন CASCADE এখানে না থাকলে লাল।
 */
final class AMasterNeverTakesTheBooksWithItTest extends TestCase
{
    use RefreshDatabase;

    /** মূল টেবিল → যে সন্তান-টেবিল সাথে যেতে পারে */
    private const SETTINGS_ONLY = [
        'financial_years' => [],
        'accounts' => ['cash_tills', 'fin_institution_accounts'], // ⓘ বাক্সে গণনা থাকলে সেটাই আটকায় (cash_counts)
        'cash_tills' => ['pos_kind_settings'],
        // ⓘ গ্রাহকের নিজের পছন্দ, ঠিকানা, মতামত আর আবার-গোনা যায় এমন অবস্থা; টাকা, অনুমোদন আর ইতিহাস এখানে নয়
        'customers' => ['customer_conduct_notes', 'dealer_bindings', 'promotion_stamps', 'sal_customer_targets',
            'bw_corporate_members', 'promotion_customer_tiers',
            'commerce_buyer_addresses', 'commerce_cod_blocks', 'commerce_questions', 'commerce_referral_codes', 'commerce_review_asks',
            'commerce_reviews', 'commerce_saved_carts', 'commerce_trade_catalogs', 'commerce_trade_members', 'commerce_wishlist_items',
            'commerce_wishlist_shares',
            'crm_account_parents', 'crm_contacts', 'crm_customer_health', 'crm_customer_marks', 'crm_customer_standings',
            'crm_repurchase_reminders', 'crm_segment_members', 'crm_team_members'],
        'suppliers' => ['pur_rfq_suppliers', 'sup_bank_details'],
        'inv_products' => ['inv_product_branches', 'inv_product_units', 'inv_recipes', 'inv_recipe_lines', 'pur_si_link_products',
            'sal_price_list_items', 'sal_product_targets', 'si_stock_counts', 'commerce_page_redirects', 'commerce_product_images',
            'commerce_product_pages', 'commerce_questions', 'commerce_reviews', 'commerce_trade_catalog_items', 'commerce_wishlist_items',
            'rest_menu_card_items'],
        'inv_warehouses' => ['inv_storage_locations'],
        'hr_employees' => [],
        'acc_fixed_assets' => [],
        'acc_loans' => [],
        'fin_bank_facilities' => [],
        'fin_deposits' => [],
        'fin_hand_loan_accounts' => [],
        'fin_insurance_policies' => [],
        'fin_rental_contracts' => ['fin_rental_terms'],
        'fin_tenancies' => [],
    ];

    /** কে চেয়েছেন, কে সই দিয়েছেন — মানুষের সারি গেলেও থাকে */
    private const WHO_DID_IT = [
        'approvals' => 'requested_by', 'approval_decisions' => 'user_id', 'sys_setting_changes' => 'requested_by',
        'sup_bank_details' => 'requested_by', 'hr_bank_unpaid_lines' => 'requested_by', 'hr_final_settlements' => 'requested_by',
        'hr_payment_changes' => 'requested_by',
    ];

    public function test_only_settings_go_with_a_master_row(): void
    {
        $taken = [];
        $seen = 0;

        foreach ($this->keys() as [$table, $key]) {
            $allowed = self::SETTINGS_ONLY[$key['foreign_table']] ?? null;

            if ($allowed === null) {
                continue;
            }

            $seen++;

            if ($key['on_delete'] === 'cascade' && ! in_array($table, $allowed, true)) {
                $taken[] = $key['foreign_table'].' → '.$table.'.'.$key['columns'][0];
            }
        }

        $this->assertGreaterThan(60, $seen, 'মাত্র '.$seen.'টা key চোখে পড়ল — খোঁজাটা ভেঙেছে কি না দেখুন।');
        $this->assertSame([], $taken, "⛔ মূল সারি মুছলে এগুলো নীরবে চলে যাবে — [[SafeForeignKeys::lock()]] দিয়ে আটকান:\n  ".implode("\n  ", $taken));
    }

    public function test_who_asked_and_who_signed_outlive_the_person(): void
    {
        foreach (self::WHO_DID_IT as $table => $column) {
            $rules = array_column(array_filter(Schema::getForeignKeys($table), fn (array $k): bool => $k['columns'] === [$column]), 'on_delete');
            $this->assertCount(1, $rules, "⛔ {$table}.{$column}-এ ঠিক একটা key নেই।");
            $this->assertNotContains('cascade', $rules, "⛔ {$table}.{$column}: মানুষের সারি মুছলে প্রমাণটা চলে যাবে।");
        }
    }

    public function test_a_year_with_a_ledger_cannot_be_deleted(): void
    {
        $this->seed(DemoSeeder::class);
        $year = (int) DB::table('ledger_entries')->value('financial_year_id');
        $this->assertGreaterThan(0, $year, 'দৃশ্যটাই বানানো যায়নি — ডেমোর খতিয়ান খালি।');
        $rows = DB::table('ledger_entries')->count();

        try {
            FinancialYear::query()->withoutGlobalScopes()->whereKey($year)->delete();
            $this->fail('⛔ খতিয়ানসহ অর্থবছরটা মুছে গেল।');
        } catch (QueryException $e) {
            $this->assertSame(1451, (int) ($e->errorInfo[1] ?? 0));
        }

        $this->assertSame($rows, DB::table('ledger_entries')->count());
    }

    /** ⓘ মাঝপথে থামা মাইগ্রেশন: key খোলা হয়েছে, নতুনটা বসেনি — আবার চালালে বসে; আর দুইবার চালালে একটাই থাকে */
    public function test_a_lock_that_stopped_halfway_finishes_when_run_again(): void
    {
        $links = [['zz_lock_child', 'parent_id', 'zz_lock_parent']];
        Schema::dropIfExists('zz_lock_child');
        Schema::dropIfExists('zz_lock_parent');

        try {
            Schema::create('zz_lock_parent', fn ($t) => $t->id());
            Schema::create('zz_lock_child', function ($t): void {
                $t->id();
                $t->foreignId('parent_id')->constrained('zz_lock_parent', indexName: 'zz_an_old_name')->cascadeOnDelete();
            });

            SafeForeignKeys::lock($links);
            $this->assertSame(['restrict'], $this->rules());
            Schema::table('zz_lock_child', fn ($t) => $t->dropForeign(['parent_id']));
            SafeForeignKeys::lock($links);
            SafeForeignKeys::lock($links);
            $this->assertSame(['restrict'], $this->rules());
            SafeForeignKeys::unlock($links);
            $this->assertSame(['cascade'], $this->rules());
        } finally {
            Schema::dropIfExists('zz_lock_child');
            Schema::dropIfExists('zz_lock_parent');
        }
    }

    /** @return list<string> */
    private function rules(): array
    {
        return array_column(Schema::getForeignKeys('zz_lock_child'), 'on_delete');
    }

    /** @return iterable<array{0: string, 1: array<string, mixed>}> */
    private function keys(): iterable
    {
        foreach (Schema::getTableListing(schema: DB::getDatabaseName(), schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                yield [$table, $key];
            }
        }
    }
}
