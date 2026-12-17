{{-- "আমার দিন"-এর একটা ভাগ — সারিগুলো [[row]] --}}
<section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-2 text-sm font-semibold">{{ $heading }} <span class="text-(--color-ink-muted)">({{ $list->count() }})</span></h2>
    <table class="ui-list w-full text-sm">
        <thead>
            <tr>
                <th scope="col" class="text-left">{{ __('crm::activity.when') }}</th>
                <th scope="col" class="text-left">{{ __('crm::activity.what') }}</th>
                <th scope="col" class="text-left">{{ __('crm::activity.subject') }}</th>
                <th scope="col" class="text-left">{{ __('crm::activity.with') }}</th>
                <th scope="col" class="text-left">{{ __('crm::activity.next') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($list as $a)
                @include('crm::activity.row', ['a' => $a])
            @empty
                <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('crm::activity.nothing') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
