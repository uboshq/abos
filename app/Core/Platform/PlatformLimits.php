<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Core\Engines\Approval\OwnerSelfApproval;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ⭐ প্ল্যানের সীমা — মানুষ, শাখা আর কোম্পানি (পরিকল্পনা ১৩ ডিসেম্বর ২০২৬, ধাপ ক; কোম্পানি আর block/charge — CO, মালিকের OK ২০ ডিসেম্বর)।
 *
 * ⓘ সীমা আসে কোম্পানির নিজের ঘর থেকে (`companies.max_*`, প্ল্যাটফর্ম আলাদা করে বাড়ালে), না থাকলে প্ল্যান থেকে; দুইটাই খালি = সীমা নেই।
 * ⓘ কোম্পানির সীমা গ্রাহকের মূল কোম্পানির ([[root()]]) — গ্রাহক সিস্টেম থেকে যে কোম্পানি খোলেন সেটা মূলের প্যাকেজে (`platform_parent_id`)।
 * ⭐ সীমায় পৌঁছালে কী হয় — প্ল্যানের `limit_mode`:
 *    block  → নতুন যোগ থামে, বাংলায় "আপনার প্যাকেজে N জন — প্যাকেজ বাড়াতে যোগাযোগ করুন";
 *    charge → চলে, বাড়তিটা মাসের বিলে ([[PlatformBilling::preview()]])।
 * ⭐ ৮০% পেরোলে একবার জানান — প্ল্যাটফর্মের খাতায় (PlatformEvent `limit_near`) আর কোম্পানির মালিককে ঘণ্টায় ([[noticeIfNear()]]);
 *    নিচে নামলে দাগ মোছে, আবার পেরোলে আবার জানায়।
 * ⛔ কেবল যেখানে প্ল্যাটফর্ম চালু (`ABOS_PLATFORM`) — Adi-র নিজের ইনস্টলে কোনো সীমা নেই, আর প্ল্যাটফর্মের নিজের (vendor) কোম্পানিতেও নয়।
 * ⛔ প্ল্যাটফর্মের কর্মী আর সুপার অ্যাডমিন (প্ল্যাটফর্মের) সীমার বাইরে — তাঁরা গ্রাহকের হয়ে খোলেন।
 * ⓘ কিছু সরানো হয় না: সীমা নামালে যাঁরা আছেন তাঁরা থাকেন, কেবল নতুন যোগ থামে।
 */
final class PlatformLimits
{
    public const KINDS = ['users', 'branches', 'companies'];

    public const MODES = ['block', 'charge'];

    /** @return array{used: int, max: int|null} */
    public function of(Company $company, string $kind): array
    {
        $holder = $kind === 'companies' ? $this->root($company) : $company;
        $max = $holder->{'max_'.$kind} ?? $holder->platformPlan?->{'max_'.$kind};

        return ['used' => $this->used($holder, $kind), 'max' => $max === null ? null : (int) $max];
    }

    /** সীমায় পৌঁছালে কী হয় — প্ল্যানের কথা, প্ল্যান না থাকলে থামা */
    public function mode(Company $company): string
    {
        $mode = (string) ($this->root($company)->platformPlan?->limit_mode ?? 'block');

        return in_array($mode, self::MODES, true) ? $mode : 'block';
    }

    /** ⓘ ৮০% বা তার বেশি ভরা সীমাগুলো — পাতার মাথায় জানানোর জন্য */
    public function near(Company $company): array
    {
        if (! $this->applies($company)) {
            return [];
        }

        $out = [];
        foreach (self::KINDS as $kind) {
            $l = $this->of($company, $kind);
            if ($this->isNear($l)) {
                $out[$kind] = $l;
            }
        }

        return $out;
    }

    /**
     * ⛔ আরো `$adding`টা যোগ করলে সীমা পেরোয় → block-এ ঘরের পাশে বাংলায় থামা; charge-এ চলে (বিলে বাড়তি)।
     *
     * @throws ValidationException
     */
    public function assertRoom(Company $company, string $kind, string $field, int $adding = 1, ?User $by = null): void
    {
        if (! $this->applies($company) || $this->exempt($by ?? auth()->user())) {
            return;
        }

        $l = $this->of($company, $kind);
        if ($l['max'] !== null && $l['max'] < $l['used'] + $adding && $this->mode($company) === 'block') {
            throw ValidationException::withMessages([$field => __('platform.limit_reached.'.$kind, ['max' => $l['max'], 'company' => $company->name()])]);
        }
    }

