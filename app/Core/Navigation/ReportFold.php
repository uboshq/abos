<?php

declare(strict_types=1);

namespace App\Core\Navigation;

use Illuminate\Support\Facades\Route;

/**
 * ⭐ মডিউলের মেনুতে এক ভাঁজ করা "রিপোর্ট" — ভিতরে ঐ মডিউলের সব রিপোর্ট, ভাগ করে।
 *
 * মালিক, ৩০ ডিসেম্বর ২০২৬: "প্রত্যেকটা মডিউলে ওই মেনু বারেই সবগুলো রিপোর্ট থাকবে … শুধুমাত্র রিপোর্ট লিখে রিপোর্টের ভিতরে এটা
 *   ফোল্ড করা থাকবে … আর রিপোর্ট সেন্টারে সকল ধরনের রিপোর্টই থাকবে"।
 *
 * ⓘ মেনু ([[shell.sidebar]]) আর রিপোর্ট সেন্টার ([[ReportCenterController]]) — দুটোই এখান থেকে জানে কোন সারি রিপোর্ট আর কোন ভাগে,
 *   তাই দুই জায়গা কখনো দুই কথা বলে না। সারিগুলো আসে [[MenuBuilder::forUser()]] থেকে: চাবি আর সুইচ আগেই ছাঁকা।
 * ⓘ মডিউলের সারি নিজে বলতে পারে — `report_fold` => false: রিপোর্টের দলে লেখা, কিন্তু কাজের পর্দা (লক্ষ্য বসানো, দিন বন্ধ) — মেনুতে নিজের
 *   জায়গাতেই থাকে; true: অন্য দলে লেখা একটা রিপোর্ট — ভাঁজে আসে।
 */
final class ReportFold
{
    public const CENTER = 'reports.center';

    public static function isReport(array $row, string $group): bool
    {
        if (($row['route'] ?? null) === self::CENTER || ($row['url'] ?? null) === null || ($row['planned'] ?? false)) {
            return false;
        }

        $said = $row['report_fold'] ?? null;

        return is_bool($said) ? $said : self::inReportsGroup($group);
    }

    /** দলটা কি রিপোর্টের — অতিথি মডিউলের দলের চাবি `অতিথি:দল` ([[MenuBuilder::settleGuestsIntoTheirHosts()]]) */
    public static function inReportsGroup(string $group): bool
    {
        return $group === 'reports' || str_ends_with($group, ':reports');
    }

    /**
     * একটা সারি কোন ভাগে — সারির `report_group`, না বললে অতিথির নিজের নামে, নইলে মডিউলের নামে।
     *
     * @param  array<string, mixed>  $entry
     * @param  array<string, mixed>  $row
     * @return array{0: string, 1: string} ভাগের চাবি, শিরোনাম
     */
    public static function bucketOf(array $entry, string $group, array $row): array
    {
        $name = $row['report_group'] ?? null;

        if (is_string($name) && $name !== '') {
            return [$entry['code'].'.'.$name, (string) __('report_center.groups.'.$name)];
        }

        $guest = strstr($group, ':', true);

        if ($guest !== false) {
            return [$entry['code'].'.'.$guest, (string) ($entry['guest_labels'][$guest] ?? $entry['label'])];
        }

        return [(string) $entry['code'], (string) $entry['label']];
    }

