{{-- ⭐ সার্ভিসের ফাঁক ২৪০ — একই গ্রাহকের দলের কাজ আর "আরেকটা যন্ত্র জমা" --}}
@php($mates = $job->batchMates())
<section data-boxed data-job-batch class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <span>{{ __('service::field.batch') }}: <b>{{ $job->batch_ref ?? '—' }}</b>
            @if ($job->equipment)
                {{-- ⭐ ফাঁক ২৪৩ --}}
                · <span data-job-equipment>{{ __('service::field.equipment_name') }}: <b>{{ $job->equipment->name }}</b> {{ $job->equipment->serial_no }}
                    @if ($job->equipment->underWarranty())<x-ui.badge tone="info">{{ __('service::field.equipment_in_warranty', ['date' => $job->equipment->warranty_until->format('d/m/Y')]) }}</x-ui.badge>@endif</span>
            @endif
        </span>
        @can('create', \App\Modules\Service\Models\JobCard::class)
            <x-ui.button tone="secondary" icon="plus" :href="route('service.job.create', ['batch_of' => $job->id, 'name' => $job->customer_name, 'phone' => $job->customer_phone])" data-batch-add>
                {{ __('service::field.batch_add') }}
            </x-ui.button>
        @endcan
    </div>
    @if ($mates->isNotEmpty())
        <ul class="mt-2 divide-y divide-(--color-border)">
            @foreach ($mates as $m)
                <li class="py-1" data-batch-mate="{{ $m->id }}"><a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $m->id]) }}">{{ $m->document_no }}</a> · {{ trim($m->brand.' '.$m->model) }} · {{ __('service::field.state_is.'.$m->status) }}</li>
            @endforeach
        </ul>
    @endif
</section>
