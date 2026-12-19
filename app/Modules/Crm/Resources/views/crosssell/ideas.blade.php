{{-- ⓘ এক গ্রাহকের ক্রস-সেলের ধারণা — শ্রেণি, কেন, কাজ বানানো ([[CrossSellController::task()]]) --}}
@foreach ($row['ideas'] as $idea)
    <div class="mb-1 flex flex-wrap items-center gap-2">
        <x-ui.badge tone="info">{{ $categories[$idea['category_id']]['name'] }}</x-ui.badge>
        <span class="text-xs">{{ __('crm::crosssell.because', ['pct' => $idea['pct'], 'have' => $categories[$idea['because']]['name'], 'gap' => $categories[$idea['category_id']]['name']]) }}</span>
        @if ($canTask)
            <form method="POST" action="{{ route('crm.crosssell.task') }}">
                @csrf
                <input type="hidden" name="customer_id" value="{{ $row['id'] }}">
                <input type="hidden" name="category_id" value="{{ $idea['category_id'] }}">
                <x-ui.button type="submit" tone="secondary">{{ __('crm::crosssell.make_task') }}</x-ui.button>
            </form>
        @endif
    </div>
@endforeach
