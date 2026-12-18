<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\SocialPost;
use App\Modules\Crm\Services\SocialPosts;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ⭐ সোশ্যাল পোস্ট — LinkedIn, X, Google Business (CRM ফাঁক-তালিকা, ১৯ ডিসেম্বর ২০২৬).
 *
 * - একই খাতা, সই আর ঘড়ি; প্রতিটা মাধ্যমের নিজের জোড়া, টোকেন কেবল Authorization হেডারে।
 * - পোস্ট যায় কেবল তার নিজের মাধ্যমে, আর সেই মাধ্যম জোড়া-যাচাই হলে তবেই।
 * - X-এ ২৮০-র বেশি নয় (লিংক ২৩ ধরে); X-এর যাচাই হ্যান্ডেল না মিললে "জোড়া নেই"।
 */
final class ASocialPostGoesToEachNetworkTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'li-x-g-secret-token-456';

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

    private function draftPost(string $network, string $message = 'Eid offer', ?string $link = 'https://example.com/eid'): SocialPost
    {
        $posts = app(SocialPosts::class);

        return $posts->submit($posts->create($this->company->id, $this->branchId,
            ['network' => $network, 'message' => $message, 'link' => $link], $this->owner->id), $this->owner->id)->fresh();
    }

    private function sentWithTokenOnlyInHeader(string $host): void
    {
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), $host)
            && ! str_contains($r->url(), self::TOKEN) && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN));
    }

    public function test_linkedin_posts_as_the_company_page_and_keeps_its_urn(): void
    {
        Http::fake([
            'api.linkedin.com/rest/organizations/*' => Http::response(['id' => 765432, 'localizedName' => 'Depot Ltd']),
            'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:7001']),
        ]);
        $posts = app(SocialPosts::class);
        $posts->saveSettings($this->company->id, true, '765432', self::TOKEN, 'linkedin');
        $this->assertTrue($posts->check($this->company->id, null, 'linkedin'));
        $this->assertFalse($posts->ready($this->company->id), 'Facebook is still not joined');

        $fb = $this->draftPost('facebook');
        $li = $this->draftPost('linkedin');
        $this->assertSame(1, $posts->publishDue($this->company->id));

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/rest/posts') && $r->method() === 'POST'
            && $r['author'] === 'urn:li:organization:765432' && str_contains((string) $r['commentary'], 'https://example.com/eid')
            && $r->hasHeader('LinkedIn-Version'));
        $this->sentWithTokenOnlyInHeader('api.linkedin.com');
        $this->assertSame(['published', 'urn:li:share:7001'], [$li->fresh()->status, $li->fresh()->external_id]);
        $this->assertSame('approved', $fb->fresh()->status, 'a post waits for its own network');
        $this->assertSame('https://www.linkedin.com/feed/update/urn%3Ali%3Ashare%3A7001', SocialPosts::url($li->fresh()));
    }

    public function test_x_checks_the_handle_keeps_to_280_and_posts_the_text(): void
    {
        Http::fake([
            'api.x.com/2/users/me' => Http::sequence()
                ->push(['data' => ['id' => '1', 'username' => 'someone_else']])
                ->push(['data' => ['id' => '2', 'username' => 'DepotBD']]),
            'api.x.com/2/tweets' => Http::response(['data' => ['id' => '18001', 'text' => 'x']], 201),
        ]);
        $posts = app(SocialPosts::class);
        $posts->saveSettings($this->company->id, true, 'depotbd', self::TOKEN, 'x');
        $this->assertFalse($posts->check($this->company->id, null, 'x'), 'another account answered');
        $this->assertTrue($posts->check($this->company->id, null, 'x'));

        try {
            $posts->create($this->company->id, $this->branchId, ['network' => 'x', 'message' => str_repeat('a', 260), 'link' => 'https://example.com/eid'], $this->owner->id);
            $this->fail('260 letters and a link are more than 280');
        } catch (InvalidArgumentException) {
        }

        $post = $this->draftPost('x');
        $this->assertSame(1, $posts->publishDue($this->company->id));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/2/tweets') && $r['text'] === 'Eid offer https://example.com/eid');
        $this->sentWithTokenOnlyInHeader('api.x.com');
        $this->assertSame('18001', $post->fresh()->external_id);
        $this->assertSame('https://x.com/i/web/status/18001', SocialPosts::url($post->fresh()));
    }

    public function test_google_business_posts_on_the_location_with_a_learn_more_button(): void
    {
        $location = 'accounts/111/locations/222';
        Http::fake([
            'mybusiness.googleapis.com/v4/'.$location.'/localPosts?*' => Http::response(['localPosts' => []]),
            'mybusiness.googleapis.com/v4/'.$location.'/localPosts' => Http::response(['name' => $location.'/localPosts/333']),
        ]);
        $posts = app(SocialPosts::class);

        try {
            $posts->saveSettings($this->company->id, true, '222', self::TOKEN, 'google_business');
            $this->fail('a bare number is not a location');
        } catch (InvalidArgumentException) {
        }
        $posts->saveSettings($this->company->id, true, $location, self::TOKEN, 'google_business');
        $this->assertTrue($posts->check($this->company->id, null, 'google_business'));

        $post = $this->draftPost('google_business');
        $this->assertSame(1, $posts->publishDue($this->company->id));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), $location.'/localPosts')
            && $r['summary'] === 'Eid offer' && data_get($r->data(), 'callToAction.url') === 'https://example.com/eid');
        $this->sentWithTokenOnlyInHeader('mybusiness.googleapis.com');
        $this->assertSame($location.'/localPosts/333', $post->fresh()->external_id);
        $this->assertNull(SocialPosts::url($post->fresh()));
    }

    public function test_the_page_picks_a_network_and_an_unknown_one_is_refused(): void
    {
        $this->get(route('crm.social.index', ['network' => 'linkedin']))->assertOk()
            ->assertSee(__('crm::social.conn_title_on', ['network' => __('crm::social.networks.linkedin')]));
        $this->post(route('crm.social.store'), ['network' => 'myspace', 'message' => 'Hi'])->assertSessionHasErrors('network');
        $this->post(route('crm.social.connect'), ['network' => 'x', 'enabled' => 1, 'page_id' => 'DepotBD', 'token' => self::TOKEN])->assertRedirect();
        $this->assertSame('DepotBD', app(SocialPosts::class)->settings($this->company->id, 'x')->secret('page_id'));
        $this->get(route('crm.social.index', ['network' => 'x']))->assertOk()->assertDontSee(self::TOKEN);
    }
}
