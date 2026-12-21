<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ খসড়া জিজ্ঞেস করে "এই ফর্ম জমা হয়েছিল?" — জমা হলে খসড়া মোছে (দুবার যায় না), ভাঙলে ফেরত আনতে দেয়
 * (গভীর অডিট, ২১ ডিসেম্বর ২০২৬; [[FormDraftController]], [[form-draft.js]])।
 */
class ADraftAsksWhetherItsFormWasSavedTest extends TestCase
{
    use RefreshDatabase;

    private const T = '01a2b3c4-0000-7000-8000-000000000001';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_a_saved_form_says_done_with_where_it_went(): void
    {
        DB::table('submitted_forms')->insert(['token' => self::T, 'user_id' => $this->owner->id, 'route' => 'x', 'result_url' => 'https://x.test/accounts/vouchers/5', 'completed_at' => now(), 'created_at' => now()]);

        $this->actingAs($this->owner)->getJson(route('form_draft.state', self::T))->assertOk()->assertExactJson(['state' => 'done', 'path' => '/accounts/vouchers/5']);
    }

    public function test_a_save_that_broke_says_open_and_one_never_received_says_none(): void
    {
        DB::table('submitted_forms')->insert(['token' => self::T, 'user_id' => $this->owner->id, 'route' => 'x', 'created_at' => now()]);

        $this->actingAs($this->owner)->getJson(route('form_draft.state', self::T))->assertOk()->assertExactJson(['state' => 'open']);
        $this->actingAs($this->owner)->getJson(route('form_draft.state', '01a2b3c4-0000-7000-8000-000000000002'))->assertOk()->assertExactJson(['state' => 'none']);
    }

    public function test_someone_elses_form_tells_nothing(): void
    {
        $someoneElse = User::factory()->create();
        DB::table('submitted_forms')->insert(['token' => self::T, 'user_id' => $someoneElse->id, 'route' => 'x', 'result_url' => 'https://x.test/secret/9', 'completed_at' => now(), 'created_at' => now()]);

        $this->actingAs($this->owner)->getJson(route('form_draft.state', self::T))->assertOk()->assertExactJson(['state' => 'none']);
    }

    public function test_a_guest_cannot_ask(): void
    {
        // ⓘ অতিথি লগইনে ফেরে — উত্তর কোনো অবস্থাতেই নয়
        $this->assertContains($this->getJson(route('form_draft.state', self::T))->status(), [302, 401]);
    }
}
