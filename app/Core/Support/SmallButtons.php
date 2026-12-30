<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ছোট বোতামের ধরন — `x-ui.button`-এর `size` আর `tone` ([[resources/views/components/ui/button.blade.php]])।
 *
 * ⓘ এখানে, Blade-এ নয়: কম্পোনেন্ট আর তার পাহারা ([[ASmallButtonIsWrittenOnceTest]]) একই তালিকা পড়ে।
 */
final class SmallButtons
{
    /** @var array<string, array<string, string>> */
    public const CLASSES = [
        'sm' => [
            'secondary' => 'rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm',
            'primary' => 'rounded-(--radius-field) bg-(--color-brand-500) px-3 py-1.5 text-sm text-white',
            'ghost' => 'rounded-(--radius-field) px-2 py-1 text-(--color-ink-muted) hover:bg-(--color-surface-hover)',
            'danger' => 'rounded-(--radius-field) border border-(--color-danger) px-3 py-1.5 text-sm text-(--color-danger)',
        ],
        'link' => [
            'secondary' => 'text-(--color-link) hover:underline',
            'danger' => 'text-(--color-danger) hover:underline',
        ],
        'icon' => [
            'ghost' => 'grid size-8 place-items-center rounded-(--radius-field) text-(--color-ink-muted) hover:bg-(--color-surface-hover)',
        ],
    ];
}
