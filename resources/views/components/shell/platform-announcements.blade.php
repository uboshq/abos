{{-- ⭐ প্ল্যাটফর্মের ঘোষণা — ভাড়ার ইনস্টলে প্রতিটা কোম্পানির পর্দার মাথায় (খবর, রক্ষণাবেক্ষণ, নতুন সংস্করণ); ১৫ ডিসেম্বর ২০২৬ --}}
@php
    $platformNews = [];
    if (\App\Core\Platform\PlatformRole::enabled() && auth()->check()) {
        $cid = \App\Core\Support\CompanyContext::id();
        $platformNews = \Illuminate\Support\Facades\Cache::remember('platform-news-v2-'.($cid ?? 0), 60, function () use ($cid) {
            if (! \Illuminate\Support\Facades\Schema::hasTable('platform_announcements')) {
                return [];
            }

            return \App\Core\Platform\Models\PlatformAnnouncement::liveFor($cid ? \App\Models\Company::query()->find($cid) : null)->limit(2)->get(['id', 'kind', 'level', 'title', 'body', 'version'])->map(fn ($a) => $a->only(['kind', 'level', 'title', 'body', 'version']))->all();
        });
    }
@endphp
@foreach ((array) $platformNews as $n)
    @continue(! is_array($n))
    @php $n = (object) $n; @endphp
    <div role="status" data-platform-news="{{ $n->kind }}" @class(['mx-3 mt-2 rounded-(--radius-field) border px-3 py-2 text-sm',
        'border-(--color-danger) bg-(--color-danger)/10' => $n->level === 'danger',
        'border-(--color-warning) bg-(--color-warning)/10' => $n->level === 'warning',
        'border-(--color-border) bg-(--color-badge-info-bg)' => $n->level === 'info'])>
        <span class="font-semibold">{{ __('platform.ann.kinds.'.$n->kind) }}@if ($n->version) v{{ $n->version }}@endif:</span> {{ $n->title }}@if ($n->body) <span class="text-(--color-ink-muted)">— {{ \Illuminate\Support\Str::limit($n->body, 220) }}</span>@endif
    </div>
@endforeach
