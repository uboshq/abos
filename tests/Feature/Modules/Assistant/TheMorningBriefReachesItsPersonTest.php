<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Assistant;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Assistant\Watch\Watch;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * ⛔ সকালের খবর কারও কাছেই যেত না (১৮ ডিসেম্বর ২০২৬): [[CopilotMorning]] প্রাপকের হয়ে পড়ে (Auth::setUser), তাই কর্তা = প্রাপক, আর
 *   NotificationService::deliver() "নিজের কাজের খবর নিজের কাছে নয়" বলে চুপচাপ ফেলে দিত। এখন evenToSelf — খবরটা পৌঁছায়, দিনে একবার।
 */
final class TheMorningBriefReachesItsPersonTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_morning_brief_lands_in_the_recipients_bell_once_a_day(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        Cache::flush();
        Auth::forgetUser(); // ⓘ ক্রনের মতো — কেউ লগইন নেই

        // ⓘ নজরের উৎসগুলো ডেমো খাতায় কী পায় তা এই পরীক্ষার বিষয় নয় — একটা নিশ্চিত খোঁজ দিয়ে কেবল পৌঁছানো দেখা
        $this->app->instance(Watch::class, new class
        {
            /** @return list<array{severity: string, title: string, count: int}> */
            public function for(User $user): array
            {
                return [['severity' => 'urgent', 'title' => 'Test finding', 'count' => 3]];
            }
        });

        $this->artisan('abos:copilot-morning')->assertSuccessful();
        $this->assertTrue(Notification::query()->where('type', 'assistant.brief')->where('user_id', $owner->id)->exists(),
            '⛔ সকালের খবর প্রাপকের ঘণ্টায় পৌঁছাল না — কর্তা = প্রাপক বলে আটকে গেল।');

        $this->artisan('abos:copilot-morning')->assertSuccessful();
        $this->assertSame(1, Notification::query()->where('type', 'assistant.brief')->where('user_id', $owner->id)->count(), '⛔ একই দিনে দুবার।');
    }
}