    /**
     * ভাঁজটা — null মানে এই মানুষের এই মডিউলে কোনো রিপোর্ট নেই, মেনু যেমন ছিল।
     *
     * @param  array<string, mixed>  $entry  মেনুর একটা মডিউল
     * @param  list<array<string, mixed>>  $menu  পুরো মেনু — অন্য মডিউলের রিপোর্ট দেখানো তালিকার জন্য (`report_catalogue`)
     * @return array{url: ?string, here: bool, active: bool, sections: list<array{code: string, title: string, rows: list<array<string, mixed>>}>, groups: array<string, list<array<string, mixed>>>}|null
     */
    public static function of(array $entry, array $menu = []): ?array
    {
        $buckets = [];
        $left = [];
        $active = false;

        foreach ($entry['groups'] as $group => $rows) {
            foreach ($rows as $row) {
                if (($row['route'] ?? null) === self::CENTER) {
                    continue;
                }

                if (! self::isReport($row, (string) $group)) {
                    $left[$group][] = $row;

                    continue;
                }

                self::put($buckets, $entry, (string) $group, $row);
                $active = $active || ($row['active'] ?? false);
            }
        }

        foreach ($entry['center'] ?? [] as $group => $rows) {
            foreach ($rows as $row) {
                if (self::isReport($row, (string) $group)) {
                    self::put($buckets, $entry, (string) $group, $row);
                    $active = $active || ($row['active'] ?? false);
                }
            }
        }

        foreach (self::fromCatalogue(self::catalogueOf($entry), $menu) as $code => $bucket) {
            $buckets[$entry['code'].'.'.$code] = $bucket;
        }

        if ($buckets === []) {
            return null;
        }

        $sections = [];
        foreach ($buckets as $code => $bucket) {
            $sections[] = ['code' => (string) $code, 'title' => $bucket['title'], 'rows' => array_values($bucket['rows'])];
        }

        $here = request()->routeIs(self::CENTER) && request()->query('module') === $entry['code'];

        return [
            'url' => Route::has(self::CENTER) ? route(self::CENTER, ['module' => $entry['code']]) : null,
            'here' => $here,
            'active' => $active || $here,
            'sections' => $sections,
            'groups' => $left,
        ];
    }

    /**
     * ⓘ এক ঠিকানা এক ভাগে একবারই
     *
     * @param  array<string, array{title: string, rows: array<string, array<string, mixed>>}>  $buckets
     * @param  array<string, mixed>  $entry
     * @param  array<string, mixed>  $row
     */
    private static function put(array &$buckets, array $entry, string $group, array $row): void
    {
        [$code, $title] = self::bucketOf($entry, $group, $row);
        $buckets[$code] ??= ['title' => $title, 'rows' => []];
        // ⓘ দুই মডিউলে থাকা সারির ঠিকানায় `_via` লেজ ([[MenuBuilder::keepTheHost()]]) — সেটা ছাড়া মেলানো
        $buckets[$code]['rows'][(string) preg_replace('/[?&]_via=[a-z_]+$/', '', (string) $row['url'])] ??= $row;
    }

    /**
     * মডিউলের সারিতে লেখা `report_catalogue` ক্লাস, না থাকলে নাল।
     *
     * @param  array<string, mixed>  $entry
     */
    public static function catalogueOf(array $entry): ?string
    {
        foreach ([...array_values($entry['groups']), ...array_values($entry['center'] ?? [])] as $rows) {
            foreach ($rows as $row) {
                if (is_string($row['report_catalogue'] ?? null)) {
                    return $row['report_catalogue'];
                }
            }
        }

        return null;
    }

    /**
     * ⭐ যে মডিউল অন্য মডিউলের রিপোর্ট নিজের ভাগে সাজিয়ে দেখায় (রিটেইল) — তার তালিকার ক্লাস সারিতেই লেখা (`report_catalogue`), তাই কোর
     *   কোনো মডিউলের নাম জানে না।
     *
     * @param  list<array<string, mixed>>  $menu
     * @return array<string, array{title: string, rows: list<array<string, mixed>>}>
     */
    public static function fromCatalogue(mixed $catalogue, array $menu): array
    {
        if (! is_string($catalogue) || ! is_callable([$catalogue, 'forMenu'])) {
            return [];
        }

        $out = [];
        foreach ($catalogue::forMenu($menu, false) as $group) {
            $rows = [];
            foreach ($group['items'] as $item) {
                if (($item['url'] ?? null) !== null && strtok((string) $item['url'], '?') !== route(self::CENTER)) {
                    $rows[] = ['label' => (string) $item['label'], 'url' => (string) $item['url'], 'active' => false];
                }
            }
            if ($rows !== []) {
                $out[(string) $group['key']] = ['title' => (string) $group['title'], 'rows' => $rows];
            }
        }

        return $out;
    }
}
