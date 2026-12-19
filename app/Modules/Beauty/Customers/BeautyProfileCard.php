<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Customers;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\ColourFormula;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Beauty\Models\FamilyMember;
use App\Modules\Beauty\Models\ProfileConsent;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটির গ্রাহক-পাতা — মালিকের নমুনা B0 (ট্যাব ৬): মাথা, আগাম আর পয়েন্ট, তালাবন্ধ গোপন অংশ, সময়রেখা, পরিবার, সম্মতি;
 * আর ট্যাব ৮-এর রঙের ফর্মুলা কার্ড। পর্দা আর ফোনের API একই উৎস পড়ে।
 *
 * ⛔ গোপন অংশ (অ্যালার্জি, প্যাচ-টেস্ট, গোপন নোট) কেবল `beauty.consent.view_sensitive` চাবিতে; খোলার আগেই অডিটে লেখা
 *    ([[AuditEngine::recordAction()]] — সম্মতি-ইঞ্জিনের একই দরজা)। চাবি না থাকলে `locked` আর কোনো মান নয়।
 * ⓘ গ্রাহক কোম্পানি-জোড়া এক প্রোফাইল; মেশানো প্রোফাইল খুললে রেখে-দেওয়াটা ([[CustomerProfiles::current()]])।
 */
final class BeautyProfileCard
{
    public const TIMELINE = 20;

    public const FORMULAS = 30;

    public function __construct(
        private readonly CustomerProfiles $profiles,
        private readonly PrepaidEngine $prepaid,
    ) {}

    /** @return array<string, mixed> */
    public function card(int $customerId, User $viewer): array
    {
        $this->must($viewer->can('beauty.view'));
        $customer = Customer::query()->findOrFail($this->profiles->current($customerId));
        $id = (int) $customer->id;
        $profile = CustomerProfile::query()->where('customer_id', $id)->first();

        $done = Appointment::query()->where('customer_id', $id)->where('state', BookingFlow::COMPLETED);
        $next = Appointment::query()->where('customer_id', $id)->where('starts_at', '>', now())
            ->whereNotIn('state', [BookingFlow::CANCELLED, BookingFlow::NO_SHOW, BookingFlow::RESCHEDULED])->orderBy('starts_at')->value('starts_at');

        return [
            'customer' => ['id' => $id, 'public_id' => $customer->public_id, 'name' => $customer->name(), 'phone' => $customer->phone],
            'home_branch' => $customer->home_branch_id !== null ? Branch::query()->find($customer->home_branch_id)?->name() : null,
            'first_visit' => (clone $done)->min('starts_at'),
            'visits' => (clone $done)->count(),
            'next_visit' => $next,
            'favourite_professional' => $profile?->favourite_professional_id !== null
                ? \App\Modules\Beauty\Models\Professional::query()->whereKey($profile->favourite_professional_id)->value('display_name') : null,
            'preferences' => $profile?->preferences,
            'prepaid' => $this->prepaidOf($id, $viewer),
            'sensitive' => $this->sensitive($profile, $viewer),
            'consents' => $this->consents($id),
            'family' => $this->family($id),
            'timeline' => $this->timeline($id, $viewer->can('beauty.appointment.view')),
            'formulas' => $viewer->can('beauty.appointment.view') ? $this->formulas($id) : [],
        ];
    }

    /** পছন্দ আর প্রিয় কর্মী — যিনি বুকিং বদলাতে পারেন। */
    public function savePreferences(int $customerId, ?string $preferences, ?int $favouriteProfessionalId, User $by): CustomerProfile
    {
        $this->must($by->can('beauty.appointment.update'));

        return $this->write($customerId, ['preferences' => $this->clip($preferences, 500), 'favourite_professional_id' => $favouriteProfessionalId], $by);
    }

    /** গোপন অংশ লেখা — কেবল গোপন দেখার চাবিতে। */
    public function saveSensitive(int $customerId, ?string $allergies, ?string $patchTestOn, ?string $patchTestResult, ?string $note, User $by): CustomerProfile
    {
        $this->must($by->can('beauty.consent.view_sensitive'));

        if ($patchTestResult !== null && $patchTestResult !== '' && ! in_array($patchTestResult, CustomerProfile::PATCH_RESULTS, true)) {
            throw ValidationException::withMessages(['patch_test_result' => __('beauty::profile.patch_result')]);
        }

        return $this->write($customerId, [
            'allergies' => $this->clip($allergies, 500),
            'patch_test_on' => filled($patchTestOn) ? CarbonImmutable::parse((string) $patchTestOn)->toDateString() : null,
            'patch_test_result' => filled($patchTestResult) ? $patchTestResult : null,
            'sensitive_note' => $this->clip($note, 1000),
        ], $by);
    }

