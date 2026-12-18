@php
    use App\Modules\Service\Models\Technician;

    $skills = old('skills', $technician->skills ?? []);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.technician') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.technician')" />

    <form method="POST" action="{{ $technician->exists ? route('service.technician.update', ['technician' => $technician->id]) : route('service.technician.store') }}">
        @csrf
        @if ($technician->exists) @method('PUT') @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.select name="user_id" :label="__('service::field.user')" :options="$users" :selected="old('user_id', $technician->user_id)" placeholder="—" required />
                <x-ui.select name="branch_id" :label="__('service::field.branch')" :options="$branches" :selected="old('branch_id', $technician->branch_id)" placeholder="—" />
                <x-ui.field name="bench" :label="__('service::field.bench')" :value="old('bench', $technician->bench)" />
                {{-- ⭐ ফাঁক ৬০ — ছুটি (শেষ দিনসহ); খালি = কাজে আছেন --}}
                <x-ui.field type="date" name="off_until" :label="__('service::field.off_until')" :value="old('off_until', $technician->off_until?->format('Y-m-d'))" />
                {{-- ⭐ ফাঁক ১২২ — গ্রেড; হার সেটিংসে (১০০%-এর নিচে নয়) --}}
                <x-ui.select name="grade" :label="__('service::field.grade')" :options="collect(Technician::GRADES)->mapWithKeys(fn ($g) => [$g => __('service::field.grade_is.'.$g)])->all()" :selected="old('grade', $technician->grade ?? 'standard')" />
                <x-ui.field name="daily_target" type="number" min="1" max="200" :label="__('service::field.daily_target')" :value="old('daily_target', $technician->daily_target ?? '')" />
                <x-ui.field name="max_visits_per_day" type="number" min="1" max="30" :label="__('service::field.max_visits_per_day')" :value="old('max_visits_per_day', $technician->max_visits_per_day ?? '')" />{{-- ⭐ ফাঁক ৩৩৬ --}}
            </div>
            {{-- ⭐ ফাঁক ৩৩৭ — কাজের দিন; কোনোটা না বাছলে সব দিন --}}
            <fieldset class="mt-3" data-work-days>
                <legend class="text-sm font-medium">{{ __('service::field.work_days') }}</legend>
                <div class="flex flex-wrap gap-3">
                    @foreach (range(1, 7) as $d)
                        <label class="flex min-h-(--spacing-touch) items-center gap-1 text-sm"><input type="checkbox" name="work_days[]" value="{{ $d }}" class="size-4" @checked(in_array($d, array_map('intval', (array) old('work_days', $technician->work_days ?? [])), true))> {{ __('service::field.weekday_is.'.$d) }}</label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="mt-3">
                <legend class="mb-1 font-semibold">{{ __('service::field.skills') }}</legend>
                <div class="flex flex-wrap gap-x-4">
                    @foreach (Technician::SKILLS as $skill)
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                                <input type="checkbox" name="skills[]" value="{{ $skill }}" @checked(in_array($skill, $skills, true))
                                       class="size-4 rounded-(--radius-field) border-(--color-border)">
                                {{ __('service::field.skill_is.'.$skill) }}
                            </label>
                            {{-- ⭐ ফাঁক ৯৮ — সনদের শেষ দিন (খালি = মেয়াদ নেই) --}}
                            <label class="flex items-center gap-1 text-xs text-(--color-ink-muted)" data-skill-until="{{ $skill }}">{{ __('service::field.skill_valid_until') }}
                                <input type="date" name="skill_valid_until[{{ $skill }}]" value="{{ old('skill_valid_until.'.$skill, $technician->skillUntil($skill)?->format('Y-m-d')) }}"
                                       class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                            </label>
                        </div>
                    @endforeach
                </div>
            </fieldset>

            <label class="mt-2 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $technician->is_active ?? true))
                       class="size-4 rounded-(--radius-field) border-(--color-border)">
                {{ __('service::field.active') }}
            </label>
        </section>

        <x-ui.form-actions :cancel="route('service.technician.index')" />
    </form>
</x-layouts.app>
