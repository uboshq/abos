<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** ⭐ ফাঁক ২৩৬ — গ্রাহকের জায়গায় বসানো যন্ত্র; পরের সার্ভিসের দিন = শেষ সার্ভিস (বা বসানো) + মাসের ব্যবধান। */
class Equipment extends Model
{
    /** ⭐ ফাঁক ৩৫১ — যন্ত্র কতটা জরুরি */
    public const CRITICALITY = ['low', 'normal', 'critical'];

    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_equipment';

    protected $fillable = ['company_id', 'customer_id', 'customer_name', 'customer_phone', 'name', 'brand', 'model', 'serial_no', 'location',
        'installed_on', 'interval_months', 'last_service_on', 'next_service_on', 'note', 'is_active', 'created_by', 'warranty_until', 'contract_id', 'meter_unit', 'interval_reading', 'retired_on', 'retire_reason', 'reminded_for', 'area', 'manual_url', 'warranty_told_for', 'checklist', 'access_note', 'parent_id', 'criticality', 'preferred_technician_id'];

    protected function casts(): array
    {
        return ['installed_on' => 'date', 'last_service_on' => 'date', 'next_service_on' => 'date', 'warranty_until' => 'date', 'interval_reading' => 'decimal:2', 'retired_on' => 'date', 'reminded_for' => 'date', 'warranty_told_for' => 'date', 'is_active' => 'boolean', 'interval_months' => 'integer'];
    }

