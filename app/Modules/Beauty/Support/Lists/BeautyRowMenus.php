<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\Support\RowMenu;

/**
 * ⭐ বিউটির তালিকাগুলোর সারির "অ্যাকশন ⋮" মেনু (মালিকের আদেশ, 19 ডিসেম্বর 2026: "কোনো তালিকাতেই নাই")।
 * ⓘ একই তিন ভাগ যা গ্রাহক-তালিকায় ([[x-ui.row-actions]]) — দেখা · কাজ; যা করা যায় না তা ধূসর, কারণসহ ('off')।
 * ⓘ সারির ভেতরের বোতাম এখন এই মেনুতে; পাতা [[beauty::partials.row-menu]] দিয়ে আঁকে।
 */
final class BeautyRowMenus
{
    /**
     * মাথা + দেখা (দেখুন, প্রিভিউ, ইতিহাস) + কাজ।
     *
     * @param  list<array<string, mixed>>  $work
     * @return list<array<string, mixed>>
     */
    public static function build(string $head, string $state, ?string $viewUrl, ?string $historyQ, array $work): array
    {
        $items = [RowMenu::head($head, $state)];
        foreach (RowMenu::look($viewUrl, $historyQ, 'beauty') as $item) {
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

    /** সম্পাদনা — চাবি না থাকলে ধূসর */
    public static function edit(string $url, bool $can): array
    {
        return ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => $url, 'off' => $can ? null : __('core.row_menu.why_no_key')];
    }

    /** চালু/বন্ধ — এক চাপে উল্টায়, ইতিহাসে থাকে */
    public static function toggle(string $url, bool $active, bool $can): array
    {
        return ['label' => __($active ? 'beauty::list.action.deactivate' : 'beauty::list.action.activate'), 'icon' => $active ? 'pause' : 'play',
            'url' => $url, 'method' => 'post', 'tone' => $active ? 'danger' : null,
            'confirm' => $active ? __('beauty::list.action.deactivate_confirm') : null,
            'off' => $can ? null : __('core.row_menu.why_no_key')];
    }

    /** মুছুন — মাস্টার মোছা হয় না: পুরনো বুকিং আর বিল তার নাম ধরে রাখে; বন্ধ করাই পথ */
    public static function deleteKept(): array
    {
        return ['label' => __('beauty::list.action.delete'), 'icon' => 'trash', 'tone' => 'danger', 'off' => __('beauty::list.why.kept')];
    }

    public static function state(bool $active): string
    {
        return __($active ? 'beauty::list.state.on' : 'beauty::list.state.off');
    }
}
