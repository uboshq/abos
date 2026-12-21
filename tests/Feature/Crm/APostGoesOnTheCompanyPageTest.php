<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\SocialPost;
use App\Modules\Crm\Services\SocialPosts;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ⭐ ফেসবুক পেজের পোস্ট (CRM ফাঁক-তালিকা, ১৮ ডিসেম্বর ২০২৬).
 *
 * - টোকেন কেবল Authorization হেডারে — ঠিকানায়, পর্দায় বা ভুলের লেখায় নয়; ফাঁকা রাখলে আগেরটাই থাকে।
 * - সই বন্ধ থাকলে জমাই অনুমোদন; ঘড়ি সময় এলে একবারই পোস্ট করে, পেজের পোস্ট-আইডি রাখে।
 * - পেজ জোড়া বা যাচাই না থাকলে কিছুই যায় না; ভবিষ্যতের সময় এলে তবেই।
 * - Meta-র ভুলে তিনবার, তারপর "যায়নি"; আবার চেষ্টা সারিতে ফেরায়।
 */
final class APostGoesOnTheCompanyPageTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'EAAG-secret-page-token-123';

    private Company $company;

    private int $branchId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function connect(): void
    {
        Http::fake(['graph.facebook.com/*/1234567890?*' => Http::response(['id' => '1234567890', 'name' => 'Depot Page'])]);
        app(SocialPosts::class)->saveSettings($this->company->id, true, '1234567890', self::TOKEN);
        $this->assertTrue(app(SocialPosts::class)->check($this->company->id));
    }

    private function approvedPost(array $data = []): SocialPost
    {
        $posts = app(SocialPosts::class);
        $post = $posts->create($this->company->id, $this->branchId, $data + ['message' => 'Winter offer is here', 'link' => 'https://example.com/winter'], $this->owner->id);

        return $posts->submit($post, $this->owner->id)->fresh();
    }

    public function test_the_token_rides_only_in_the_header_and_never_comes_back_to_the_screen(): void
    {
        $this->connect();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/1234567890')
            && ! str_contains($r->url(), self::TOKEN)
            && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN));

        $this->assertTrue(app(SocialPosts::class)->ready($this->company->id));
        $this->get(route('crm.social.index'))->assertOk()->assertSee('Depot Page')->assertDontSee(self::TOKEN);

        /* ফাঁকা টোকেন — আগেরটাই থাকে, আর যাচাই বদলায় না */
        $this->post(route('crm.social.connect'), ['enabled' => 1, 'page_id' => '1234567890', 'token' => ''])->assertRedirect();
        $this->assertSame(self::TOKEN, app(SocialPosts::class)->settings($this->company->id)->secret('token'));
        $this->assertTrue(app(SocialPosts::class)->ready($this->company->id));

        /* পেজ বদলালে আবার যাচাই লাগে */
        $this->post(route('crm.social.connect'), ['enabled' => 1, 'page_id' => '999999999'])->assertRedirect();
        $this->assertFalse(app(SocialPosts::class)->ready($this->company->id));
        $this->post(route('crm.social.connect'), ['enabled' => 1, 'page_id' => 'abc'])->assertSessionHasErrors('page_id');
    }

    public function test_an_approved_post_goes_on_the_page_once_on_time(): void
    {
        $this->connect();
        $post = $this->approvedPost();
        $this->assertSame('approved', $post->status);

        Http::fake(['graph.facebook.com/*/1234567890/feed' => Http::response(['id' => '1234567890_555'])]);
        $this->assertSame(1, app(SocialPosts::class)->publishDue($this->company->id));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/1234567890/feed') && $r->method() === 'POST'
            && $r['message'] === 'Winter offer is here' && $r['link'] === 'https://example.com/winter'
            && ! str_contains($r->url(), self::TOKEN));

        $post->refresh();
        $this->assertSame('published', $post->status);
        $this->assertSame('1234567890_555', $post->external_id);
        $this->assertNotNull($post->published_at);

        /* একবারই */
        $this->assertSame(0, app(SocialPosts::class)->publishDue($this->company->id));
        // ⓘ দ্বিতীয় Http::fake() আগের যাচাইয়ের ডাকটা খাতা থেকে মুছে দেয় (Laravel 12: recorded = []) — তাই গোনা কেবল feed-এর: একটাই
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/1234567890/feed'));
    }

    public function test_nothing_leaves_without_a_checked_page_or_before_its_time(): void
    {
        Http::fake(['graph.facebook.com/*/feed' => Http::response(['id' => '1234567890_9'])]);
        $post = $this->approvedPost();
        $this->assertSame(0, app(SocialPosts::class)->publishDue($this->company->id));
        Http::assertNothingSent();
        $this->assertSame('approved', $post->fresh()->status);

        $this->connect();
        $later = $this->approvedPost(['publish_at' => '2030-01-01 10:00:00']);
        $post->forceFill(['status' => 'cancelled'])->save();
        $this->assertSame(0, app(SocialPosts::class)->publishDue($this->company->id, CarbonImmutable::parse('2029-12-31 10:00:00')));
        $this->assertSame(1, app(SocialPosts::class)->publishDue($this->company->id, CarbonImmutable::parse('2030-01-01 10:05:00')));
        $this->assertSame('published', $later->fresh()->status);
    }

    public function test_a_meta_error_is_tried_three_times_then_failed_and_can_be_tried_again(): void
    {
        $this->connect();
        $post = $this->approvedPost();
        Http::fake(['graph.facebook.com/*/feed' => Http::response(['error' => ['message' => 'Invalid token '.self::TOKEN]], 400)]);

        foreach (range(1, SocialPosts::MAX_TRIES) as $_) {
            $this->assertSame(0, app(SocialPosts::class)->publishDue($this->company->id));
        }

        $post->refresh();
        $this->assertSame('failed', $post->status);
        $this->assertStringContainsString('Invalid token', (string) $post->error);
        $this->assertStringNotContainsString(self::TOKEN, (string) $post->error);
        $this->get(route('crm.social.index'))->assertOk()->assertDontSee(self::TOKEN);

        $this->post(route('crm.social.retry', $post->id))->assertRedirect();
        $this->assertSame('approved', $post->fresh()->status);
        $this->assertSame(0, (int) $post->fresh()->tries);
    }

    public function test_the_screen_writes_a_draft_and_sends_it_and_a_bad_link_is_refused(): void
    {
        $this->post(route('crm.social.store'), ['message' => 'Hello', 'link' => 'javascript:alert(1)', 'send' => 1])->assertSessionHasErrors('link');
        $this->post(route('crm.social.store'), ['message' => 'Hello page', 'send' => 0])->assertRedirect();
        $post = SocialPost::query()->latest('id')->firstOrFail();
        $this->assertSame('draft', $post->status);

        $this->post(route('crm.social.submit', $post->id))->assertRedirect();
        $this->assertSame('approved', $post->fresh()->status);
        $this->post(route('crm.social.cancel', $post->id))->assertRedirect();
        $this->assertSame('cancelled', $post->fresh()->status);
        $this->post(route('crm.social.cancel', $post->id))->assertSessionHasErrors('post');
    }
}
