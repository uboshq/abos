<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Franchise;

use App\Core\Services\SettingsService;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Models\Franchise\FranchiseDisclosure;
use App\Modules\Beauty\Models\Franchise\RoyaltyRun;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটি ফ্র্যাঞ্চাইজ — চুক্তির নিয়ম (মালিকের পরিকল্পনা ৪.২–৪.৩; FTC Franchise Rule, EU 2022/720, বাংলাদেশ প্রতিযোগিতা আইন ২০১২):
 *   · তথ্যপত্র দেওয়া আর ভাবার দিন পেরোনোর আগে সই নয় (সেটিং `beauty.franchise.cooling_days`, শুরুতে ১৪);
 *   · একচেটিয়া এলাকা দুই চালু চুক্তিতে মিলবে না;
 *   · দোকান খোলার সময়সূচি থেকে পিছিয়ে থাকলে তালিকা (এরিয়া ডেভেলপার);
 *   · মাসের রয়্যালটি: ফ্র্যাঞ্চাইজির নিট বিক্রি কেবল পড়া হয়, বদলানো নয়; মাসে একবার, অনুমোদনের পরে আর বদলায় না।
 */
final class FranchiseService
{
    public function __construct(private readonly RoyaltyCalculator $calculator, private readonly SettingsService $settings) {}

    /** একটা তথ্যপত্র দেওয়া হলো — ভাবার দিন সেটিং থেকে, পরে বদলালেও এই কাগজের দিন একই থাকে */
    public function disclose(FranchiseAgreement $agreement, string $version, Carbon $givenOn, ?int $attachmentId, ?int $by): FranchiseDisclosure
    {
        if (! in_array($agreement->state, ['draft', 'disclosed'], true)) {
            throw ValidationException::withMessages(['version' => __('beauty::franchise.v.not_draft')]);
        }

        return DB::transaction(function () use ($agreement, $version, $givenOn, $attachmentId, $by): FranchiseDisclosure {
            $d = FranchiseDisclosure::query()->create(['agreement_id' => $agreement->id, 'version' => $version, 'given_on' => $givenOn->toDateString(),
                'attachment_id' => $attachmentId, 'cooling_days' => max(0, (int) $this->settings->get('beauty.franchise.cooling_days', 14)), 'created_by' => $by]);
            $agreement->forceFill(['state' => 'disclosed'])->save();

            return $d;
        });
    }

    public function acknowledge(FranchiseDisclosure $disclosure, Carbon $on): void
    {
        if ($on->lt($disclosure->given_on)) {
            throw ValidationException::withMessages(['acknowledged_on' => __('beauty::franchise.v.ack_before_given')]);
        }
        $disclosure->forceFill(['acknowledged_on' => $on->toDateString()])->save();
    }

    /** সই: সর্বশেষ তথ্যপত্রের প্রাপ্তি স্বীকার হয়েছে আর ভাবার দিন পেরিয়েছে; একচেটিয়া এলাকা অন্য চালু চুক্তির সাথে মেলে না */
    public function sign(FranchiseAgreement $agreement, Carbon $on): void
    {
        DB::transaction(function () use ($agreement, $on): void {
            $locked = FranchiseAgreement::query()->lockForUpdate()->findOrFail($agreement->id);
            if ($locked->state !== 'disclosed') {
                throw ValidationException::withMessages(['signed_on' => __('beauty::franchise.v.needs_disclosure')]);
            }
            $d = FranchiseDisclosure::query()->where('agreement_id', $locked->id)->orderByDesc('given_on')->orderByDesc('id')->first();
            if ($d === null || $d->acknowledged_on === null) {
                throw ValidationException::withMessages(['signed_on' => __('beauty::franchise.v.not_acknowledged')]);
            }
            if ($on->lt($d->coolingEnds())) {
                throw ValidationException::withMessages(['signed_on' => __('beauty::franchise.v.cooling', ['date' => $d->coolingEnds()->format('d/m/Y')])]);
            }
            $clash = $this->territoryClashes($locked);
            if ($clash !== []) {
                throw ValidationException::withMessages(['territory' => __('beauty::franchise.v.territory_taken', ['docs' => implode(', ', $clash)])]);
            }
            $locked->forceFill(['state' => $on->gte($locked->starts_on) ? 'active' : 'signed', 'signed_on' => $on->toDateString()])->save();
        });
    }

