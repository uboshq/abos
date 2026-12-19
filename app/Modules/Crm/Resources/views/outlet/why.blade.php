{{-- ⓘ দোকানের CRM-এর সারির "কেন" ঘর — দৃশ্য ধরে (চুপচাপ, বাকি, ফাঁক); [[OutletBoard]] --}}
@if ($view === 'quiet')
    <x-ui.badge tone="pending">{{ __('crm::outlet.why_quiet', ['n' => $row['days'], 'date' => $row['last_on']]) }}</x-ui.badge>
@elseif ($view === 'dues')
    <x-ui.badge tone="danger">{{ __('crm::outlet.why_dues', ['n' => $row['bills'], 'amount' => \App\Core\Support\Money::format($row['amount'])]) }}</x-ui.badge>
@else
    <x-ui.badge tone="info">{{ $categories[$row['category_id']] ?? '' }}</x-ui.badge>
    <span class="text-xs">{{ __('crm::outlet.why_gap', ['pct' => $row['pct'], 'area' => $areas[$row['area_id']] ?? '', 'category' => $categories[$row['category_id']] ?? '']) }}</span>
@endif