    /**
     * রঙের ফর্মুলার নতুন লাইন — প্রতি ভিজিটে একটা, আগেরগুলো অক্ষত।
     *
     * @param  array{shades: string, done_on?: ?string, shade_grams?: ?string, developer_percent?: ?string, developer_grams?: ?string, processing_minutes?: ?int, note?: ?string, appointment_id?: ?int, professional_id?: ?int}  $data
     */
    public function addFormula(int $customerId, int $branchId, array $data, User $by): ColourFormula
    {
        $this->must($by->can('beauty.appointment.update'));
        $shades = trim((string) ($data['shades'] ?? ''));

        if ($shades === '') {
            throw ValidationException::withMessages(['shades' => __('beauty::profile.formula_shades')]);
        }

        $customer = Customer::query()->findOrFail($this->profiles->current($customerId));

        return ColourFormula::query()->create([
            'customer_id' => $customer->id, 'branch_id' => $branchId,
            'appointment_id' => $data['appointment_id'] ?? null, 'professional_id' => $data['professional_id'] ?? null,
            'done_on' => filled($data['done_on'] ?? null) ? CarbonImmutable::parse((string) $data['done_on'])->toDateString() : now()->toDateString(),
            'shades' => mb_substr($shades, 0, 120),
            'shade_grams' => $this->amount($data['shade_grams'] ?? null, 'shade_grams'),
            'developer_percent' => $this->amount($data['developer_percent'] ?? null, 'developer_percent', '100'),
            'developer_grams' => $this->amount($data['developer_grams'] ?? null, 'developer_grams'),
            'processing_minutes' => isset($data['processing_minutes']) && $data['processing_minutes'] !== '' ? max(0, min(600, (int) $data['processing_minutes'])) : null,
            'note' => $this->clip($data['note'] ?? null, 500),
            'recorded_by' => $by->id,
        ]);
    }

    /** @return list<array<string, mixed>> নতুন আগে */
    public function formulas(int $customerId): array
    {
        return ColourFormula::query()->where('customer_id', $customerId)->orderByDesc('done_on')->orderByDesc('id')->limit(self::FORMULAS)->get()
            ->map(fn (ColourFormula $f) => [
                'id' => $f->public_id, 'done_on' => $f->done_on?->toDateString(), 'shades' => $f->shades,
                'shade_grams' => $f->shade_grams, 'developer_percent' => $f->developer_percent, 'developer_grams' => $f->developer_grams,
                'processing_minutes' => $f->processing_minutes, 'note' => $f->note,
                'professional' => $f->professional_id !== null ? \App\Modules\Beauty\Models\Professional::query()->whereKey($f->professional_id)->value('display_name') : null,
            ])->all();
    }

