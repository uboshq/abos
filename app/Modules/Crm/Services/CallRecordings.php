<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Platform\StorageUsage;
use App\Core\Services\SettingsService;
use App\Models\Attachment;
use App\Modules\Crm\Models\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * ⭐ কলের রেকর্ড (CRM ফাঁক-তালিকা "ফোন: এক চাপে কল, কলের খাতা, রেকর্ড", ১৯ ডিসেম্বর ২০২৬) — ফোনে বা PBX-এ রেকর্ড হওয়া
 *   অডিও কলের কাজে রাখা; "আমার দিন"-এ সেখানেই শোনা।
 *
 * ⓘ এক ইঞ্জিন: ফাইল ABOS-এর কাগজের দরজায় ([[AttachmentEngine]], module 'crm', entity 'crm_call'), কেবল অডিওর ধরন।
 * ⛔ কোম্পানির সেটিং `crm.call.recording` (শুরুতে বন্ধ) — বন্ধ থাকলে রাখা যায় না। রাখার সময় "গ্রাহককে বলা হয়েছিল যে
 *   কল রেকর্ড হচ্ছে" টিক বাধ্যতামূলক। শোনা আর মোছা কেবল কাজের মালিক বা দলের manage চাবিতে।
 * ⛔ `crm.call.recording_days` দিন পরে (শুরুতে ৯০) রাতের ঘড়ি নিজে মোছে — ব্যক্তিগত তথ্য চিরকাল নয়।
 */
final class CallRecordings
{
    public const MODULE = 'crm';

    public const ENTITY = 'crm_call';

    /** @var array<string, list<string>> বাইটের ধরন => নাম-লেজ */
    public const AUDIO = [
        'audio/mpeg' => ['mp3'],
        'audio/mp3' => ['mp3'],
        'audio/wav' => ['wav'],
        'audio/x-wav' => ['wav'],
        'audio/ogg' => ['ogg', 'oga', 'opus'],
        'audio/mp4' => ['m4a'],
        'audio/x-m4a' => ['m4a'],
        'video/mp4' => ['m4a'],
        'audio/aac' => ['aac'],
        'audio/amr' => ['amr'],
    ];

    public const MAX_BYTES = 20 * 1024 * 1024;

    public function __construct(
        private readonly AttachmentEngine $files,
        private readonly SettingsService $settings,
    ) {}

    public function on(): bool
    {
        return (bool) $this->settings->get('crm.call.recording', false);
    }

    public function days(): int
    {
        return max(1, min(3650, (int) $this->settings->get('crm.call.recording_days', 90)));
    }

    public function configure(bool $on, int $days): void
    {
        $this->settings->set('crm.call.recording', $on);
        $this->settings->set('crm.call.recording_days', max(1, min(3650, $days)));
    }

    public function attach(Activity $call, UploadedFile $file, bool $told, int $by): Attachment
    {
        $this->mustBe($this->on(), 'Keeping call recordings is off in this company.');
        $this->mustBe($call->kind === 'call', 'Only a call has a recording.');
        $this->mustBe($told, 'Say that the customer was told the call is recorded.');
        $this->mustBe($this->of($call) === null, 'This call already has its recording.');

        return $this->files->store($file, self::MODULE, self::ENTITY, (int) $call->id, userId: $by, maxBytes: self::MAX_BYTES, only: self::AUDIO);
    }

    public function of(Activity $call): ?Attachment
    {
        return Attachment::query()->where('source_module', self::MODULE)->where('source_entity', self::ENTITY)
            ->where('source_entity_id', $call->id)->orderByDesc('id')->first();
    }

    /** @param  list<int>  $ids @return Collection<int, Attachment> কাজের id ধরে */
    public function forCalls(array $ids): Collection
    {
        return $ids === [] ? collect() : Attachment::query()->where('source_module', self::MODULE)->where('source_entity', self::ENTITY)
            ->whereIn('source_entity_id', $ids)->orderBy('id')->get()->keyBy('source_entity_id');
    }

    /**
     * ⛔ রেকর্ড পুরো মোছা — সারি আর ফাইল দুটোই (কাগজের দরজার সাধারণ মোছা নরম: সারি লুকায়, ফাইল থাকে; গলার আওয়াজ
     *   ব্যক্তিগত তথ্য, তাই এখানে সত্যিই মোছা)।
     */
    public function forget(Attachment $recording): void
    {
        if ($recording->stored_path) {
            Storage::disk('local')->delete((string) $recording->stored_path);
            StorageUsage::freed((int) $recording->company_id, (int) $recording->size_bytes);
        }
        $recording->forceDelete();
    }

    /** ⭐ রাতের ঘড়ি: সময় পেরোনো রেকর্ড মোছা */
    public function expire(int $companyId, ?CarbonImmutable $now = null): int
    {
        $before = ($now ?? CarbonImmutable::now())->subDays($this->days());
        $n = 0;
        Attachment::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('source_module', self::MODULE)
            ->where('source_entity', self::ENTITY)->where('created_at', '<', $before)->orderBy('id')->limit(1000)->get()
            ->each(function (Attachment $a) use (&$n): void {
                $this->forget($a);
                $n++;
            });

        return $n;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
