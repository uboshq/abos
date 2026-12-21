<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\TrackedEmail;
use App\Modules\Crm\Services\CustomerTimeline;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪৮ — গ্রাহকের টাইমলাইনে ফোন, করণীয়, ডিল আর পাঠানো মেইলও; ধরন আর তারিখে ছাঁকা; পাতায় পাতায়
 * ([[CustomerTimeline]], [[CustomerTimelineController]])।
 */
final class ACustomerPageTellsEverythingInOneTimelineTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private User $boss;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->homeTheDemoCustomers($this->company->id, (int) $this->company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);
        $this->customer = Customer::query()->where('branch_id', $this->company->defaultBranch()->id)->firstOrFail();

        Activity::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->customer->branch_id, 'kind' => 'call',
            'subject' => 'Asked about the price', 'status' => 'done', 'due_at' => now(), 'done_at' => now(), 'owner_user_id' => $this->boss->id,
            'customer_id' => $this->customer->id, 'created_by' => $this->boss->id]);
        Activity::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->customer->branch_id, 'kind' => 'todo',
            'subject' => 'Send the brochure', 'status' => 'open', 'due_at' => now()->addDay(), 'owner_user_id' => $this->boss->id,
            'customer_id' => $this->customer->id, 'created_by' => $this->boss->id]);
        TrackedEmail::query()->create(['company_id' => $this->company->id, 'user_id' => $this->boss->id, 'customer_id' => $this->customer->id,
            'to_email' => 'buyer@example.com', 'subject' => 'Your price list', 'body' => 'Hi', 'track_token' => Str::random(40), 'sent_at' => now()]);
    }

    public function test_calls_tasks_and_sent_mail_are_on_the_timeline(): void
    {
        $kinds = app(CustomerTimeline::class)->for($this->customer)->pluck('kind')->all();
        $this->assertContains('call', $kinds);
        $this->assertContains('task', $kinds);
        $this->assertContains('mail', $kinds);
    }

    public function test_the_page_filters_by_kind_and_pages(): void
    {
        $this->get(route('crm.timeline.show', $this->customer->id))->assertOk()
            ->assertSee('data-timeline-filter', false)->assertSee('Asked about the price')->assertSee('Your price list');

        $this->get(route('crm.timeline.show', ['customer' => $this->customer->id, 'kinds' => ['call']]))->assertOk()
            ->assertSee('Asked about the price')->assertDontSee('Your price list')->assertDontSee('Send the brochure');

        $this->get(route('crm.timeline.show', ['customer' => $this->customer->id, 'kinds' => ['call'], 'from' => now()->addDays(5)->toDateString()]))
            ->assertOk()->assertDontSee('Asked about the price');

        $this->get(route('customer.show', $this->customer->id))->assertOk()->assertSee('data-timeline-all', false);
    }

    public function test_a_customer_of_another_branch_is_not_found_behind_the_wall(): void
    {
        // ⓘ ডেমোর গ্রাহক সবাই মূল শাখায় বসানো (setUp) — অন্য শাখার গ্রাহক এখানে বানানো (crmr4)
        $away = \App\Models\Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('id', '!=', $this->customer->branch_id)->value('id')
            ?? \App\Models\Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-TL', 'name_en' => 'Timeline away', 'name_bn' => 'দূরের শাখা', 'type' => 'branch'])->id;
        $other = $this->branchCustomers((int) $away, 1)[0];
        $seller = User::query()->where('email', 'sales@abos.test')->firstOrFail();
        // ⓘ বিক্রয়কর্মী মূল শাখার দেয়ালে (DemoSeeder) — অন্য শাখার গ্রাহক: চাবি থাকলে ৪০৪, না থাকলে ৪০৩; কোনোভাবেই পাতা নয়
        $status = $this->actingAs($seller)->get(route('crm.timeline.show', $other->id))->status();
        $this->assertContains($status, [403, 404]);
    }
}
