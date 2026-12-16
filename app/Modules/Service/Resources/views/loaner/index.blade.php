{{-- ⭐ S6 — লোনার যন্ত্র ([[LoanerController]]) --}}
@php
    use App\Modules\Service\Models\Loaner;
    use Illuminate\Support\HtmlString;

    $canEdit = auth()->user()?->can('create', Loaner::class);
    $columns = [
        ['key' => 'name', 'label' => __('service::field.loaner'), 'width' => '14rem', 'render' => fn ($l) => $canEdit
            ? new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.loaner.edit', ['loaner' => $l->id])).'">'.e($l->name).'</a>')
            : $l->name],
        ['key' => 'imei', 'label' => 'IMEI', 'width' => '10rem'],
        ['key' => 'branch', 'label' => __('service::field.branch'), 'width' => '9rem', 'render' => fn ($l) => $l->branch?->name()],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '8rem', 'render' => fn ($l) => __('service::field.loaner_is.'.$l->status)],
        ['key' => 'with', 'label' => __('service::field.loaner_with'), 'width' => '12rem', 'render' => function ($l) {
            $issue = $l->issues->first();

            return $issue?->job === null ? null : new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $issue->job->id])).'">'
                .e($issue->job->document_no).'</a> · '.e($issue->job->customer_name).' · '.e($issue->issued_at->format('d/m')));
        }],
        ['key' => 'deposit_amount', 'label' => __('service::field.deposit'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($l) => \App\Core\Support\Money::format((string) $l->deposit_amount)],
        ['key' => 'condition_note', 'label' => __('service::field.condition_note'), 'width' => '12rem'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.loaners') }}</x-slot:title>
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('service::menu.loaners')" :count="(string) $loaners->count()" :columns="$columns">
            <x-slot:actions>
                @if ($canEdit)
                    <x-ui.button tone="primary" icon="plus" :href="route('service.loaner.create')">{{ __('service::field.new_loaner') }}</x-ui.button>
                @endif
            </x-slot:actions>
        </x-ui.toolbar>
        <x-ui.table :empty="__('service::message.no_loaners')" :rows="$loaners" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
</x-layouts.app>
