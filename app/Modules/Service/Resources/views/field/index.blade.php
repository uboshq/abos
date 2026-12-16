{{-- ⭐ S6 ধাপ ৩ — দিনের সাইট-ভিজিট ([[FieldVisitController::index()]]); টেকনিশিয়ান নিজেরটা, আগের দিনের খোলা যাওয়াও উপরে --}}
@php
    use App\Modules\Service\Models\FieldVisit;
    use Illuminate\Support\HtmlString;

    $link = fn (string $href, string $text) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e($href).'">'.e($text).'</a>');
    $columns = [
        ['key' => 'scheduled_at', 'label' => __('service::field.visit_at'), 'width' => '8rem',
            'render' => fn ($v) => $link(route('service.field.show', ['visit' => $v->id]), $v->scheduled_at->format('d/m H:i'))],
        ['key' => 'job', 'label' => __('service::doc.job'), 'width' => '9rem', 'render' => fn ($v) => $v->job === null ? null
            : $link(route('service.job.show', ['job' => $v->job->id]), (string) $v->job->document_no)],
        ['key' => 'technician', 'label' => __('service::field.technician'), 'width' => '9rem', 'render' => fn ($v) => $v->technician?->name()],
        ['key' => 'address', 'label' => __('service::field.address'), 'width' => '16rem', 'render' => fn ($v) => trim($v->address.($v->contact_phone ? ' · '.$v->contact_phone : ''))],
        ['key' => 'purpose', 'label' => __('service::field.visit_purpose'), 'width' => '12rem'],
        ['key' => 'state', 'label' => __('service::field.status'), 'width' => '7rem', 'render' => fn ($v) => __('service::field.field_state_is.'.$v->state)],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.field_service') }}</x-slot:title>
    <form method="GET" class="mb-3 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="date" type="date" :label="__('service::field.visit_at')" :value="$day->toDateString()" /></div>
        @unless ($restricted)
            <div class="w-52"><x-ui.select name="technician" :label="__('service::field.technician')" :value="$technician"
                :options="$technicians->mapWithKeys(fn ($t) => [$t->id => $t->name()])->all()" :placeholder="__('service::field.all_technicians')" /></div>
        @endunless
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('service::field.site_visits')" :count="(string) $visits->count()" :columns="$columns" />
        <x-ui.table :empty="__('service::message.no_field_visits')" :rows="$visits" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
</x-layouts.app>