    /**
     * ⭐ যোগের পরে — ৮০% পেরোলে একবার জানান (প্ল্যাটফর্ম + কোম্পানির মালিক); নিচে নামলে দাগ মোছে।
     * ⓘ জানান না গেলেও কাজটা থামে না — খবর পাঠানো ব্যর্থ হলে চুপ করে ফেরে (মূল কাজ আগেই হয়ে গেছে)।
     */
    public function noticeIfNear(Company $company): void
    {
        if (! $this->applies($company)) {
            return;
        }

        $holderFor = fn (string $kind): Company => $kind === 'companies' ? $this->root($company) : $company;
        foreach (self::KINDS as $kind) {
            $holder = $holderFor($kind)->fresh() ?? $holderFor($kind);
            $l = $this->of($holder, $kind);
            $alerts = (array) (json_decode((string) ($holder->getRawOriginal('limit_alerts') ?? ''), true) ?: []);
            $was = (bool) ($alerts[$kind] ?? false);
            $now = $this->isNear($l);

            if ($now === $was) {
                continue;
            }
            $alerts[$kind] = $now;
            DB::table('companies')->where('id', $holder->id)->update(['limit_alerts' => json_encode($alerts)]);
            if (! $now) {
                continue;
            }

            try {
                PlatformEvent::write(auth()->user(), (int) $holder->id, 'limit_near', $kind, null, $l['used'].' / '.$l['max']);
                $this->tellTheOwners($holder, $kind, $l);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public function applies(Company $company): bool
    {
        return PlatformRole::enabled() && $company->platform_status !== 'vendor';
    }

    /** গ্রাহকের মূল কোম্পানি — যার প্যাকেজে এটা খোলা; নিজেই মূল হলে নিজে */
    public function root(Company $company): Company
    {
        $parent = $company->platform_parent_id ?? null;
        if ($parent === null) {
            return $company;
        }

        return Company::query()->with('platformPlan')->find((int) $parent) ?? $company;
    }

    /** ⓘ প্ল্যাটফর্মের কর্মী আর প্ল্যাটফর্মের সুপার অ্যাডমিন — সীমা তাঁদের থামায় না */
    private function exempt(mixed $user): bool
    {
        return $user instanceof User && PlatformRole::of($user) !== null;
    }

    /** @param  array{used: int, max: int|null}  $l */
    private function isNear(array $l): bool
    {
        return $l['max'] !== null && $l['max'] > 0 && $l['used'] * 5 >= $l['max'] * 4;
    }

    /** @param  array{used: int, max: int|null}  $l */
    private function tellTheOwners(Company $company, string $kind, array $l): void
    {
        $owners = app(OwnerSelfApproval::class)->ownersOf((int) $company->id);
        if ($owners === []) {
            return;
        }

        CompanyContext::forCompany((int) $company->id, function () use ($owners, $company, $kind, $l): void {
            $url = \Illuminate\Support\Facades\Route::has('system_admin.package') ? route('system_admin.package') : null;
            foreach ($owners as $owner) {
                app(NotificationService::class)->send(
                    $owner,
                    'platform.limit_near',
                    __('platform.limit_near.'.$kind, ['used' => $l['used'], 'max' => $l['max']]),
                    __('platform.subscription_note'),
                    $url,
                    evenToSelf: true,
                    // ⓘ প্রতিটা পেরোনো নিজের খবর — নিচে নেমে আবার পেরোলে আবার জানায়; একই মুহূর্তে দুবার নয়
                    key: 'limit_near.'.$company->id.'.'.$kind.'.'.now()->format('YmdHis'),
                );
            }
        });
    }

    private function used(Company $company, string $kind): int
    {
        return match ($kind) {
            'users' => DB::table('company_user')->join('users', 'users.id', '=', 'company_user.user_id')
                ->where('company_user.company_id', $company->id)->where('users.is_active', true)->whereNull('users.platform_role')->count(),
            'branches' => Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)->count(),
            // ⓘ মূল নিজে + তার প্যাকেজে খোলা চালু কোম্পানিগুলো
            'companies' => 1 + Company::query()->where('platform_parent_id', $company->id)->where('is_active', true)->count(),
            default => 0,
        };
    }
}
