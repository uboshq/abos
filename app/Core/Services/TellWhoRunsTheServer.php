<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Platform\PlatformRole;
use App\Core\Security\WholeDatabaseAccess;
use App\Core\Support\CompanyContext;
use App\Models\User;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Support\Collection;
use Throwable;

/**
 * ⛔ সার্ভারের নিজের কোনো নির্ধারিত কাজ ভাঙলে দায়িত্বের মানুষটা জানেন — ঘণ্টায় আর চিঠিতে (অডিট ২৭ সেপ্টেম্বর ক §১.১০; ৩০ ডিসেম্বর ২০২৬)।
 *
 * আগে কেবল `laravel.log`-এ লেখা হত: Managio-র রাতের ব্যাকআপ ১৩–২০ ডিসেম্বর ২০২৬ রোজ বহুবার ব্যর্থ হয়েছে, কেউ খবর পাননি।
 *
 * ⓘ কে পান: প্ল্যাটফর্ম চালু থাকলে প্ল্যাটফর্ম অ্যাডমিন; নইলে যিনি সব কোম্পানির মালিক ([[WholeDatabaseAccess]])। ⛔ ভাড়ার দোকানের
 *   মালিক নন — সার্ভার তাঁর হাতে নয়, আর অন্যের ব্যবস্থার খবর তাঁর জানার নয়।
 * ⓘ একই কাজের খবর দিনে একবার। খাতা-যাচাই নিজের খবর নিজে দেয়, কোম্পানি ধরে ([[TellTheOwnersTheBooksBroke]]), তাই এখানে নেই।
 */
final class TellWhoRunsTheServer
{
    public const TYPE = 'system.job_failed';

    private const TELLS_ITSELF = ['abos:books-check'];

    public function __construct(
        private readonly NotificationService $notices,
        private readonly WholeDatabaseAccess $access,
    ) {}

    /** ⓘ খবর পাঠাতে না পারলে বাকি কাজ থামে না */
    public function failed(ScheduledTaskFailed $event): void
    {
        try {
            $this->tell($this->nameOf((string) $event->task->command, (string) $event->task->description));
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function tell(string $job): void
    {
        if (in_array($job, self::TELLS_ITSELF, true)) {
            return;
        }

        foreach ($this->who() as $user) {
            $company = (int) $user->current_company_id;

            if ($company === 0) {
                continue;
            }

            CompanyContext::forCompany($company, fn () => $this->notices->sendMany(
                [$user],
                self::TYPE,
                __('core.job_failed.title', ['job' => $job]),
                __('core.job_failed.body', ['job' => $job, 'time' => now()->format('d-m-Y H:i')]),
                key: implode(':', [self::TYPE, $job, $user->id, now()->toDateString()]),
            ));
        }
    }

    /** @return Collection<int, User> */
    private function who(): Collection
    {
        if (PlatformRole::enabled()) {
            return collect([PlatformRole::admin()])->filter()->values();
        }

        return User::query()->where('is_active', true)->get()
            ->filter(fn (User $user): bool => $this->access->allows($user))->values();
    }

    /** `'/usr/bin/php' 'artisan' abos:backup-fresh --x` → `abos:backup-fresh` */
    private function nameOf(string $command, string $description): string
    {
        if (preg_match('/artisan[\'"]?\s+[\'"]?([\w:.-]+)/', $command, $m) === 1) {
            return $m[1];
        }

        return $description !== '' ? $description : 'schedule';
    }
}
