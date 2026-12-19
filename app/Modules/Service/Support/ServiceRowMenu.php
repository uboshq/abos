<?php

declare(strict_types=1);

namespace App\Modules\Service\Support;

use App\Core\Support\RowMenu;

/**
 * ⭐ সার্ভিসের সারির "অ্যাকশন ▾" (⋮) — মাথা (নম্বর · অবস্থা), দেখা/ইতিহাস, তারপর কাজ; ভেতরটা [[RowMenu]]-এর একই ছাঁচ।
 *
 * ⓘ মালিকের আদেশ, 19 Dec 2026 — প্রতিটা তালিকার ডানে "অ্যাকশন" আর ⋮ ([[\Tests\Feature\Architecture\EveryServiceListHasItsFilterBarAndActionMenuTest]])।
 */
final class ServiceRowMenu
{
    /**
     * @param  list<array<string, mixed>|null>  $work  null বাদ — শর্তের কাজ (`$can ? [...] : null`)
     * @return list<array<string, mixed>>
     */
    public static function build(string $head, string $state, ?string $viewUrl, ?string $historyQ, array $work = []): array
    {
        $items = [RowMenu::head($head, $state)];
        foreach (RowMenu::look($viewUrl, $historyQ, 'service') as $item) {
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
     * কাজের (জব কার্ড) সারির মেনু — দেখা, ইতিহাস, স্লিপ আর ট্যাগ ছাপা; কাজ, RMA, পিকআপ, গ্রাহকের কাজ — সব তালিকায় একই।
     *
     * @param  list<array<string, mixed>|null>  $work
     */
    public static function job(\App\Modules\Service\Models\JobCard $job, array $work = []): \Illuminate\Contracts\View\View
    {
        return self::render(self::build((string) $job->document_no, __('service::field.state_is.'.$job->status), route('service.job.show', ['job' => $job->id]), (string) $job->document_no, [
            ['label' => __('service::field.print_slip'), 'icon' => 'printer', 'url' => route('service.job.slip', ['job' => $job->id]), 'blank' => true],
            ['label' => __('service::field.print_tag'), 'icon' => 'printer', 'url' => route('service.job.tag', ['job' => $job->id]), 'blank' => true],
            ...$work,
        ]));
    }

    /**
     * দেখার পাতার মাথার "⋯" মেনু (x-ui.page-header :more) — পাতার নিজের কাজ (ছাপা, বদল), তারপর ইতিহাস (কে কী কখন বদলেছেন, অনুমতি থাকলে)।
     *
     * @param  list<array<string, mixed>|null>  $work
     * @return list<array<string, mixed>>
     */
    public static function more(?string $historyQ, array $work = []): array
    {
        $items = array_values(array_filter($work));
        foreach (array_slice(RowMenu::look(null, $historyQ, 'service'), 1) as $item) {
            $items[] = $item;
        }

        return $items;
    }

    /** তালিকার `:row-menu` — সারির মেনু আঁকা ([[service::partials.row-menu]]) */
    public static function render(array $items): \Illuminate\Contracts\View\View
    {
        return view('service::partials.row-menu', ['items' => $items]);
    }
}
