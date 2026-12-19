<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Core\Engines\Approval\OwnerSelfApproval;
use App\Core\Engines\Attachment\AttachmentException;
use App\Core\Platform\Models\CompanyStorage;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Services\NotificationService;
use App\Models\Company;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * ⭐ কোম্পানির স্টোরেজ — কত জায়গা নিল, কত পাবে, ৮০%-এ একবার খবর, ১০০%-এ নতুন ফাইল থামা (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * ── মাপ ──────────────────────────────────────────────────────────────
 * [[for()]] = `['used' => বাইট, 'max' => বাইট|null]` — null মানে সীমা নেই (Tab4-এর "আমার প্যাকেজ" পাতার সঙ্গে ঠিক করা আকার)।
 * ⓘ ব্যবহার = এই কোম্পানির সংযুক্তির ফাইল (`attachments/{company}`), যেমন ডিস্কে আছে। ⓘ সংযুক্তি মোছা নরম ([[AttachmentEngine::delete()]]
 *   — ফাইল ডিস্কে থাকে), তাই জায়গা কমে কেবল যখন ফাইলটাই সরে ([[freed()]])।
 * ⓘ সীমা = কোম্পানির নিজের `storage_mb` (প্ল্যাটফর্ম আলাদা করে দিলে), না থাকলে প্ল্যানের — [[PlatformLimits]]-এর মানুষ/শাখার মতোই।
 *
 * ── ⛔ যা কখনো থামে না ───────────────────────────────────────────────
 * ১০০%-এ কেবল **নতুন ফাইল তোলা** থামে ([[assertRoom()]], সংযুক্তির ইঞ্জিনে)। বিক্রি, কেনা, হিসাব — কিছুই না; একটা
 * ফাইল না উঠলেও কাগজ বাঁচে। ⛔ Adi-র নিজের ইনস্টলে (প্ল্যাটফর্ম বন্ধ) আর প্ল্যাটফর্মের নিজের কোম্পানিতে সীমা নেই।
 */
final class StorageUsage
{
    public const MB = 1048576;

    public const GB = 1073741824;

    /** ⓘ কত ভরলে খবর — ৮০% */
    public const WARN_PERCENT = 80;

    /** ⓘ ফাইলের গোড়া — [[AttachmentEngine::store()]] এখানেই রাখে */
    public const DISK = 'local';

    /** @return array{used: int, max: int|null} */
    public static function for(Company $company): array
    {
        return ['used' => self::used((int) $company->id), 'max' => self::max($company)];
    }

    /** ⓘ সীমা, বাইটে — null = সীমা নেই */
    public static function max(Company $company): ?int
    {
        if (! PlatformRole::enabled() || $company->platform_status === 'vendor') {
            return null;
        }

        $mb = $company->storage_mb ?? $company->platformPlan?->storage_mb;

        return $mb === null || (int) $mb <= 0 ? null : (int) $mb * self::MB;
    }

    /** ⓘ চলতি ব্যবহার, বাইটে — সারি না থাকলে (বা টেবিল এখনো না বসলে) শূন্য */
    public static function used(int $companyId): int
    {
        try {
            return (int) (CompanyStorage::query()->where('company_id', $companyId)->value('used_bytes') ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * ⛔ আরো `$adding` বাইট রাখলে সীমা পেরোয় → নতুন ফাইল থামে, বাংলায় কারণসহ।
     *
     * @throws AttachmentException
     */
    public static function assertRoom(int $companyId, int $adding): void
    {
        $company = Company::query()->withoutGlobalScopes()->find($companyId);
        if ($company === null) {
            return;
        }

        $max = self::max($company);
        if ($max === null) {
            return;
        }

        $used = self::used($companyId);
        if ($used + $adding > $max) {
            throw new AttachmentException((string) __('platform.storage.full', ['used' => self::human($used), 'max' => self::human($max)]));
        }
    }

    /** ⭐ একটা ফাইল জমা হলো — চলতি মোটে যোগ, তারপর ৮০% পেরোলে একবার খবর */
    public static function added(int $companyId, int $bytes): void
    {
        if ($bytes <= 0) {
            return;
        }

        try {
            self::row($companyId);
            CompanyStorage::query()->where('company_id', $companyId)->increment('used_bytes', $bytes);
            self::warnOnce($companyId);
        } catch (Throwable $e) {
            // ⛔ গোনা ব্যর্থ হলে ফাইল তোলা থামে না — `storage:recount` পরে ঠিক করে
            Log::warning('storage.count_failed', ['company' => $companyId, 'error' => $e->getMessage()]);
        }
    }

    /** ⓘ একটা ফাইল ডিস্ক থেকে সরল — চলতি মোট থেকে বাদ, শূন্যের নিচে নয় */
    public static function freed(int $companyId, int $bytes): void
    {
        if ($bytes <= 0) {
            return;
        }

        try {
            $took = CompanyStorage::query()->where('company_id', $companyId)->where('used_bytes', '>=', $bytes)->decrement('used_bytes', $bytes);
            if ($took === 0) {
                CompanyStorage::query()->where('company_id', $companyId)->update(['used_bytes' => 0]);
            }
        } catch (Throwable $e) {
            Log::warning('storage.count_failed', ['company' => $companyId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ⭐ ডিস্ক থেকে আবার গোনা — `attachments/{company}`-এর প্রতিটা ফাইলের মাপ যোগ (`php artisan storage:recount`)।
     *
     * ⓘ ৮০%-এর নিচে নামলে খবরের দাগ মোছে — আবার উঠলে আবার একবার খবর যায়।
     */
    public static function recount(Company $company): int
    {
        $disk = Storage::disk(self::DISK);
        $total = 0;
        foreach ($disk->allFiles('attachments/'.$company->id) as $path) {
            $total += (int) $disk->size($path);
        }

        $row = self::row((int) $company->id);
        $row->forceFill(['used_bytes' => $total, 'counted_at' => now()]);
        $max = self::max($company);
        if ($max === null || $total * 100 < $max * self::WARN_PERCENT) {
            $row->warned_at = null;
        }
        $row->save();

        return $total;
    }

    /** ⓘ "320 MB / 1 GB"-এর মতো — ১ GB-র নিচে MB-তে, ওপরে GB-তে এক ঘর দশমিক; float নয় */
    public static function human(int $bytes): string
    {
        if ($bytes < self::GB) {
            return intdiv($bytes + self::MB - 1, self::MB).' MB';
        }

        $tenths = intdiv($bytes * 10, self::GB);

        return intdiv($tenths, 10).($tenths % 10 === 0 ? '' : '.'.($tenths % 10)).' GB';
    }

    /** ⓘ "320 MB / 1 GB", সীমা না থাকলে কেবল ব্যবহার */
    public static function label(Company $company): string
    {
        $s = self::for($company);

        return self::human($s['used']).($s['max'] === null ? '' : ' / '.self::human($s['max']));
    }

    private static function row(int $companyId): CompanyStorage
    {
        return CompanyStorage::query()->firstOrCreate(['company_id' => $companyId], ['used_bytes' => 0]);
    }

    /**
     * ⭐ ৮০% পেরোলে — কোম্পানির মালিক (সুপার অ্যাডমিন) আর প্ল্যাটফর্মের খাতায়, একবারই।
     *
     * ⓘ "একবার" ধরা হয় `warned_at` খালি থাকলে সেটা ভরে (এক ডাকে, দুটো জমা একসাথে এলেও একটাই খবর); নিচে নামলে
     *   [[recount()]] দাগ মোছে। ⛔ SMS নিজে থেকে যায় না — ঘণ্টার খবর, প্রাপকের নিজের মাধ্যম-পছন্দ যেমন।
     */
    private static function warnOnce(int $companyId): void
    {
        $company = Company::query()->withoutGlobalScopes()->find($companyId);
        $max = $company === null ? null : self::max($company);
        if ($max === null) {
            return;
        }

        $used = self::used($companyId);
        if ($used * 100 < $max * self::WARN_PERCENT) {
            return;
        }

        $now = now();
        $took = CompanyStorage::query()->where('company_id', $companyId)->whereNull('warned_at')->update(['warned_at' => $now]);
        if ($took !== 1) {
            return;
        }

        $label = self::human($used).' / '.self::human($max);
        $title = (string) __('platform.storage.near_title', ['label' => $label]);
        $body = (string) __('platform.storage.near_body', ['label' => $label]);

        PlatformEvent::write(null, $companyId, 'storage', 'near_full', null, $label);

        $notify = app(NotificationService::class);
        foreach (app(OwnerSelfApproval::class)->ownersOf($companyId) as $owner) {
            $notify->send($owner, 'storage.near_full', $title, $body, null, evenToSelf: true, key: 'storage:near:'.$companyId.':'.$now->format('YmdHis'));
        }
    }
}
