{{-- ⭐ বিউটি একাডেমি — ব্যাচের তালিকা আর নতুন ব্যাচ ([[AcademyController::index()]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $columns = [
        ['key' => 'name', 'label' => __('beauty::academy.f.batch'), 'width' => '14rem',
         'render' => fn ($b) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.academy.batch', ['batch' => $b->public_id])).'">'.e($b->name).'</a>')],
        ['key' => 'course', 'label' => __('beauty::academy.f.course'), 'width' => '14rem', 'render' => fn ($b) => $b->course?->name],
        ['key' => 'starts_on', 'label' => __('beauty::academy.f.starts_on'), 'width' => '8rem', 'render' => fn ($b) => $b->starts_on?->format('d/m/Y')],
        ['key' => 'ends_on', 'label' => __('beauty::academy.f.ends_on'), 'width' => '8rem', 'render' => fn ($b) => $b->ends_on?->format('d/m/Y') ?? '—'],
        ['key' => 'students', 'label' => __('beauty::academy.f.students'), 'width' => '9rem', 'render' => fn ($b) => __('beauty::academy.seats', ['n' => (int) $b->students, 'cap' => (int) $b->capacity])],
        ['key' => 'state', 'label' => __('beauty::academy.f.state'), 'width' => '9rem', 'render' => fn ($b) => __('beauty::academy.state.'.$b->state)],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::academy.title') }}</x-slot:title>

    <x-ui.errors />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-academy-batches class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::academy.batches')" :count="(string) $rows->total()" :columns="$columns" :search="false"
                :sort="['recent' => __('beauty::lists.sort.recent'), 'oldest' => __('beauty::lists.sort.oldest'), 'name' => __('beauty::lists.sort.name')]" :facets="$filters" view>
                <x-slot:actions>
                    <x-ui.button tone="secondary" icon="book" :href="route('beauty.academy.courses')">{{ __('beauty::academy.courses') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::academy.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::batch($r)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>

    @if ($courses !== [])
        <section id="new-batch" data-boxed data-academy-new-batch class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('beauty::academy.new_batch') }}</h2>
            <form method="POST" action="{{ route('beauty.academy.batches.store') }}" class="grid gap-3 sm:grid-cols-3">
                @csrf
                <x-ui.select name="course_id" :label="__('beauty::academy.f.course')" :options="$courses" :selected="old('course_id', request('course'))" required />
                <x-ui.select name="branch_id" :label="__('beauty::academy.f.branch')" :options="$branches" :selected="old('branch_id', \App\Core\Support\CompanyContext::branchId())" required />
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.name') }}</span><input name="name" required maxlength="120" value="{{ old('name') }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.starts_on') }}</span><input type="date" name="starts_on" required value="{{ old('starts_on') }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.ends_on') }}</span><input type="date" name="ends_on" value="{{ old('ends_on') }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.capacity') }}</span><input type="number" name="capacity" min="1" max="500" required value="{{ old('capacity', 20) }}" class="{{ $field }}"></label>
                <x-ui.select name="trainer_id" :label="__('beauty::academy.f.trainer')" :options="$trainers" :selected="old('trainer_id')" placeholder="—" />
                <div class="sm:col-span-3"><x-ui.button type="submit" tone="primary">{{ __('beauty::academy.save') }}</x-ui.button></div>
            </form>
        </section>
    @endif
</x-layouts.app>
