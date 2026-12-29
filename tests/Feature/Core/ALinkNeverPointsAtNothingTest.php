<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ⭐ একই মডিউলের উল্লেখ ডাটাবেস নিজেই পাহারা দেয়, আর key বসাতে গিয়ে কোনো সারি বদলায় বা মোছে না ([[SafeForeignKeys]])।
 */
final class ALinkNeverPointsAtNothingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migrations_left_real_keys_behind(): void
    {
        foreach (['svc_job_helpers' => 'job_card_id', 'svc_job_cards' => 'commission_payout_id', 'bw_tips' => 'appointment_id',
            'bw_services' => 'consent_form_id', 'crm_activities' => 'followup_run_id'] as $table => $column) {
            $this->assertContains([$column], array_column(Schema::getForeignKeys($table), 'columns'), "⛔ {$table}.{$column}-এ foreign key নেই।");
        }
    }

    public function test_a_table_with_lost_rows_is_left_alone_and_a_clean_one_is_guarded(): void
    {
        // ⓘ অস্থায়ী টেবিলে foreign key চলে না, তাই আসল টেবিল; CREATE লেনদেন ভাঙে বলে শেষে হাতে মোছা
        $links = [['zz_link_child', 'parent_id', 'zz_link_parent']];
        Schema::dropIfExists('zz_link_child');
        Schema::dropIfExists('zz_link_parent');

        try {
            Schema::create('zz_link_parent', fn (Blueprint $t) => $t->id());
            Schema::create('zz_link_child', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('parent_id')->nullable();
            });
            DB::table('zz_link_parent')->insert(['id' => 1]);
            DB::table('zz_link_child')->insert([['id' => 1, 'parent_id' => 1], ['id' => 2, 'parent_id' => 99], ['id' => 3, 'parent_id' => null]]);

            SafeForeignKeys::add($links);
            $this->assertSame([], Schema::getForeignKeys('zz_link_child'), '⛔ মালিকহীন সারি থাকতেও key বসানোর চেষ্টা।');
            $this->assertSame(3, DB::table('zz_link_child')->count(), '⛔ key বসাতে গিয়ে সারি মুছেছে।');

            DB::table('zz_link_child')->where('id', 2)->delete();
            SafeForeignKeys::add($links);
            SafeForeignKeys::add($links);
            $this->assertCount(1, Schema::getForeignKeys('zz_link_child'));

            try {
                DB::table('zz_link_child')->insert(['id' => 4, 'parent_id' => 99]);
                $this->fail('⛔ নেই এমন মূল সারিতে ইঙ্গিত বসে গেছে।');
            } catch (QueryException) {
                $this->assertSame(2, DB::table('zz_link_child')->count());
            }

            SafeForeignKeys::drop($links);
            $this->assertSame([], Schema::getForeignKeys('zz_link_child'));
        } finally {
            Schema::dropIfExists('zz_link_child');
            Schema::dropIfExists('zz_link_parent');
        }
    }
}
