{{-- ⭐ সার্ভিসের ফাঁক ১৫ — দলে জমা যন্ত্রগুলো একসাথে ([[BatchIntakeController::show()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.batch_show', ['ref' => $ref]) }}</x-slot:title>
    <x-ui.errors />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <section data-batch-jobs class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="mb-2 text-sm">{{ $jobs->first()->customer_name }} · {{ $jobs->first()->customer_phone }} · {{ $jobs->count() }}</p>
        <ul class="ui-list text-sm">
            @foreach ($jobs as $job)
                <li data-batch-job="{{ $job->id }}" class="flex flex-wrap items-center gap-2">
                    <a class="font-semibold text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $job->id]) }}">{{ $job->document_no }}</a>
                    <span>{{ $job->deviceName() }}</span>
                    <x-ui.badge tone="info">{{ __('service::field.state_is.'.$job->status) }}</x-ui.badge>
                    <a class="text-(--color-link) underline" href="{{ route('service.job.slip', ['job' => $job->id]) }}" target="_blank">{{ __('service::field.print_slip') }}</a>
                    <a class="text-(--color-link) underline" href="{{ route('service.job.tag', ['job' => $job->id]) }}" target="_blank">{{ __('service::field.print_tag') }}</a>
                </li>
            @endforeach
        </ul>
    </section>
</x-layouts.app>