    /**
     * ⓘ প্যাকেজ দেখতে beauty.package.view, সদস্যপদ দেখতে beauty.membership.view (CO, ১৯ ডিসেম্বর ২০২৬: প্রতিটা চাবি কিছু আটকায়);
     *   ওয়ালেট, গিফট কার্ড আর পয়েন্ট গ্রাহকের পাতার সাথেই।
     *
     * @return array{items: list<array<string, mixed>>, gift_cards: string, points: string, points_worth: string}
     */
    private function prepaidOf(int $customerId, User $viewer): array
    {
        $all = $this->prepaid->balances($customerId);
        $shown = array_values(array_filter($all['holdings'], fn (Holding $h): bool => match ($h->kind) {
            Holding::PACKAGE => $viewer->can('beauty.package.view'),
            Holding::MEMBERSHIP => $viewer->can('beauty.membership.view'),
            default => true,
        }));

        $benefits = app(\App\Modules\Beauty\Services\MembershipBenefits::class);
        $items = array_map(function (Holding $h) use ($customerId, $benefits): array {
            $membership = $h->kind === Holding::MEMBERSHIP ? \App\Modules\Beauty\Models\Membership::query()->find($h->id) : null;

            return [
                'kind' => $h->kind, 'label' => $h->label, 'own' => $h->customerId === $customerId,
                'left' => $h->left(), 'units_left' => $h->unitsLeft, 'units_total' => $h->unitsTotal,
                'expires_on' => $h->expiresOn?->toDateString(),
                // ⭐ সদস্যপদের এই মেয়াদের ফ্রি সেশন, সেবা ধরে (abos-64-এর ডেমো, CO ২০ ডিসেম্বর)
                'free' => $membership !== null ? $benefits->freeLeft($membership) : [],
                'paused_until' => null,
            ];
        }, $shown);
        // ⭐ স্থগিত সদস্যপদও ঘরে — "স্থগিত, … পর্যন্ত" (ইঞ্জিনের তালিকায় কেবল চালু; ডেমোতে ঘর বলত "কিছু নেই", নিচে "স্থগিত")
        if ($viewer->can('beauty.membership.view')) {
            $owners = FamilyMember::query()->where('member_customer_id', $customerId)->where('may_use', true)
                ->pluck('head_customer_id')->map(fn ($id) => (int) $id)->push($customerId)->unique()->values()->all();
            foreach (\App\Modules\Beauty\Models\Membership::query()->whereIn('customer_id', $owners)
                ->where('state', \App\Modules\Beauty\Services\MembershipBenefits::FROZEN)->orderBy('id')->limit(20)->get() as $m) {
                $items[] = [
                    'kind' => Holding::MEMBERSHIP, 'label' => 'MEM-'.$m->id, 'own' => (int) $m->customer_id === $customerId,
                    'left' => bcsub((string) $m->price, (string) $m->released, 4), 'units_left' => 0, 'units_total' => 0,
                    'expires_on' => $m->ends_on?->toDateString(), 'free' => $benefits->freeLeft($m),
                    'paused_until' => $m->frozen_until?->toDateString(),
                ];
            }
        }

        return [
            'items' => $items,
            'gift_cards' => $all['gift_cards'], 'points' => $all['points'], 'points_worth' => $all['points_worth'],
        ];
    }

    /** @return array{locked: bool, allergies?: ?string, patch_test_on?: ?string, patch_test_result?: ?string, note?: ?string} */
    private function sensitive(?CustomerProfile $profile, User $viewer): array
    {
        if (! $viewer->can('beauty.consent.view_sensitive')) {
            return ['locked' => true];
        }

        // ⛔ আগে লগ, তারপর দেখানো — লগ ছাড়া দেখা নেই
        if ($profile !== null) {
            app(AuditEngine::class)->recordAction($profile, 'viewed_sensitive');
        }

        return [
            'locked' => false, 'allergies' => $profile?->allergies, 'patch_test_on' => $profile?->patch_test_on?->toDateString(),
            'patch_test_result' => $profile?->patch_test_result, 'note' => $profile?->sensitive_note,
        ];
    }

    /** @return array<string, bool> প্রতিটা পথের সবচেয়ে নতুন কথা; না বলা = না */
    private function consents(int $customerId): array
    {
        $out = [];
        foreach (ProfileConsent::CHANNELS as $channel) {
            $out[$channel] = $this->profiles->may($customerId, $channel);
        }

        return $out;
    }

    /** @return list<array{customer_id: int, name: string, relation: ?string, role: string, may_use: bool}> */
    private function family(int $customerId): array
    {
        $rows = FamilyMember::query()->where('head_customer_id', $customerId)->orWhere('member_customer_id', $customerId)->limit(50)->get();
        $people = Customer::query()->whereKey($rows->pluck('head_customer_id')->merge($rows->pluck('member_customer_id'))->unique())
            ->get()->keyBy('id');

        return $rows->map(function (FamilyMember $f) use ($customerId, $people) {
            $head = (int) $f->head_customer_id === $customerId;
            $other = $head ? (int) $f->member_customer_id : (int) $f->head_customer_id;

            // public_id: the screen's "remove from the family" link needs it; read here once, not again on the screen
            return ['customer_id' => $other, 'public_id' => $people->get($other)?->public_id, 'name' => (string) ($people->get($other)?->name() ?? ''), 'relation' => $f->relation,
                'role' => $head ? 'member' : 'head', 'may_use' => (bool) $f->may_use];
        })->values()->all();
    }

