<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Playbook;
use App\Modules\Crm\Models\ShopVisit;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ দোকান যাচাই — মাঠের সাক্ষাৎ খাতায় (মালিক, ২১ ডিসেম্বর ২০২৬; কাগজের ফর্ম আর Nexus CO-র পরিকল্পনা
 *   মালিকের-ফাইল/দোকান-যাচাই-CRM-পরিকল্পনা-২১-ডিসেম্বর.md)।
 *
 * ⓘ এক ডাকে: দোকানের লিড (ফোন ধরে আগেরটা — দ্বিতীয় লিড কখনো নয়; নাহলে নতুন, উৎস "field_visit"), সাক্ষাতের সারি
 *   (উত্তরের সাথে প্রশ্নের লেখার ছবি), ছবি, আর পরের সাক্ষাতের তারিখ থাকলে যাচাইকারীর নামে CRM-এর "visit" কাজ।
 * ⛔ নিয়ম (পরিকল্পনা ঙ, ঘ): সম্মতি ছাড়া মালিকের নাম/ফোন/WhatsApp নয়; ফোন বাংলাদেশের ছাঁচে (01XXXXXXXXX);
 *   ৫০ মিটারের ভিতরে আরেকটা যাচাই হলে কারণ লাগে; কাগজ থেকে তুললে তারিখ ১৪ দিন পর্যন্ত পেছনে, ভবিষ্যতে নয়, আর
 *   কাগজের ছবি বাধ্যতামূলক।
 */
final class ShopVisits
{
    public function __construct(
        private readonly LeadService $leads,
        private readonly Activities $activities,
        private readonly NumberSeriesEngine $numbers,
        private readonly SettingsService $settings,
    ) {}

    public function nearMetres(): int
    {
        return max(1, (int) $this->settings->get('crm.visit_near_m', 50));
    }

    public function paperDays(): int
    {
        return max(0, (int) $this->settings->get('crm.visit_paper_days', 14));
    }

    /**
     * কোম্পানির যাচাইয়ের প্রশ্ন — সেটিংয়ের নম্বর, নাহলে "দোকান যাচাইয়ের" শেষ চালু প্লেবুক।
     */
    public function playbook(): ?Playbook
    {
        $id = (int) $this->settings->get('crm.visit_playbook_id', 0);

        return Playbook::query()->with('questions')->where('is_active', true)->where('purpose', 'shop_visit')
            ->when($id > 0, fn ($q) => $q->whereKey($id))->latest('id')->first();
    }