    /** শেষ বা বাতিল — কারণসহ; আগের রয়্যালটি যেমন ছিল তেমন থাকে */
    public function end(FranchiseAgreement $agreement, bool $terminate, string $reason, Carbon $on): void
    {
        if (! $agreement->isLive()) {
            throw ValidationException::withMessages(['end_reason' => __('beauty::franchise.v.not_live')]);
        }
        $agreement->forceFill(['state' => $terminate ? 'terminated' : 'ended', 'end_reason' => $reason, 'ends_on' => $on->toDateString()])->save();
    }

    /**
     * একচেটিয়া এলাকার সংঘাত: একই ফ্র্যাঞ্চাইজরের অন্য সই-হওয়া/চালু চুক্তি যার এলাকার কোনো নাম মেলে, আর দুটোর একটা একচেটিয়া।
     *
     * @return list<string> সংঘাতের চুক্তির নম্বর
     */
    public function territoryClashes(FranchiseAgreement $agreement): array
    {
        $mine = $this->areas($agreement);
        if ($mine === []) {
            return [];
        }

        return FranchiseAgreement::query()->whereKeyNot($agreement->id)->whereIn('state', ['signed', 'active'])->get()
            ->filter(fn (FranchiseAgreement $o): bool => ($o->exclusive || $agreement->exclusive) && array_intersect($mine, $this->areas($o)) !== [])
            ->pluck('document_no')->values()->all();
    }

    /** @return list<string> এলাকার নাম, ছোট হাতে, ফাঁকা বাদ */
    private function areas(FranchiseAgreement $a): array
    {
        $t = (array) ($a->territory ?? []);

        return array_values(array_unique(array_filter(array_map(fn ($x): string => mb_strtolower(trim((string) $x)), (array) ($t['areas'] ?? [])))));
    }

