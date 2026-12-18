{{-- ⭐ বিউটি B1 — কর্মী-তালিকা ([[ProfessionalController::index()]]); সার্টিফিকেট ফুরোনোর আগে সতর্কতা --}}
@php
    use Illuminate\Support\Carbon;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'display_name', 'label' => __('beauty::master.professional.name'), 'width' => '14rem', 'render' => fn ($p) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.professional.edit', $p->public_id)).'">'.e($p->display_name).'</a>')],
        ['key' => 'tier', 'label' => __('beauty::master.tier'), 'width' => '7rem', 'render' => fn ($p) => __('beauty::calendar.tier.'.$p->tier)],
        ['key' => 'engagement', 'label' => __('beauty::master.professional.engagement'), 'width' => '8rem', 'render' => fn ($p) => __('beauty::master.engagement.'.$p->engagement)],
        ['key' => 'home_branch_id', 'label' => __('beauty::master.branch_word'), 'width' => '9rem', 'render' => fn ($p) => $branches->get($p->home_branch_id)?->name()],
        ['key' => 'skills', 'label' => __('beauty::master.professional.skills'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($p) => (string) ($skillCount[$p->id] ?? 0)],
        ['key' => 'cert', 'label' => __('beauty::master.professional.cert_until'), 'width' => '9rem', 'render' => fn ($p) => isset($expiring[$p->id])
            ? new HtmlString('<span class="font-semibold text-(--color-danger)" data-cert-expiring>'.e(Carbon::parse((string) $expiring[$p->id])->format('d/m/Y')).'</span>') : null],
        ['key' => 'flags', 'label' => __('beauty::master.service.flags'), 'width' => '10rem', 'render' => fn ($p) => implode(' · ', array_filter([
            $p->online_visible ? __('beauty::master.service.online') : null,
            $p->user_id ? __('beauty::master.professional.has_login') : null,
            $p->active ? null : __('beauty::master.inactive'),
        ]))],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.professionals') }}</x-slot:title>
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    <div data-boxed data-professional-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('beauty::menu.professionals')" :count="(string) $rows->total()" :columns="$columns">
            <x-slot:actions>
                @if ($canEdit)
                    <x-ui.button tone="primary" icon="plus" :href="route('beauty.professional.create')">{{ __('beauty::master.professional.new') }}</x-ui.button>
                @endif
            </x-slot:actions>
        </x-ui.toolbar>
        <x-ui.table :empty="__('beauty::master.professional.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$rows" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