    /** ⭐ ফাঁক ২৪৩ — এই যন্ত্রের কাজ (সব শাখার — যন্ত্র কোম্পানির) */
    public function jobs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JobCard::class)->withoutGlobalScope('user-branch');
    }

    /** ব্যবধান না থাকলে পরের দিন নেই */
    public static function nextFrom(?Carbon $base, ?int $months): ?Carbon
    {
        return $base === null || $months === null || $months < 1 ? null : $base->copy()->addMonthsNoOverflow($months);
    }

    /**
     * ⭐ ফাঁক ২৬৩ — মিটার ধরে আর কত বাকি: শেষ রিডিং − শেষ সার্ভিসের রিডিং (না থাকলে প্রথম রিডিং) বনাম ব্যবধান, bcmath-এ।
     *   null = মিটারের ব্যবধান নেই বা রিডিং নেই; ঋণাত্মক বা শূন্য = বাকি পড়েছে।
     */
    public function meterLeft(): ?string
    {
        if ($this->interval_reading === null || bccomp((string) $this->interval_reading, '0', 2) <= 0) {
            return null;
        }
        $last = EquipmentReading::query()->where('equipment_id', $this->id)->orderByDesc('reading')->value('reading');
        if ($last === null) {
            return null;
        }
        $base = EquipmentService::query()->where('equipment_id', $this->id)->whereNotNull('reading')->orderByDesc('done_on')->orderByDesc('id')->value('reading')
            ?? EquipmentReading::query()->where('equipment_id', $this->id)->orderBy('reading')->value('reading');

        return bcsub((string) $this->interval_reading, bcsub((string) $last, (string) $base, 2), 2);
    }

    /** ⭐ ফাঁক ২৬৫ — সরানো/হাতবদলের ইতিহাস, নতুন আগে */
    public function moves(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EquipmentMove::class)->orderByDesc('moved_on')->orderByDesc('id');
    }

    /** ⭐ ফাঁক ২৬২ — সার্ভিসের খাতা, নতুন আগে */
    public function services(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EquipmentService::class)->orderByDesc('done_on')->orderByDesc('id');
    }

    /** ⭐ ফাঁক ২৬১ — মিটারের রিডিং, নতুন আগে */
    public function readings(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EquipmentReading::class)->orderByDesc('read_on')->orderByDesc('id');
    }

    /** ⭐ ফাঁক ২৫৪ — গায়ের স্টিকারের নম্বর: EQ-<id> (স্ক্যান করে খাতায় খোঁজা যায়) */
    public function tagNo(): string
    {
        return 'EQ-'.$this->id;
    }

    /** ⭐ ফাঁক ২৫১ — কোন সেবা চুক্তিতে */
    public function contract(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** ⭐ ফাঁক ২৫১ — চুক্তি চালু আর মেয়াদের ভেতরে */
    public function underContract(): bool
    {
        $c = $this->contract;

        return $c !== null && $c->status === Contract::ACTIVE && ($c->ends_on === null || \Illuminate\Support\Carbon::parse($c->ends_on)->gte(Carbon::today()));
    }

    /** ⭐ ফাঁক ২৫০ — আজও ওয়ারেন্টিতে */
    public function underWarranty(): bool
    {
        return $this->warranty_until !== null && $this->warranty_until->gte(Carbon::today());
    }

    public function isDue(int $withinDays = 0): bool
    {
        return $this->is_active && $this->next_service_on !== null && $this->next_service_on->lte(Carbon::today()->addDays($withinDays));
    }

    /**
     * ⭐ ফাঁক ২৯১ — নির্ভরযোগ্যতা (রক্ষণাবেক্ষণের মান "MTBF / MTTR"): দুই বিকলের মাঝে গড় দিন (প্রথম থেকে শেষ কাজ জমা ÷ ফাঁকের সংখ্যা,
     *   কমপক্ষে দুটো কাজ লাগে) আর সারাতে গড় ঘণ্টা (হাতে দেওয়া কাজের জমা থেকে ফেরত)। পূর্ণসংখ্যায়, না হলে null।
     *
     * @return array{jobs: int, mtbf_days: ?int, mttr_hours: ?int}
     */
    public function reliability(): array
    {
        $jobs = $this->jobs()->whereNotNull('received_at')->orderBy('received_at')->get(['id', 'received_at', 'delivered_at']);
        $n = $jobs->count();
        $done = $jobs->filter(fn ($j) => $j->delivered_at !== null && $j->delivered_at->gte($j->received_at));

        return [
            'jobs' => $n,
            'mtbf_days' => $n < 2 ? null : intdiv((int) $jobs->first()->received_at->diffInDays($jobs->last()->received_at), $n - 1),
            'mttr_hours' => $done->isEmpty() ? null : intdiv((int) $done->sum(fn ($j) => (int) $j->received_at->diffInHours($j->delivered_at)), $done->count()),
        ];
    }

    /**
     * @return list<Carbon> ⭐ ফাঁক ৩০৫ — সামনের সার্ভিসের সূচি (planned maintenance schedule): পরের দিন থেকে ব্যবধান ধরে :n টা দিন;
     *   চালু না থাকলে বা ব্যবধান/পরের দিন না থাকলে ফাঁকা।
     */
    public function upcoming(int $n = 4): array
    {
        if (! $this->is_active || $this->next_service_on === null || $this->interval_months === null || $this->interval_months < 1) {
            return [];
        }
        $out = [];
        for ($k = 0; $k < $n; $k++) {
            $out[] = $this->next_service_on->copy()->addMonthsNoOverflow($this->interval_months * $k);
        }

        return $out;
    }

    /** ⭐ ফাঁক ৩৩০ — যে বড় যন্ত্রের অংশ */
    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** ⭐ ফাঁক ৩৩০ — এর ভেতরের যন্ত্রগুলো */
    public function children(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return array<int, string> ⭐ ফাঁক ৩৩০ — কার নিচে বসানো যায়: একই গ্রাহকের চালু যন্ত্র, নিজে নয়, যে নিজে কারো নিচে নেই (এক ধাপ)
     */
    public function parentChoices(): array
    {
        return self::query()->where('is_active', true)->whereKeyNot($this->id)->whereNull('parent_id')
            ->when($this->customer_id !== null, fn ($q) => $q->where('customer_id', $this->customer_id), fn ($q) => $q->where('customer_name', $this->customer_name))
            ->orderBy('name')->limit(200)->get()->mapWithKeys(fn (self $e) => [$e->id => $e->tagNo().' · '.$e->name])->all();
    }

    /** ⭐ ফাঁক ৩৩৯ — বন্ধ থাকার খাতা, নতুন আগে */
    public function downtimes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EquipmentDowntime::class)->latest('down_at')->latest('id');
    }

    /** ⭐ ফাঁক ৩৩৯ — এখন বন্ধ থাকলে সেই খাতা */
    public function openDowntime(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(EquipmentDowntime::class)->whereNull('up_at')->latestOfMany('down_at');
    }

    /** ⭐ ফাঁক ৩৫৯ — পছন্দের টেকনিশিয়ান */
    public function preferredTechnician(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Technician::class, 'preferred_technician_id');
    }
}