    /**
     * কাগজের ফর্মের ২–৪ ভাগ, আগে থেকে সাজানো (পরিকল্পনা K) — কোম্পানি পরে প্লেবুকে নিজের মতো বানায়।
     * ⓘ "লেখা=পয়েন্ট" — যেখানে আমাদের পণ্য বেশি কাজে আসে সেখানে বেশি পয়েন্ট; নম্বর তা থেকে ([[answers()]])।
     */
    public function seedPlaybook(User $by): Playbook
    {
        if (($have = $this->playbook()) !== null) {
            return $have;
        }
        $bn = app()->getLocale() === 'bn';
        $q = fn (string $b, string $e, string $kind, string $choices = '', bool $req = false) => ['question' => $bn ? $b : $e, 'kind' => $kind, 'choices' => $choices, 'required' => $req];

        return app(Playbooks::class)->create([
            'name' => $bn ? 'দোকান যাচাই' : 'Shop visit',
            'purpose' => 'shop_visit',
            'questions' => [
                $q('ব্যবসার ধরন', 'Kind of business', 'multi', $bn ? 'মোবাইল ফোন=2|এক্সেসরিজ=1|মেরামত=1|গ্যাজেট=1|ইলেকট্রনিক্স=1|অন্য=0' : 'Mobile phones=2|Accessories=1|Repair=1|Gadgets=1|Electronics=1|Other=0', true),
                $q('বিক্রির ধরন', 'Kind of sale', 'choice', $bn ? 'খুচরা=1|পাইকারি=2|দুটোই=3' : 'Retail=1|Wholesale=2|Both=3', true),
                $q('পুরোনো ফোন বদল নেন?', 'Takes old phones in exchange?', 'choice', $bn ? 'হ্যাঁ=2|না=0' : 'Yes=2|No=0'),
                $q('অনলাইনে বিক্রি', 'Sells online', 'choice', $bn ? 'না=0|ফেসবুকে=1|নিজের ওয়েবসাইটে=2' : 'No=0|On Facebook=1|Own website=2'),
                $q('শাখা কয়টা', 'Number of branches', 'number'),
                $q('কর্মী কতজন', 'Number of staff', 'number'),
                $q('মাসে আনুমানিক বিক্রি', 'Monthly sales (rough)', 'choice', $bn ? '৫ লাখের নিচে=1|৫–২০ লাখ=2|২০ লাখের বেশি=3' : 'Under 5 lakh=1|5–20 lakh=2|Over 20 lakh=3'),
                $q('এখন হিসাব কীভাবে রাখেন', 'How books are kept now', 'choice', $bn ? 'খাতায়=3|এক্সেলে=2|অন্য সফটওয়্যারে=1|রাখেন না=2' : 'Paper ledger=3|Excel=2|Other software=1|Not kept=2'),
                $q('IMEI ধরে হিসাব রাখেন?', 'Tracks IMEI?', 'choice', $bn ? 'হ্যাঁ=1|না=2' : 'Yes=1|No=2'),
                $q('বারকোড ব্যবহার করেন?', 'Uses barcodes?', 'choice', $bn ? 'হ্যাঁ=1|না=2' : 'Yes=1|No=2'),
                $q('ছাপা রসিদ দেন?', 'Gives printed receipts?', 'choice', $bn ? 'হ্যাঁ=1|না=2' : 'Yes=1|No=2'),
                $q('কোন সমস্যাগুলো আছে', 'Problems they have', 'multi', $bn
                    ? 'স্টক মেলে না=1|বাকির হিসাব হারায়=1|IMEI খুঁজে পাওয়া কঠিন=1|কর্মচারীর হাতে টাকা-মাল হারায়=1|লাভ বোঝা যায় না=1|শাখার খবর পাই না=1|রসিদ হাতে লেখা=1|ওয়ারেন্টি খোঁজা কঠিন=1'
                    : 'Stock does not match=1|Credit records get lost=1|Hard to find an IMEI=1|Cash or goods go missing with staff=1|Cannot see profit=1|No news from branches=1|Receipts handwritten=1|Hard to trace warranty=1'),
                $q('এখনকার পদ্ধতিতে কী অপছন্দ', 'What they dislike about the current way', 'text'),
            ],
        ], $by);
    }

    /**
     * আগে কি এই দোকানে যাওয়া হয়েছে — একই ফোনের লিড আর তার যাচাই, আর কাছাকাছি (সেটিং, ডিফল্ট ৫০ মি) অন্য যাচাই।
     *
     * @return array{lead: Lead|null, visits: Collection<int, ShopVisit>, near: Collection<int, array{no: string, name: string, when: string|null, metres: int}>}
     */
    public function lookAround(?string $phone, ?float $lat, ?float $lng, ?int $exceptId = null): array
    {
        $bd = self::bdPhone((string) $phone);
        $lead = $bd === '' ? null : Lead::query()->where('phone', $bd)->latest('id')->first();
        $visits = $lead === null ? collect() : ShopVisit::query()->where('lead_id', $lead->id)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->latest('visited_at')->limit(5)->get();

        $near = collect();
        if ($lat !== null && $lng !== null) {
            $box = 0.01; // ⓘ মোটা ছাঁকনি SQL-এ (~১ কিমি), আসল দূরত্ব নিচে
            foreach (ShopVisit::query()->whereBetween('lat', [$lat - $box, $lat + $box])->whereBetween('lng', [$lng - $box, $lng + $box])
                ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
                ->when($lead !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('lead_id')->orWhere('lead_id', '!=', $lead->id)))
                ->limit(50)->get(['id', 'document_no', 'shop_name', 'visited_at', 'lat', 'lng']) as $v) {
                $m = self::metres($lat, $lng, (float) $v->lat, (float) $v->lng);
                if ($m <= $this->nearMetres()) {
                    $near->push(['no' => (string) $v->document_no, 'name' => (string) $v->shop_name, 'when' => $v->visited_at?->format('d-m-Y'), 'metres' => $m]);
                }
            }
        }

