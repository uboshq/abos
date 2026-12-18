{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — মান-পরিদর্শন: চেকলিস্ট আর পরিদর্শনের তালিকা ([[FranchiseOpsController::inspectionsIndex()]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $tone = fn ($s) => bccomp((string) $s, '80', 2) >= 0 ? 'success' : (bccomp((string) $s, '60', 2) >= 0 ? 'pending' : 'danger');
    $columns = [
        ['key' => 'inspected_at', 'label' => __('beauty::franchise.insp.f.inspected_at'), 'width' => '8rem',
         'render' => fn ($i) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.franchise.inspection', ['inspection' => $i->id])).'">'.e($i->inspected_at?->format('d/m/Y')).'</a>')],
        ['key' => 'branch', 'label' => __('beauty::franchise.insp.f.branch'), 'width' => '13rem', 'render' => fn ($i) => $branches[(int) $i->branch_id] ?? '#'.$i->branch_id],
        ['key' => 'checklist', 'label' => __('beauty::franchise.insp.f.checklist'), 'width' => '13rem', 'render' => fn ($i) => $i->checklist?->name],
        ['key' => 'score', 'label' => __('beauty::franchise.insp.f.score'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($i) => (string) $i->score],
        ['key' => 'note', 'label' => __('beauty::franchise.insp.f.note'), 'width' => '16rem', 'render' => fn ($i) => $i->note ?: '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::franchise.insp.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::franchise.insp.title')" />

    {{-- চেকলিস্ট --}}
    <section data-boxed data-checklists class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="font-semibold">{{ __('beauty::franchise.insp.checklists') }}</h2>
        <table class="ui-list mt-2 w-full">
            <tbody>
                @forelse ($checklists as $c)
                    <tr class="border-t border-(--color-border)" data-checklist="{{ $c->id }}">
                        <td class="font-medium">{{ $c->name }} @unless ($c->active)<x-ui.badge tone="draft">{{ __('beauty::franchise.insp.off') }}</x-ui.badge>@endunless</td>
                        <td class="text-(--color-ink-muted)">{{ __('beauty::franchise.insp.questions', ['n' => count((array) $c->items)]) }}</td>
                        <td class="text-end">
                            @can('beauty.inspection.manage')
                                @if ($c->active)
                                    <x-ui.button tone="primary" :href="route('beauty.franchise.inspections.create', ['checklist' => $c->id])" data-inspect>{{ __('beauty::franchise.insp.start') }}</x-ui.button>
                                @endif
                                <form method="POST" action="{{ route('beauty.franchise.checklists.toggle', ['checklist' => $c->id]) }}" class="print-hide inline">
                                    @csrf
                                    <button type="submit" class="text-(--color-link) hover:underline">{{ $c->active ? __('beauty::franchise.insp.switch_off') : __('beauty::franchise.insp.switch_on') }}</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td class="text-(--color-ink-muted)">{{ __('beauty::franchise.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$checklists" />
        @can('beauty.inspection.manage')
            <details class="print-hide mt-2" @if ($errors->has('items') || $errors->has('name')) open @endif>
                <summary class="cursor-pointer">{{ __('beauty::franchise.insp.new_checklist') }}</summary>
                <form method="POST" action="{{ route('beauty.franchise.checklists.store') }}" data-checklist-form class="mt-2 grid max-w-xl gap-2">
                    @csrf
                    <x-ui.field name="name" :label="__('beauty::franchise.insp.f.name')" :value="old('name')" maxlength="120" required />
                    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.insp.items') }}</span>
                        <textarea name="items" rows="6" maxlength="5000" required class="{{ $field }}">{{ old('items') }}</textarea>
                        <span class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.insp.items_hint') }}</span></label>
                    <div><x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.insp.new_checklist') }}</x-ui.button></div>
                </form>
            </details>
        @endcan
    </section>

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-ui.select name="branch" :label="__('beauty::franchise.insp.f.branch')" :selected="$branch ?: null" placeholder="—" :options="$branches" />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.show') }}</x-ui.button>
        </form>
        @if ($rows->total() > 0)
            <x-ui.badge :tone="$tone($average)" data-inspection-average>{{ __('beauty::franchise.insp.average', ['score' => $average]) }}</x-ui.badge>
        @endif
    </div>

    <div data-boxed data-inspection-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" class="contents">
            <input type="hidden" name="branch" value="{{ $branch ?: '' }}">
            <x-ui.toolbar :title="__('beauty::franchise.insp.title')" :count="(string) $rows->total()" :columns="$columns" :search-placeholder="__('beauty::franchise.insp.search')" />
        </form>
        <x-ui.table :empty="$q ? __('core.empty.no_results') : __('beauty::franchise.insp.empty')"
                    :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