    /**
     * ⓘ B3 (abos-64) — বুকিং দেখার চাবি থাকলে প্রতিটা ভিজিটে সেবার পরের নোট আর আগে/পরের ছবি ([[\App\Core\Engines\VisitRecord\VisitRecordEngine]])।
     *
     * @return list<array{at: string, state: string, branch: ?string, services: list<string>, professionals: list<string>, notes: list<string>, photos: list<array{id: string, side: string}>}>
     */
    private function timeline(int $customerId, bool $records = false): array
    {
        $rows = Appointment::query()->where('customer_id', $customerId)->orderByDesc('starts_at')->limit(self::TIMELINE)->get(['id', 'branch_id', 'state', 'starts_at']);
        $lines = DB::table('bw_appointment_lines as l')
            ->leftJoin('bw_services as s', 's.id', '=', 'l.service_id')
            ->leftJoin('bw_professionals as p', 'p.id', '=', 'l.professional_id')
            ->when(\App\Core\Support\CompanyContext::id() !== null, fn ($q) => $q->where('l.company_id', \App\Core\Support\CompanyContext::id()))
            ->whereIn('l.appointment_id', $rows->pluck('id'))
            ->get(['l.id', 'l.appointment_id', 'l.after_note', 's.name_en', 's.name_bn', 'p.display_name'])->groupBy('appointment_id');
        // ⛔ ছবি কেবল সম্মতি থাকলে (তুলে নিলে পুরনোগুলোও নয়), আর কেবল নিজের দেখার শাখার ভিজিটের
        $photoOk = $records && $this->profiles->may($this->profiles->current($customerId), 'photo');
        $photos = $photoOk ? \App\Modules\Beauty\VisitRecord\BeautyVisitRecordStore::photos($lines->flatten()->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->orderBy('id')->get(['id', 'public_id', 'source_entity', 'source_entity_id'])->groupBy('source_entity_id') : collect();
        $viewer = auth()->user();
        $branches = Branch::query()->whereKey($rows->pluck('branch_id')->unique())->get()->mapWithKeys(fn (Branch $b) => [(int) $b->id => $b->name()]);
        $bn = app()->getLocale() === 'bn';

        return $rows->map(fn (Appointment $a) => [
            'at' => (string) $a->starts_at,
            'state' => (string) $a->state,
            'branch' => $branches[(int) $a->branch_id] ?? null,
            'services' => collect($lines[$a->id] ?? [])->map(fn ($l) => (string) ($bn && filled($l->name_bn) ? $l->name_bn : $l->name_en))->unique()->values()->all(),
            'professionals' => collect($lines[$a->id] ?? [])->pluck('display_name')->filter()->unique()->values()->all(),
            'notes' => $records ? collect($lines[$a->id] ?? [])->pluck('after_note')->filter()->map(fn ($n) => (string) $n)->values()->all() : [],
            'photos' => ! \App\Modules\Beauty\Support\BranchWall::allows($viewer instanceof User ? $viewer : null, $a->branch_id) ? []
                : collect($lines[$a->id] ?? [])->flatMap(fn ($l) => $photos->get($l->id, []))
                    ->map(fn ($p) => ['id' => (string) $p->public_id, 'side' => substr((string) $p->source_entity, 5)])->values()->all(),
        ])->all();
    }

    /** @param  array<string, mixed>  $attrs */
    private function write(int $customerId, array $attrs, User $by): CustomerProfile
    {
        $id = (int) Customer::query()->findOrFail($this->profiles->current($customerId))->id;

        return DB::transaction(function () use ($id, $attrs, $by): CustomerProfile {
            $row = CustomerProfile::query()->where('customer_id', $id)->lockForUpdate()->first() ?? new CustomerProfile(['customer_id' => $id]);
            $row->fill([...$attrs, 'updated_by' => $by->id])->save();

            return $row;
        });
    }

    private function amount(mixed $value, string $field, string $max = '9999'): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value) || bccomp((string) $value, '0', 2) < 0 || bccomp((string) $value, $max, 2) > 0) {
            throw ValidationException::withMessages([$field => __('beauty::profile.formula_amount')]);
        }

        return bcadd((string) $value, '0', 2);
    }

    private function clip(?string $text, int $max): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private function must(bool $ok): void
    {
        if (! $ok) {
            throw new AuthorizationException;
        }
    }
}
