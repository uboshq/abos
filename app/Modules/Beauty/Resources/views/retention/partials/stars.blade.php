{{-- ⓘ তারা — খারাপ মতামত লাল ([[\App\Modules\Beauty\Models\Review::BAD_AT_MOST]]) --}}
<x-ui.badge :tone="$rating <= \App\Modules\Beauty\Models\Review::BAD_AT_MOST ? 'danger' : 'success'">{{ str_repeat('★', $rating) }}</x-ui.badge>
