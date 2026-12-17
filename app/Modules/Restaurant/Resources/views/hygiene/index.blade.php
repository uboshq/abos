{{-- ⭐ পরিচ্ছন্নতা ও স্বাস্থ্যবিধি ([[HygieneController]]) — উপরে নতুন মাপ, নিচে দিনের খাতা; খাতা বদলায় না --}}
@php
    use App\Modules\Restaurant\Models\HygieneCheck;
    use Illuminate\Support\HtmlString;

    $areas = collect(HygieneCheck::AREAS)->mapWithKeys(fn ($a) => [$a => __('restaurant::screen.hy_area_is.'.$a)])->all();
    $columns = [
        ['key' => 'checked_at', 'label' => __('restaurant::screen.hy_when'), 'width' => '6rem', 'render' => fn ($c) => $c->checked_at->format('H:i')],
        ['key' => 'area', 'label' => __('restaurant::screen.hy_area'), 'width' => '12rem', 'render' => fn ($c) => __('restaurant::screen.hy_area_is.'.$c->area)],
        ['key' => 'spot', 'label' => __('restaurant::screen.hy_spot'), 'width' => '9rem'],
        ['key' => 'reading', 'label' => __('restaurant::screen.hy_reading'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($c) => $c->reading === null ? null : rtrim(rtrim((string) $c->reading, '0'), '.').'°'],
        ['key' => 'passed', 'label' => __('restaurant::screen.hy_result'), 'width' => '8rem', 'render' => fn ($c) => new HtmlString('<span class="rounded-(--radius-field) px-1.5 py-0.5 text-xs '
            .($c->passed ? 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)' : 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)').'">'
            .e(__($c->passed ? 'restaurant::screen.hy_ok' : 'restaurant::screen.hy_fail')).'</span>')],
        ['key' => 'action_taken', 'label' => __('restaurant::screen.hy_action'), 'width' => '14rem'],
        ['key' => 'branch', 'label' => __('restaurant::screen.branch'), 'width' => '8rem', 'render' => fn ($c) => $c->branch?->name()],
        ['key' => 'by', 'label' => __('restaurant::screen.hy_by'), 'width' => '8rem', 'render' => fn ($c) => $c->checker?->name],
    ];
    $isToday = $day->isToday();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.hygiene') }}</x-slot:title>
    @include('restaurant::partials.saved')

    @can('restaurant.hygiene.record')
        <form method="POST" action="{{ route('restaurant.hygiene.store') }}" class="mb-4">
            @csrf
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-1 font-semibold">{{ __('restaurant::screen.hy_title_add') }}</h2>
                <p class="mb-3 text-xs text-(--color-text-muted)">{{ __('restaurant::screen.hy_limits') }}</p>
                <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <x-ui.select name="area" :label="__('restaurant::screen.hy_area')" :options="$areas" :selected="old('area', 'fridge')" />
                    <x-ui.field name="spot" :label="__('restaurant::screen.hy_spot')" :value="old('spot')" />
                    <x-ui.select name="branch_id" :label="__('restaurant::screen.branch')" :options="$branches" :selected="old('branch_id')" placeholder="—" />
                    <x-ui.field name="reading" type="number" step="0.1" numeric :label="__('restaurant::screen.hy_reading')" :value="old('reading')" />
                    <label class="flex min-h-(--spacing-touch) items-end gap-2 pb-2 text-sm">
                        <input type="checkbox" name="passed" value="1" @checked(old('passed', true)) class="size-4">
                        {{ __('restaurant::screen.hy_passed') }}
                    </label>
                    <x-ui.field name="action_taken" :label="__('restaurant::screen.hy_action')" :value="old('action_taken')" />
                </div>
                <div class="mt-3"><x-ui.button type="submit" tone="primary" icon="check">{{ __('restaurant::screen.hy_record') }}</x-ui.button></div>
            </section>
        </form>
    @endcan

    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" class="contents">
            <x-ui.toolbar :title="__('restaurant::menu.hygiene').' · '.$day->format('d/m/Y')"
                          :count="$isToday ? __('restaurant::screen.hy_today', ['done' => $checks->count(), 'want' => $perDay]) : (string) $checks->count()"
                          :columns="$columns">
                <x-slot:actions>
                    <input type="date" name="day" value="{{ $day->toDateString() }}" max="{{ now()->toDateString() }}" aria-label="{{ __('restaurant::screen.hy_day') }}"
                           class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm" data-submit-on-change>
                    <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                        <input type="checkbox" name="failed" value="1" @checked(request()->boolean('failed')) class="size-4" data-submit-on-change>
                        {{ __('restaurant::screen.hy_only_failed') }}
                    </label>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="__('restaurant::screen.hy_none')" :rows="$checks" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
</x-layouts.app>
