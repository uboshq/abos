<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Models\User;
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

    public function test_a_saved_form_says_done_with_where_it_went(): void
    {
        $user = User::factory()->create();
        DB::table('submitted_forms')->insert(['token' => self::T, 'user_id' => $user->id, 'route' => 'x', 'result_url' => 'https://x.test/accounts/vouchers/5', 'completed_at' => now(), 'created_at' => now()]);

        $this->actingAs($user)->getJson(route('form_draft.state', self::T))->assertOk()->assertExactJson(['state' => 'done', 'path' => '/accounts/vouchers/5']);
    }

    public function test_a_save_that_broke_says_open_and_one_never_received_says_none(): void
    {
        $user = User::factory()->create();
        DB::table('submitted_forms')->insert(['token' => self::T, 'user_id' => $user->id, 'route' => 'x', 'created_at' => now()]);

        $this->actingAs($user)->getJson(route('form_draft.state', self::T))->assertOk()->assertExactJson(['state' => 'open']);
        $this->actingAs($user)->getJson(route('form_draft.state', '01a2b3c4-0000-7000-8000-000000000002'))->assertOk()->assertExactJson(['state' => 'none']);
    }

    public function test_someone_elses_form_tells_nothing(): void
    {
        $owner = User::factory()->create();
        DB::table('submitted_forms')->insert(['token' => self::T, 'user_id' => $owner->id, 'route' => 'x', 'result_url' => 'https://x.test/secret/9', 'completed_at' => now(), 'created_at' => now()]);

        $this->actingAs(User::factory()->create())->getJson(route('form_draft.state', self::T))->assertOk()->assertExactJson(['state' => 'none']);
    }

    public function test_a_guest_cannot_ask(): void
    {
        $this->getJson(route('form_draft.state', self::T))->assertUnauthorized();
    }
}
