<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

use App\Core\Support\RowMenu;

/**
 * ⭐ ডিজিটাল কমার্সের সারির "অ্যাকশন ▾" (⋮) — মাথা (নম্বর · অবস্থা), দেখা/ইতিহাস, তারপর কাজ; ভেতরটা [[RowMenu]]-এর একই ছাঁচ।
 *
 * ⓘ মালিকের আদেশ, 19 Dec 2026 — প্রতিটা তালিকার ডানে "অ্যাকশন" আর ⋮ ([[\Tests\Feature\Architecture\EveryCommerceListHasItsFilterBarAndActionMenuTest]])।
 */
final class CommerceRowMenu
{
    /**
     * @param  list<array<string, mixed>|null>  $work  null বাদ — শর্তের কাজ (`$can ? [...] : null`)
     * @return list<array<string, mixed>>
     */
    public static function build(string $head, string $state, ?string $viewUrl, ?string $historyQ, array $work = []): array
    {
        $items = [RowMenu::head($head, $state)];
        foreach (RowMenu::look($viewUrl, $historyQ, 'commerce') as $item) {
            $items[] = $item;
        }

        $work = array_values(array_filter($work));
        if ($work !== []) {
            $items[] = RowMenu::group('work');
            foreach ($work as $item) {
                $item['peek'] ??= false;
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * build আর render একসাথে — তালিকার `:row-menu="fn ($r) => CommerceRowMenu::menu(...)"`
     *
     * @param  list<array<string, mixed>|null>  $work
     */
    public static function menu(string $head, string $state, ?string $viewUrl, ?string $historyQ, array $work = []): \Illuminate\Contracts\View\View
    {
        return self::render(self::build($head, $state, $viewUrl, $historyQ, $work));
    }

    /** তালিকার `:row-menu` — সারির মেনু আঁকা ([[commerce::partials.row-menu]]) */
    public static function render(array $items): \Illuminate\Contracts\View\View
    {
        return view('commerce::partials.row-menu', ['items' => $items]);
    }
}
