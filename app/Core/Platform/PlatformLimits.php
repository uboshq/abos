<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Models\Branch;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ প্ল্যানের সীমা — মানুষ আর শাখা (পরিকল্পনা ১৩ ডিসেম্বর ২০২৬, ধাপ ক): ৮০%-এ জানান, ১০০%-এ বাংলায় থামা।
 *
 * ⓘ সীমা আসে কোম্পানির নিজের ঘর থেকে (`companies.max_*`, প্ল্যাটফর্ম আলাদা করে বাড়ালে), না থাকলে প্ল্যান থেকে; দুইটাই খালি = সীমা নেই।
 * ⛔ কেবল যেখানে প্ল্যাটফর্ম চালু (`ABOS_PLATFORM`) — Adi-র নিজের ইনস্টলে কোনো সীমা নেই, আর প্ল্যাটফর্মের নিজের (vendor) কোম্পানিতেও নয়।
 * ⓘ কিছু সরানো হয় না: সীমা নামালে যাঁরা আছেন তাঁরা থাকেন, কেবল নতুন যোগ থামে।
 */
final class PlatformLimits
{
    public const KINDS = ['users', 'branches'];

    /** @return array{used: int, max: int|null} */
    public function of(Company $company, string $kind): array
    {
        $max = $company->{'max_'.$kind} ?? $company->platformPlan?->{'max_'.$kind};

        return ['used' => $this->used($company, $kind), 'max' => $max === null ? null : (int) $max];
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
            if ($l['max'] !== null && $l['max'] > 0 && $l['used'] * 5 >= $l['max'] * 4) {
                $out[$kind] = $l;
            }
        }

        return $out;
    }

    /**
     * ⛔ আরো `$adding`টা যোগ করলে সীমা পেরোয় → ঘরের পাশে বাংলায় থামা।
     *
     * @throws ValidationException
     */
    public function assertRoom(Company $company, string $kind, string $field, int $adding = 1): void
    {
        if (! $this->applies($company)) {
            return;
        }

        $l = $this->of($company, $kind);
        if ($l['max'] !== null && $l['max'] < $l['used'] + $adding) {
            throw ValidationException::withMessages([$field => __('platform.limit_reached.'.$kind, ['max' => $l['max'], 'company' => $company->name()])]);
        }
    }

    private function applies(Company $company): bool
    {
        return PlatformRole::enabled() && $company->platform_status !== 'vendor';
    }

    private function used(Company $company, string $kind): int
    {
        return match ($kind) {
            'users' => DB::table('company_user')->join('users', 'users.id', '=', 'company_user.user_id')
                ->where('company_user.company_id', $company->id)->where('users.is_active', true)->whereNull('users.platform_role')->count(),
            'branches' => Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)->count(),
            default => 0,
        };
    }
}
