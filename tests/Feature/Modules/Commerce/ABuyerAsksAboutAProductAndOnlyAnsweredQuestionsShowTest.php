<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\Question;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\Questions;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ E8 (8 Jan 2028) — পণ্যের প্রশ্নোত্তর:
 *    লগইন ছাড়া প্রশ্ন নয় (403); প্রশ্ন অপেক্ষায় বসে, কেবল প্রশ্নকারী নিজে দেখেন; কর্মী উত্তর দিলে পণ্যের পাতায় সবাই দেখেন
 *    (নাম প্রথম নাম + আদ্যক্ষর, ফোন নয়); লুকানো দেখায় না; অপেক্ষায় সর্বোচ্চ ৫টা; অন্য শাখার দোকানের প্রশ্নে কর্মীর হাত নেই (404)।
 */
final class ABuyerAsksAboutAProductAndOnlyAnsweredQuestionsShowTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $buyer;

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBQ', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBQ', 'name_en' => 'Web Questions', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->buyer = $this->branchCustomers((int) $branch->id, 1)[0];
        $this->buyer->forceFill(['phone' => '01719800001', 'name_en' => 'Rahima Sultana Khan'])->save();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $this->actingAs($this->owner)->put(route('commerce.listing.page.update', $this->tea), [
            'slug' => 'premium-tea', 'title_en' => 'Premium Tea', 'description_en' => 'Leaf from Sylhet',
        ])->assertSessionHasNoErrors();
        auth()->logout();
    }

    public function test_a_question_waits_for_the_shop_and_only_its_answer_shows_to_everyone(): void
    {
        $page = route('commerce.storefront.product', [$this->shop->public_id, 'premium-tea']);
        $ask = route('commerce.account.ask', [$this->shop->public_id, $this->tea->id]);

        // ⛔ লগইন ছাড়া নয়
        $this->post($ask, ['question' => 'Is this tea from the new harvest?'])->assertForbidden();
        $this->get($page)->assertOk()->assertSee(__('commerce::question.login'));

        $this->logIn();
        $this->post($ask, ['question' => 'Hi'])->assertSessionHasErrors('question');
        $this->post($ask, ['question' => 'Is this tea from the new harvest?'])->assertSessionHasNoErrors();
        $question = Question::query()->sole();
        $this->assertSame(Question::PENDING, $question->status);

        // ⓘ প্রশ্নকারী নিজে অপেক্ষার প্রশ্ন দেখেন; অন্যরা নয়
        $this->get($page)->assertOk()->assertSee('Is this tea from the new harvest?')->assertSee(__('commerce::question.waiting'));
        $this->post(route('commerce.account.logout', $this->shop->public_id));
        $this->flushSession();
        $this->get($page)->assertOk()->assertDontSee('Is this tea from the new harvest?');

        // ⓘ কর্মীর উত্তর — তারপর সবাই দেখেন, নাম ছোট করে, ফোন নয়
        $this->actingAs($this->owner)->get(route('commerce.question.index'))->assertOk()->assertSee('Is this tea from the new harvest?');
        $this->post(route('commerce.question.decide', $question), ['act' => 'answer', 'answer' => ''])->assertSessionHasErrors('answer');
        $this->post(route('commerce.question.decide', $question), ['act' => 'answer', 'answer' => 'Yes, picked this spring.'])->assertSessionHasNoErrors();
        // ⓘ প্রথম উত্তরে প্রশ্নকারীকে একটা SMS, পণ্যের পাতার লিংক সহ; উত্তর বদলালে আবার নয়
        $sms = SmsOutbox::query()->where('source', 'commerce_question');
        $this->assertSame(1, (clone $sms)->count());
        $this->assertSame('01719800001', (string) (clone $sms)->value('phone'));
        $this->assertStringContainsString('/p/premium-tea', (string) (clone $sms)->value('body'));
        $this->post(route('commerce.question.decide', $question), ['act' => 'answer', 'answer' => 'Yes, picked this spring.'])->assertSessionHasNoErrors();
        $this->assertSame(1, (clone $sms)->count());
        auth()->logout();

        $this->get($page)->assertOk()->assertSee('Is this tea from the new harvest?')->assertSee('Yes, picked this spring.')
            ->assertSee('Rahima K.')->assertDontSee('Sultana')->assertDontSee('01719800001');

        // ⓘ লুকালে আর দেখায় না
        $this->actingAs($this->owner)->post(route('commerce.question.decide', $question), ['act' => 'hide'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get($page)->assertOk()->assertDontSee('Yes, picked this spring.');
    }

    public function test_at_most_five_wait_and_an_unlisted_product_takes_no_question(): void
    {
        $questions = app(Questions::class);

        for ($i = 1; $i <= Questions::MAX_OPEN; $i++) {
            $questions->ask($this->shop, $this->buyer, (int) $this->tea->id, 'Question number '.$i);
        }

        $this->assertFalse($this->accepted(fn () => $questions->ask($this->shop, $this->buyer, (int) $this->tea->id, 'One question too many')), '⛔ ৫টার বেশি অপেক্ষায় নয়');
        $this->assertSame(Questions::MAX_OPEN, Question::query()->count());

        $other = Product::query()->whereKeyNot($this->tea->id)->orderBy('id')->firstOrFail();
        $this->assertFalse($this->accepted(fn () => $questions->ask($this->shop, $this->buyer, (int) $other->id, 'Is this one on sale?')), '⛔ দোকানে না-তোলা পণ্যে প্রশ্ন নয়');
    }

    public function test_staff_of_another_branch_cannot_answer_or_see_it(): void
    {
        $question = app(Questions::class)->ask($this->shop, $this->buyer, (int) $this->tea->id, 'Does it come in a tin?');
        $ntk = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'NTK')->firstOrFail();

        $this->actingAs($this->owner)->post(route('branch.switch'), ['branch_id' => (string) $ntk->id])->assertRedirect();
        $this->owner = $this->owner->fresh();
        CompanyContext::set($this->company->id, $this->owner->current_branch_id);
        app(DataScope::class)->forget();
        $this->app->forgetScopedInstances();
        $this->actingAs($this->owner);

        $this->get(route('commerce.question.index'))->assertOk()->assertDontSee('Does it come in a tin?');
        $this->post(route('commerce.question.decide', $question), ['act' => 'answer', 'answer' => 'Yes'])->assertNotFound();
        $this->assertSame(Question::PENDING, $question->fresh()->status);
    }

    private function accepted(callable $ask): bool
    {
        try {
            $ask();

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    private function logIn(): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719800001'])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719800001', 'code' => $m[1]])->assertRedirect();
    }
}
