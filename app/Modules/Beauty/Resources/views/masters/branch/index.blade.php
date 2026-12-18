{{-- ⭐ বিউটি B1 — শাখার প্রোফাইল-তালিকা ([[BranchProfileController::index()]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $days = fn ($p) => $p === null ? 0 : count(array_filter(array_intersect_key(json_decode((string) $p->getRawOriginal('opens'), true) ?: [], array_flip(['0', '1', '2', '3', '4', '5', '6']))));
    $columns = [
        ['key' => 'name', 'label' => __('beauty::master.branch_word'), 'width' => '14rem', 'render' => fn ($b) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.branch.edit', $b->public_id)).'">'.e($b->name()).'</a>')],
        ['key' => 'brand', 'label' => __('beauty::master.brand'), 'width' => '9rem', 'render' => fn ($b) => $brands->get($profiles->get($b->id)?->brand_id)?->name_en],
        ['key' => 'days', 'label' => __('beauty::master.branch.open_days'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($b) => $profiles->has($b->id) ? (string) $days($profiles->get($b->id)) : __('beauty::master.branch.not_set')],
        ['key' => 'online', 'label' => __('beauty::master.branch.online_window'), 'width' => '12rem', 'render' => fn ($b) => $profiles->has($b->id)
            ? __('beauty::master.branch.window', ['lead' => $profiles->get($b->id)->booking_lead_min, 'days' => $profiles->get($b->id)->booking_horizon_days]) : null],
        ['key' => 'female', 'label' => __('beauty::master.branch.female_only'), 'width' => '7rem', 'render' => fn ($b) => $profiles->get($b->id)?->female_only ? '✓' : null],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.branches') }}</x-slot:title>
    <p class="mb-3 text-sm"><a href="{{ route('beauty.book_now') }}" class="text-(--color-link) hover:underline" data-book-now-page>{{ __('beauty::online.title') }} →</a></p>
    <div data-boxed data-branch-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('beauty::menu.branches')" :count="(string) $rows->total()" :columns="$columns" />
        <x-ui.table :empty="__('beauty::master.nothing_yet')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$rows" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
