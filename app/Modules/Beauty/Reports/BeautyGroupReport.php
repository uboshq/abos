<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Reports;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Models\UserDataScope;
use Carbon\CarbonImmutable;

/**
 * ⭐ বিউটি — গ্রুপের এক পাতা (মালিকের চূড়ান্ত পরিকল্পনা §13-82, লাইভের শর্ত "দুই ব্র্যান্ডের তথ্য আলাদা, গ্রুপের মালিক দুটোই দেখেন";
 *   CO ১৯ ডিসেম্বর ২০২৬): এক মালিকের যে কোম্পানিগুলোতে তাঁর বিউটি-রিপোর্টের চাবি আছে, প্রতিটা এক সারি, নিচে যোগ।
 * ⓘ সংখ্যা রিপোর্ট পাতার একই উৎস ([[BeautyReports::overview()]]) — প্রতিটা কোম্পানির নিজের প্রসঙ্গে, তাঁর নিজের শাখার নাগালে
 *   ([[GroupLedgerService]]-এর একই নিয়ম)। ⓘ কোম্পানির খাতা মেশে না — কেবল পাশাপাশি আর যোগ।
 */
final class BeautyGroupReport
{
    public const KEY = 'beauty.report.view';

    private const SUMS = ['service', 'product', 'billed', 'bills', 'booked', 'served', 'no_show', 'online', 'guests', 'new_guests'];

    /** @return array{companies: list<array<string, mixed>>, total: array<string, string|int>} */
    public function build(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $companies = $user->companies()->orderBy('companies.name_en')->get(['companies.id', 'companies.name_en', 'companies.name_bn'])
            ->filter(fn ($c): bool => $user->canInCompany((int) $c->id, self::KEY));
        $rows = [];
        $total = array_fill_keys(self::SUMS, 0);
        $total['service'] = $total['product'] = $total['billed'] = '0';

        foreach ($companies as $c) {
            $o = CompanyContext::forCompany((int) $c->id, function () use ($user, $from, $to): array {
                $reach = app(DataScope::class)->idsFor($user, UserDataScope::BRANCH);

                return app(BeautyReports::class)->overview($from, $to, $reach);
            });
            $row = ['id' => (int) $c->id, 'name' => (string) (app()->getLocale() === 'bn' && filled($c->name_bn) ? $c->name_bn : $c->name_en),
                'service' => $o['service'], 'product' => $o['product'], 'billed' => bcadd($o['service'], $o['product'], 4), 'bills' => (int) $o['bills'],
                'booked' => (int) $o['booked'], 'served' => (int) $o['served'], 'no_show' => (int) $o['no_show'], 'no_show_rate' => $o['no_show_rate'],
                'online' => (int) $o['online'], 'guests' => (int) $o['guests'], 'new_guests' => (int) $o['new_guests']];
            foreach (self::SUMS as $k) {
                $total[$k] = in_array($k, ['service', 'product', 'billed'], true) ? bcadd((string) $total[$k], (string) $row[$k], 4) : (int) $total[$k] + (int) $row[$k];
            }
            $rows[] = $row;
        }
        $total['no_show_rate'] = BeautyReports::percent((int) $total['no_show'], (int) $total['booked']);

        return ['companies' => $rows, 'total' => $total];
    }
}
