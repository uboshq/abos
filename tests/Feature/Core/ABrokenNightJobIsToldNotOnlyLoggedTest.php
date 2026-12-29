<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Platform\PlatformRole;
use App\Core\Services\TellWhoRunsTheServer;
use App\Models\Notification;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use RuntimeException;
use Tests\TestCase;

/**
 * ⛔ Managio-র রাতের ব্যাকআপ আট দিন ব্যর্থ হয়েছে (১৩–২০ ডিসেম্বর ২০২৬), কথাটা কেবল সার্ভারের লগে ছিল — অডিট ২৭ সেপ্টেম্বর ক §১.১০।
 */
final class ABrokenNightJobIsToldNotOnlyLoggedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['abos.platform.enabled' => false]);
    }

    public function test_the_owner_of_every_company_hears_once_a_day_per_job(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $this->break('abos:backup-fresh');
        $this->break('abos:backup-fresh');

        $this->assertSame([$owner->id], $this->news()->pluck('user_id')->unique()->values()->all(), 'মালিক খবর পাননি, বা অন্য কেউ পেয়েছেন।');
        $this->assertCount(1, $this->news(), 'একই কাজের খবর দিনে একবারের বেশি।');
        $this->assertStringContainsString('abos:backup-fresh', (string) $this->news()[0]->title);

        $this->break('abos:money-due');
        $this->assertCount(2, $this->news(), 'অন্য কাজ ভাঙলেও খবর নেই।');

        $this->travel(1)->days();
        $this->break('abos:backup-fresh');
        $this->assertCount(3, $this->news(), 'পরদিনও ভাঙা, অথচ চুপ।');
    }

    /** ⛔ ভাড়ার দোকানের মালিক নন, প্ল্যাটফর্ম অ্যাডমিন */
    public function test_on_the_rental_platform_only_its_admin_hears(): void
    {
        config(['abos.platform.enabled' => true]);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $admin = User::factory()->create(['current_company_id' => $owner->current_company_id]);
        $admin->companies()->attach($owner->current_company_id, ['is_active' => true]);
        $admin->forceFill(['platform_role' => PlatformRole::ADMIN])->save();

        $this->break('abos:backup-fresh');

        $this->assertSame([$admin->id], $this->news()->pluck('user_id')->all());
    }

    /** ⓘ খাতা-যাচাই নিজে বলে, কোম্পানি ধরে — এখানে আবার বললে এক ভুলের দুই চিঠি */
    public function test_the_books_check_is_not_told_twice(): void
    {
        $this->break('abos:books-check');

        $this->assertCount(0, $this->news());
    }

    private function break(string $command): void
    {
        event(new ScheduledTaskFailed(app(Schedule::class)->command($command), new RuntimeException('exit 1')));
    }

    /** @return Collection<int, Notification> */
    private function news(): Collection
    {
        return Notification::query()->withoutGlobalScopes()->where('type', TellWhoRunsTheServer::TYPE)->orderBy('id')->get();
    }
}
