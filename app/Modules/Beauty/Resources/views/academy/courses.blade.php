{{-- ⭐ বিউটি একাডেমি — কোর্স ([[AcademyController::courses()]]) --}}
@php
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::academy.courses') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::academy.courses')" />
    <x-ui.errors />

    <section data-boxed data-academy-courses class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        @if ($courses->isEmpty())
            <p class="text-(--color-ink-muted)">{{ __('beauty::academy.no_courses') }}</p>
        @else
            <table class="ui-list w-full">
                <thead><tr><th>{{ __('beauty::academy.f.code') }}</th><th>{{ __('beauty::academy.f.name') }}</th><th class="num">{{ __('beauty::academy.f.hours') }}</th><th class="num">{{ __('beauty::academy.f.fee') }}</th><th class="num">{{ __('beauty::academy.f.installments') }}</th><th class="num">{{ __('beauty::academy.f.min_attendance') }}</th></tr></thead>
                <tbody>
                    @foreach ($courses as $c)
                        <tr><td>{{ $c->code }}</td><td>{{ $c->name }}</td><td class="num tabular-nums">{{ $c->hours ?? '—' }}</td><td class="num tabular-nums">{{ \App\Core\Support\Money::format((string) $c->fee) }}</td><td class="num tabular-nums">{{ $c->installments }}</td><td class="num tabular-nums">{{ $c->min_attendance }}%</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section data-boxed data-academy-new-course class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::academy.new_course') }}</h2>
        <form method="POST" action="{{ route('beauty.academy.courses.store') }}" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.code') }}</span><input name="code" required maxlength="30" value="{{ old('code') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.name') }}</span><input name="name" required maxlength="150" value="{{ old('name') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.hours') }}</span><input type="number" name="hours" min="1" value="{{ old('hours') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.fee') }}</span><input name="fee" required inputmode="decimal" value="{{ old('fee') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.installments') }}</span><input type="number" name="installments" min="1" max="24" required value="{{ old('installments', 1) }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.min_attendance') }}</span><input type="number" name="min_attendance" min="0" max="100" step="0.01" required value="{{ old('min_attendance', 80) }}" class="{{ $field }}"></label>
            <x-ui.select name="vat_rate_id" :label="__('beauty::academy.f.vat')" :options="$taxes" :selected="old('vat_rate_id')" placeholder="—" />
            <div class="sm:col-span-3"><x-ui.button type="submit" tone="primary">{{ __('beauty::academy.save') }}</x-ui.button></div>
        </form>
    </section>
</x-layouts.app>
