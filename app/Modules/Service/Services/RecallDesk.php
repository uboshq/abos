<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\PartyMessages;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Models\PartyMessageOptout;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Recall;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৮ — রিকল/প্রচারের SMS: কোনো ব্র্যান্ড (আর মডেল, সিরিয়াল/IMEI-র সীমা) মেরামতে এসেছিল যাঁদের, তাঁদের একবার বার্তা।
 *   ⓘ একই ফোনে একবারই; খাতার গ্রাহক "বার্তা নয়" বললে বাদ ([[PartyMessageOptout]]); হেডারের শাখা মানে; সর্বোচ্চ [[MAX]] জন।
 *   ⛔ ছাড়ের কথা চলবে না — যেকোনো ছাড়ে মালিকের সই লাগে, তাই বার্তায় ছাড়/% থাকলে পাঠানো হয় না ([[mentionsDiscount()]])।
 */
final class RecallDesk
{
    public const MAX = 2000;

    public function __construct(private readonly SmsOutboxService $sms) {}

    /**
     * @param  array{brand: string, model?: ?string, serial_from?: ?string, serial_to?: ?string}  $f
     * @return array{phones: Collection<int, array{phone: string, name: string, device: string}>, opted_out: int}
     */
    public function audience(array $f): array
    {
        $jobs = $this->jobs($f)->orderByDesc('id')->limit(self::MAX * 3)
            ->get(['id', 'customer_id', 'customer_name', 'customer_phone', 'brand', 'model']);
        $blocked = PartyMessageOptout::query()->where('party_type', 'customer')->pluck('party_id')->map(fn ($id) => (int) $id)->all();
        // ⛔ abos-64 — "বার্তা নয়" বলা গ্রাহকের খাতার ফোনও: একই ফোনে হাঁটা-গ্রাহক হিসেবে জমা দিলেও SMS নয়
        $blockedPhones = $blocked === [] ? [] : \App\Modules\Customer\Models\Customer::query()->whereIn('id', $blocked)->pluck('phone')
            ->map(fn ($p) => (string) PartyMessages::phone((string) $p))->filter()->flip()->all();

        $byPhone = $jobs->groupBy(fn (JobCard $j) => (string) PartyMessages::phone($j->customer_phone))->forget('');
        // ⓘ একই ফোনের কোনো কাজের গ্রাহক "বার্তা নয়" বললে, বা ফোনটা বন্ধ গ্রাহকের হলে, সেই ফোন পুরোটাই বাদ
        $out = $byPhone->filter(fn (Collection $g, string $phone) => isset($blockedPhones[$phone])
            || $g->contains(fn (JobCard $j) => $j->customer_id !== null && in_array((int) $j->customer_id, $blocked, true)));

        return [
            'phones' => $byPhone->diffKeys($out)->take(self::MAX)
                ->map(fn (Collection $g, string $phone) => ['phone' => $phone, 'name' => (string) $g->first()->customer_name, 'device' => $g->first()->deviceName()])->values(),
            'opted_out' => $out->count(),
        ];
    }

    /** @param  array{brand: string, model?: ?string, serial_from?: ?string, serial_to?: ?string, message: string}  $f */
    public function send(array $f): Recall
    {
        // ⛔ abos-64 — যাচাই আর লেখা এক তালায়: প্রায় একসাথের দুই চাপে দুটোই "আগে কিছু নেই" দেখে পাঠাত
        $lock = \Illuminate\Support\Facades\Cache::lock('svc-recall:'.CompanyContext::id(), 120);
        if (! $lock->get()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['message' => __('service::message.recall_twice')]);
        }
        try {
            return $this->sendLocked($f);
        } finally {
            $lock->release();
        }
    }

    /** @param  array{brand: string, model?: ?string, serial_from?: ?string, serial_to?: ?string, message: string}  $f */
    private function sendLocked(array $f): Recall
    {
        // ⛔ abos-64 — দুবার চাপলে (বা দুই ট্যাবে) একই রিকল দুবার নয়: একই ব্র্যান্ড-মডেল-বার্তা ১০ মিনিটে একবার
        $again = Recall::query()->where('brand', trim($f['brand']))->where('model', ($f['model'] ?? null) ?: null)
            ->where('message', $f['message'])->where('created_at', '>=', now()->subMinutes(10))->exists();
        if ($again) {
            throw \Illuminate\Validation\ValidationException::withMessages(['message' => __('service::message.recall_twice')]);
        }
        $who = $this->audience($f);

        return DB::transaction(function () use ($f, $who): Recall {
            foreach ($who['phones'] as $p) {
                $body = strtr($f['message'], [':name' => $p['name'], ':device' => $p['device']]);
                $this->sms->queue($p['phone'], $body, SmsOutbox::PARTY);
            }

            return Recall::query()->create([
                'branch_id' => ViewedBranch::one() ?? CompanyContext::branchId(), 'brand' => $f['brand'], 'model' => ($f['model'] ?? null) ?: null,
                'serial_from' => $f['serial_from'] ?? null, 'serial_to' => $f['serial_to'] ?? null, 'message' => $f['message'],
                'sent' => $who['phones']->count(), 'opted_out' => $who['opted_out'], 'created_by' => Auth::id(),
            ]);
        });
    }

    public static function mentionsDiscount(string $text): bool
    {
        return preg_match('/(discount|\boffer|\bsave\b|\bsaving|cashback|\bfree\b|ছাড়|ছাড|ডিসকাউন্ট|অফার|সাশ্রয়|কম দামে|কম মূল্যে|টাকা কম|মূল্যহ্রাস|ফ্রি|\d\s*%|%|৳\s*\d+\s*কম)/iu', $text) === 1;
    }

    /** @param  array{brand: string, model?: ?string, serial_from?: ?string, serial_to?: ?string}  $f */
    private function jobs(array $f): Builder
    {
        $from = trim((string) ($f['serial_from'] ?? ''));
        $to = trim((string) ($f['serial_to'] ?? ''));

        return ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')
            ->where('brand', trim($f['brand']))
            ->when(trim((string) ($f['model'] ?? '')) !== '', fn ($q) => $q->where('model', trim((string) $f['model'])))
            // ⓘ সিরিয়াল বা IMEI একই দৈর্ঘ্যের সীমার ভেতরে (লেখা ধরে তুলনা — "A100" থেকে "A199")
            ->when($from !== '' || $to !== '', fn ($q) => $q->where(function ($w) use ($from, $to) {
                foreach (['serial_no', 'imei1'] as $col) {
                    $w->orWhere(function ($c) use ($col, $from, $to) {
                        $c->whereNotNull($col)
                            ->when($from !== '', fn ($x) => $x->where($col, '>=', $from)->whereRaw('CHAR_LENGTH('.$col.') = ?', [mb_strlen($from)]))
                            ->when($to !== '', fn ($x) => $x->where($col, '<=', $to)->whereRaw('CHAR_LENGTH('.$col.') = ?', [mb_strlen($to)]));
                    });
                }
            }));
    }
}