    /**
     * দোকান খোলার সময়সূচি থেকে পিছিয়ে (এরিয়া ডেভেলপার / বহু-দোকান): সূচির প্রতিটা ধাপ ["by" => তারিখ, "count" => মোট দোকান] —
     *   আজ পেরোনো ধাপে ফ্র্যাঞ্চাইজির চালু শাখা কম হলে।
     *
     * @return list<array{by: string, want: int, have: int}>
     */
    public function openingBehind(FranchiseAgreement $agreement, ?Carbon $today = null): array
    {
        $today ??= Carbon::today();
        $have = Branch::query()->withoutGlobalScopes()->where('company_id', $agreement->franchisee_company_id)->where('is_active', true)->count();
        $out = [];
        foreach ((array) ($agreement->opening_schedule ?? []) as $step) {
            $by = (string) ($step['by'] ?? '');
            $want = (int) ($step['count'] ?? 0);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $by) === 1 && Carbon::parse($by)->lt($today) && $have < $want) {
                $out[] = ['by' => $by, 'want' => $want, 'have' => $have];
            }
        }

        return $out;
    }

    /**
     * ফ্র্যাঞ্চাইজির এক মাসের নিট বিক্রি — চূড়ান্ত চালানের (মোট − ভ্যাট) বাদ চূড়ান্ত ফেরতের (মোট − ভ্যাট)। মোটে ছাড় আগেই বাদ।
     *   ⓘ অন্য কোম্পানির খাতা কেবল পড়া — তাই স্কোপ ছাড়া, কিন্তু company_id দিয়ে বাঁধা।
     */
    public function netSales(int $companyId, string $period): string
    {
        [$from, $to] = $this->month($period);
        $sold = (string) (SalesInvoice::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereIn('status', DocumentStatus::POSTED)
            ->whereBetween('trx_date', [$from, $to])->selectRaw('COALESCE(SUM(total - tax), 0) as n')->value('n') ?? '0');
        $back = (string) (SalesReturn::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereIn('status', DocumentStatus::POSTED)
            ->whereBetween('trx_date', [$from, $to])->selectRaw('COALESCE(SUM(total - tax), 0) as n')->value('n') ?? '0');

        return bcsub($sold, $back, 4);
    }

    /**
     * মাসের রয়্যালটি বানানো বা আবার হিসাব (খসড়া থাকলে) — চুক্তি সেই মাসে চালু থাকতে হবে; অনুমোদিত মাস আর বদলায় না।
     *   BIDA: বিদেশে পাঠানোর চুক্তিতে (royalty.abroad) আগের ১২ মাসের নিট বিক্রির সেটিং-এর শতাংশ পেরোলে workings-এ সতর্কবার্তা।
     */
    public function run(FranchiseAgreement $agreement, string $period, ?int $by): RoyaltyRun
    {
        [$from, $to] = $this->month($period);
        if (! $agreement->isLive() && ! in_array($agreement->state, ['ended', 'terminated'], true)) {
            throw ValidationException::withMessages(['period' => __('beauty::franchise.v.not_live')]);
        }
        if ($agreement->starts_on->gt($to) || ($agreement->ends_on !== null && $agreement->ends_on->lt($from))) {
            throw ValidationException::withMessages(['period' => __('beauty::franchise.v.period_outside')]);
        }
        if ($to->gte(Carbon::today())) {
            throw ValidationException::withMessages(['period' => __('beauty::franchise.v.month_not_over')]);
        }
        $net = $this->netSales((int) $agreement->franchisee_company_id, $period);
        $calc = $this->calculator->compute($agreement, $net, (string) $this->settings->get('beauty.franchise.vat_percent', '15'),
            (string) $this->settings->get('beauty.franchise.wht_percent', '10'));
        $workings = $calc['workings'];
        if ((bool) (((array) $agreement->royalty)['abroad'] ?? false)) {
            $year = '0';
            for ($i = 1; $i <= 12; $i++) {
                $year = bcadd($year, $this->netSales((int) $agreement->franchisee_company_id, $from->copy()->subMonthsNoOverflow($i)->format('Y-m')), 4);
            }
            $cap = bcdiv(bcmul($year, (string) $this->settings->get('beauty.franchise.bida_cap_percent', '6'), 8), '1200', 4); // বছরের সীমার মাসিক ভাগ
            if (bccomp(bcadd($calc['royalty'], $calc['marketing'], 4), $cap, 4) > 0) {
                $workings['bida_warning'] = $cap;
            }
        }

        return DB::transaction(function () use ($agreement, $period, $net, $calc, $workings, $by): RoyaltyRun {
            $run = RoyaltyRun::query()->lockForUpdate()->where('agreement_id', $agreement->id)->where('period', $period)->first();
            if ($run !== null && $run->state !== 'draft') {
                throw ValidationException::withMessages(['period' => __('beauty::franchise.v.run_locked')]);
            }
            $fill = ['net_sales' => $net, 'royalty' => $calc['royalty'], 'marketing' => $calc['marketing'], 'master_share' => $calc['master_share'],
                'vat' => $calc['vat'], 'wht' => $calc['wht'], 'total_due' => $calc['total_due'], 'workings' => $workings];
            if ($run === null) {
                return RoyaltyRun::query()->create([...$fill, 'agreement_id' => $agreement->id, 'period' => $period, 'state' => 'draft', 'created_by' => $by]);
            }
            $run->forceFill($fill)->save();

            return $run;
        });
    }

    public function approve(RoyaltyRun $run, ?int $by): void
    {
        DB::transaction(function () use ($run, $by): void {
            $locked = RoyaltyRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($locked->state !== 'draft') {
                throw ValidationException::withMessages(['period' => __('beauty::franchise.v.run_locked')]);
            }
            $locked->forceFill(['state' => 'approved', 'approved_by' => $by, 'approved_at' => now()])->save();
        });
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function month(string $period): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            throw ValidationException::withMessages(['period' => __('beauty::franchise.v.bad_period')]);
        }
        $from = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfDay();

        return [$from, $from->copy()->endOfMonth()];
    }
}