        return ['lead' => $lead, 'visits' => $visits, 'near' => $near->sortBy('metres')->values()];
    }

    /**
     * সাক্ষাৎ রাখা — লিড, সারি, ছবি, পরের কাজ, এক লেনদেনে।
     *
     * @param  array<string, mixed>  $data  answers = [question_id => value]
     */
    public function save(array $data, User $by, ?UploadedFile $shopPhoto = null, ?UploadedFile $paperPhoto = null): ShopVisit
    {
        $consent = (bool) ($data['consent'] ?? false);
        $source = in_array($data['source'] ?? 'field', ShopVisit::SOURCES, true) ? (string) $data['source'] : 'field';
        $phone = $consent ? self::bdPhone((string) ($data['phone'] ?? '')) : '';
        $lat = isset($data['lat']) && $data['lat'] !== '' && $data['lat'] !== null ? (float) $data['lat'] : null;
        $lng = isset($data['lng']) && $data['lng'] !== '' && $data['lng'] !== null ? (float) $data['lng'] : null;

        // ⛔ সম্মতি দিলে ফোন লাগে, আর বাংলাদেশের নম্বর হতে হয়
        if ($consent && $phone === '') {
            throw ValidationException::withMessages(['phone' => __('crm::shop_visit.phone_bad')]);
        }

        $visitedAt = $this->visitedAt($source, $data['visited_at'] ?? null);
        if ($source === 'paper' && $paperPhoto === null) {
            throw ValidationException::withMessages(['paper_photo' => __('crm::shop_visit.paper_photo_needed')]);
        }

        $around = $this->lookAround($phone, $lat, $lng);
        if ($around['near']->isNotEmpty() && blank($data['near_reason'] ?? null)) {
            throw ValidationException::withMessages(['near_reason' => __('crm::shop_visit.near_found', [
                'list' => $around['near']->map(fn ($d) => $d['no'].' '.$d['name'].' ('.$d['metres'].' m)')->implode(', '),
            ])]);
        }

        // ⓘ কেবল যাচাইয়ের প্লেবুক — ডিলের প্রশ্নের নম্বর পাঠালে প্রশ্ন ছাড়াই রাখা হয় না, এখনকারটাই নেওয়া হয়
        $playbook = isset($data['playbook_id']) ? Playbook::query()->with('questions')->where('purpose', 'shop_visit')->find((int) $data['playbook_id']) : null;
        $playbook ??= $this->playbook();
        [$answers, $score] = $this->answers($playbook, (array) ($data['answers'] ?? []));

        $visit = DB::transaction(function () use ($data, $by, $shopPhoto, $paperPhoto, $lat, $lng, $consent, $source, $phone, $visitedAt, $around, $playbook, $answers, $score): ShopVisit {
            $lead = $around['lead'] ?? $this->leads->create([
                'name' => $data['shop_name'],
                'contact_person' => $consent ? ($data['owner_name'] ?? null) : null,
                'phone' => $phone !== '' ? $phone : null,
                'address' => $data['address'] ?? null,
                'source' => 'field_visit',
                'owner_user_id' => $by->id,
            ], $by);

            $visit = ShopVisit::query()->create([
                ...array_intersect_key($data, array_flip([
                    'shop_name', 'address', 'web_page', 'spoke_with', 'decides', 'gps_accuracy_m', 'own_words', 'package', 'users_count',
                    'offered_price', 'proposal_note', 'interest', 'leaflet_given', 'demo_shown', 'next_step', 'next_visit_at',
                    'best_call_time', 'objections', 'near_reason',
                ])),
                // ⛔ সম্মতি ছাড়া মালিকের নাম আর নম্বর নয় (পরিকল্পনা ১৩)
                'owner_name' => $consent ? ($data['owner_name'] ?? null) : null,
                'phone' => $phone,
                'whatsapp' => $consent && filled($data['whatsapp'] ?? null) ? self::bdPhone((string) $data['whatsapp']) : null,
                'consent' => $consent,
                'source' => $source,
                'playbook_id' => $playbook?->id,
                'answers' => $answers,
                'score' => $score,
                'lat' => $lat,
                'lng' => $lng,
                'branch_id' => CompanyContext::branchId() ?? $lead->branch_id,
                'document_no' => $this->numbers->next('DJ'),
                'lead_id' => $lead->id,
                'surveyed_by' => $by->id,
                'visited_at' => $visitedAt,
                'created_by' => $by->id,
            ]);

            if (filled($data['next_visit_at'] ?? null)) {
                $task = $this->activities->schedule([
                    'kind' => 'visit',
                    'subject' => __('crm::shop_visit.task_subject', ['shop' => $visit->shop_name, 'no' => $visit->document_no]),
                    'due_at' => Carbon::parse((string) $data['next_visit_at']),
                    'owner_user_id' => $by->id,
                    'lead_id' => $lead->id,
                    'location' => mb_substr((string) ($visit->address ?? ''), 0, 190) ?: null,
                    'description' => mb_substr((string) ($visit->objections ?? ''), 0, 1000) ?: null,
                ], $by->id);
                $visit->forceFill(['followup_activity_id' => $task->id])->save();
            }

            if ($shopPhoto !== null) {
                app(AttachmentEngine::class)->store($shopPhoto, 'crm', ShopVisit::PHOTO_SHOP, (int) $visit->id);
            }
            if ($paperPhoto !== null) {
                app(AttachmentEngine::class)->store($paperPhoto, 'crm', ShopVisit::PHOTO_PAPER, (int) $visit->id);
            }

            return $visit;
        });

        // ⭐ নতুন গরম দোকান → সবার যাচাই দেখার চাবিওয়ালাকে খবর (পরিকল্পনা ৩৬) — যাচাইকারী নিজে নন; কাগজ জমার পরে, ভুল হলে জমা থামে না
        if ($visit->interest === 'hot') {
            try {
                $this->tellAboutHot($visit, $by);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $visit;
    }

    /**
     * ⭐ যাচাই বদলানো (পরিকল্পনা ১৯) — যাচাইকারী নিজের যাচাই সেটিংয়ের ঘণ্টা (ডিফল্ট ২৪) পর্যন্ত; তারপর কেবল `crm.visit.edit_after_lock`।
     * ⓘ প্রতিটা বদল অডিটে ([[IsAudited]]) — কে, কখন, আগে কী ছিল। ⛔ তারিখ, উৎস, অবস্থান, লিড আর নম্বর বদলায় না — ওগুলো মাঠের প্রমাণ।
     */
    public function mayEdit(ShopVisit $visit, User $user): bool
    {
        if ($user->can('crm.visit.edit_after_lock')) {
            return true;
        }
        $hours = max(0, (int) $this->settings->get('crm.visit_edit_hours', 24));

        return (int) $visit->surveyed_by === (int) $user->id && $visit->created_at !== null && $visit->created_at->gt(now()->subHours($hours));
    }

    /** @param  array<string, mixed>  $data */
    public function update(ShopVisit $visit, array $data, User $by, ?UploadedFile $shopPhoto = null): ShopVisit
    {
        if (! $this->mayEdit($visit, $by)) {
            throw ValidationException::withMessages(['shop_name' => __('crm::shop_visit.locked', ['hours' => (int) $this->settings->get('crm.visit_edit_hours', 24)])]);
        }
        $consent = (bool) ($data['consent'] ?? false);
        $phone = $consent ? self::bdPhone((string) ($data['phone'] ?? '')) : '';
        if ($consent && $phone === '') {
            throw ValidationException::withMessages(['phone' => __('crm::shop_visit.phone_bad')]);
        }
        $playbook = $visit->playbook_id ? Playbook::query()->with('questions')->find((int) $visit->playbook_id) : null;
        [$answers, $score] = $playbook === null ? [(array) $visit->answers, $visit->score] : $this->answers($playbook, (array) ($data['answers'] ?? []));

        return DB::transaction(function () use ($visit, $data, $by, $shopPhoto, $consent, $phone, $answers, $score): ShopVisit {
            $visit->fill([
                ...array_intersect_key($data, array_flip([
                    'shop_name', 'address', 'web_page', 'spoke_with', 'decides', 'own_words', 'package', 'users_count',
                    'offered_price', 'proposal_note', 'interest', 'leaflet_given', 'demo_shown', 'next_step', 'next_visit_at',
                    'best_call_time', 'objections', 'near_reason',
                ])),
                'owner_name' => $consent ? ($data['owner_name'] ?? null) : null,
                'phone' => $phone,
                'whatsapp' => $consent && filled($data['whatsapp'] ?? null) ? self::bdPhone((string) $data['whatsapp']) : null,
                'consent' => $consent,
                'answers' => $answers,
                'score' => $score,
            ])->save();

            // ⓘ পরের ভিজিটের কাজ — খোলা কাজের দিন বদলায়, না থাকলে নতুন কাজ
            if (filled($data['next_visit_at'] ?? null)) {
                $due = Carbon::parse((string) $data['next_visit_at']);
                $task = $visit->followup_activity_id ? \App\Modules\Crm\Models\Activity::query()->find($visit->followup_activity_id) : null;
                if ($task !== null && $task->status === 'open') {
                    $task->forceFill(['due_at' => $due])->save();
                } else {
                    $task = $this->activities->schedule([
                        'kind' => 'visit',
                        'subject' => __('crm::shop_visit.task_subject', ['shop' => $visit->shop_name, 'no' => $visit->document_no]),
                        'due_at' => $due,
                        'owner_user_id' => (int) $visit->surveyed_by,
                        'lead_id' => $visit->lead_id,
                        'location' => mb_substr((string) ($visit->address ?? ''), 0, 190) ?: null,
                    ], $by->id);
                    $visit->forceFill(['followup_activity_id' => $task->id])->save();
                }
            }
            if ($shopPhoto !== null) {
                app(AttachmentEngine::class)->store($shopPhoto, 'crm', ShopVisit::PHOTO_SHOP, (int) $visit->id);
            }

            return $visit;
        });
    }

    /**
     * ⓘ যাচাইয়ের নম্বর থেকে আগ্রহ — সেটিংয়ের সীমা (গরম ≥৭০, মাঝারি ≥৪০; পরিকল্পনা ৬); নম্বর না থাকলে null।
     *   যাচাইকারীর বাছাই আর এটা না মিললে পাতায় দুটোই দেখায়; পরের কাজ যাচাইকারীর বাছাই ধরে।
     */
    public function interestFromScore(?int $score): ?string
    {
        if ($score === null) {
            return null;
        }
        $hot = (int) $this->settings->get('crm.visit_hot_from', 70);
        $warm = (int) $this->settings->get('crm.visit_warm_from', 40);

        return $score >= $hot ? 'hot' : ($score >= $warm ? 'warm' : 'cold');
    }

    private function tellAboutHot(ShopVisit $visit, User $by): void
    {
        $title = __('crm::shop_visit.hot_title', ['shop' => $visit->shop_name, 'no' => $visit->document_no]);
        $body = __('crm::shop_visit.hot_body', ['who' => $by->name, 'score' => $visit->score ?? '—']);
        $url = route('crm.shop_visit.show', $visit->public_id);
        $notices = app(\App\Core\Services\NotificationService::class);
        foreach (User::query()->whereHas('companies', fn ($q) => $q->whereKey($visit->company_id))->where('is_active', true)->get() as $user) {
            if ((int) $user->id === (int) $by->id || ! $user->can('crm.visit.view_all')) {
                continue;
            }
            $notices->send($user, 'crm.visit_hot', $title, $body, $url, key: 'crm.visit_hot:'.$visit->id);
        }
    }

    /**
     * ⓘ মাঠে = এখন; কাগজে = লেখা তারিখ, ১৪ দিন (সেটিং) পর্যন্ত পেছনে, ভবিষ্যতে কখনো নয় (পরিকল্পনা ১০, ৪৩, ৪৪)।
     */
    private function visitedAt(string $source, mixed $given): Carbon
    {
        if ($source !== 'paper' || blank($given)) {
            return now();
        }

        $at = Carbon::parse((string) $given);
        if ($at->greaterThan(now())) {
            throw ValidationException::withMessages(['visited_at' => __('crm::shop_visit.no_future')]);
        }
        if ($at->lessThan(now()->subDays($this->paperDays())->startOfDay())) {
            throw ValidationException::withMessages(['visited_at' => __('crm::shop_visit.too_old', ['days' => $this->paperDays()])]);
        }

        return $at;
    }

    /**
     * উত্তরের সাথে প্রশ্নের ছবি — প্রশ্ন বদলালেও পুরনো যাচাই ঠিক পড়ে (পরিকল্পনা ২)। নম্বর = পাওয়া পয়েন্ট ÷ সর্বোচ্চ × ১০০
     * (অপশনের পয়েন্ট প্রশ্নের অপশনে "লেখা=পয়েন্ট" হিসেবে, না থাকলে নম্বর নেই)।
     *
     * @param  array<int|string, mixed>  $given
     * @return array{0: list<array<string, mixed>>, 1: int|null}
     */
    private function answers(?Playbook $playbook, array $given): array
    {
        if ($playbook === null) {
            return [[], null];
        }

        $out = [];
        $got = 0;
        $max = 0;
        foreach ($playbook->questions as $q) {
            $value = $given[$q->id] ?? $given[(string) $q->id] ?? null;
            if ((bool) $q->is_required && blank($value)) {
                throw ValidationException::withMessages(['answers.'.$q->id => __('crm::shop_visit.answer_needed', ['q' => $q->question])]);
            }
            $points = $q->choicePoints();
            if ($points !== []) {
                $max += $q->kind === 'multi' ? array_sum($points) : max($points);
                foreach ((array) $value as $v) {
                    $got += $points[(string) $v] ?? 0;
                }
            }
            $out[] = ['id' => (int) $q->id, 'q' => (string) $q->question, 'kind' => (string) $q->kind, 'choices' => $q->choiceList(),
                'value' => is_array($value) ? array_values(array_map('strval', $value)) : (blank($value) ? null : (string) $value)];
        }

        return [$out, $max > 0 ? (int) round($got / $max * 100) : null];
    }

    /** বাংলাদেশের মোবাইল — 01XXXXXXXXX; +880/880 বাদ; না মিললে ফাঁকা (পরিকল্পনা ১৪) */
    public static function bdPhone(string $phone): string
    {
        $d = (string) preg_replace('/\D+/', '', $phone);
        if (str_starts_with($d, '880')) {
            $d = substr($d, 2);
        }

        return preg_match('/^01[3-9]\d{8}$/', $d) === 1 ? $d : '';
    }

    /** দুই বিন্দুর দূরত্ব, মিটারে (haversine) */
    public static function metres(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r = 6371000.0;
        $dp = deg2rad($lat2 - $lat1);
        $dl = deg2rad($lng2 - $lng1);
        $a = sin($dp / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dl / 2) ** 2;

        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
