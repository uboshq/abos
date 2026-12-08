{{--
    ⭐ "এআই — কী করছে" (নমুনা, দফা ঘ) — কোপাইলটের নিজের খাতা থেকে, কিছুই বানানো নয় ([[AiBox]])।
    ⛔ প্ল্যাটফর্ম অ্যাডমিন কেবল সংখ্যা, সময় আর ফল দেখেন — প্রশ্নের লেখা বা মানুষের নাম কখনো নয় (মালিক, ৭ ডিসেম্বর ২০২৬)।
    ⓘ নাম আর লেখা কেবল নিজ সার্ভারের গ্রাহকের সেই মানুষ দেখেন যাঁর কোপাইলটের খাতা দেখার চাবি আছে (`shows_who`)।
--}}
@use('App\Modules\SystemAdmin\ServerWatch\Format')
@php
    $kpi = $ai['today'];
@endphp
<section class="sv-card sv-ai" data-sv="ai" aria-labelledby="sv-ai-h">
    <h2 id="sv-ai-h">{{ __('system_admin::server.ui.ai') }}
        <span class="sv-side">@forelse ($ai['engines'] as $e){{ __('system_admin::server.ui.ai_engine_'.$e['kind']) }} · <span translate="no">{{ $e['model'] }}</span>@if ($isPlatform) · {{ __('system_admin::server.ui.ai_in_companies', ['n' => $e['companies']]) }}@endif@if (! $loop->last); @endif
            @empty{{ __('system_admin::server.ui.ai_engine_none') }}@endforelse</span></h2>

    <div class="sv-ai-top">
        <div>
            <span class="sv-note">{{ __('system_admin::server.ui.ai_asked_chart') }}</span>
            @include('system_admin::server.partials.chart', ['series' => [
                ['points' => $ai['chart']['asked'], 'name' => __('system_admin::server.ui.ai_asked'), 'tone' => 1],
                ['points' => $ai['chart']['failed'], 'name' => __('system_admin::server.ui.ai_failed'), 'tone' => 4],
            ], 'label' => __('system_admin::server.ui.ai_asked_chart')])
        </div>
        <div>
            <span class="sv-note">{{ __('system_admin::server.ui.ai_loaded') }}</span>
            @include('system_admin::server.partials.none', ['item' => $ai['loaded_models']])
        </div>
        <div class="sv-ai-kpis">
            <div class="sv-tile"><span class="sv-note">{{ __('system_admin::server.ui.ai_today') }}</span><b>{{ number_format($kpi['questions']) }}</b></div>
            <div class="sv-tile"><span class="sv-note">{{ __('system_admin::server.ui.ai_avg') }}</span><b>{{ $kpi['avg_ms'] === null ? '—' : __('system_admin::server.ui.ai_secs', ['s' => number_format($kpi['avg_ms'] / 1000, 1)]) }}</b></div>
            <div class="sv-tile"><span class="sv-note">{{ __('system_admin::server.ui.ai_answered_pct') }}</span><b>{{ $kpi['answered_pct'] === null ? '—' : rtrim(rtrim(number_format($kpi['answered_pct'], 1), '0'), '.').'%' }}</b></div>
            <div class="sv-tile"><span class="sv-note">{{ __('system_admin::server.ui.ai_engine_missed') }}</span>
                @if ($kpi['engine_missed'] === null)<span class="sv-note">{{ __('system_admin::server.ui.ai_engine_none') }}</span>
                @else<b @if ($kpi['engine_missed'] > 0) data-state="bad" @endif>{{ number_format($kpi['engine_missed']) }}</b>@endif</div>
            <div class="sv-tile"><span class="sv-note">{{ __('system_admin::server.ui.ai_blocked') }}</span><b>{{ number_format($kpi['blocked_limit'] + $kpi['blocked_key']) }}</b>
                <span class="sv-note">{{ __('system_admin::server.ui.ai_blocked_split', ['limit' => $kpi['blocked_limit'], 'key' => $kpi['blocked_key']]) }}</span></div>
            <div class="sv-tile"><span class="sv-note">{{ __('system_admin::server.ui.ai_cost_month') }}</span>@include('system_admin::server.partials.none', ['item' => $ai['cost_month']])</div>
        </div>
    </div>

    <div class="sv-ai-bottom">
        <div>
            <span class="sv-note">{{ __('system_admin::server.ui.ai_parts') }}</span>
            <table class="sv-tbl"><tbody>
                @foreach ($ai['parts'] as $p)
                    <tr><td>{{ __('system_admin::server.ui.ai_part.'.$p['part']) }}</td>
                        <td>@if ($isPlatform){{ __('system_admin::server.ui.ai_on_in', ['on' => $p['on'], 'of' => $p['of']]) }}
                            @else<span class="sv-pill" data-state="{{ $p['on'] ? 'ok' : 'info' }}">{{ $p['on'] ? __('system_admin::server.ui.on') : __('system_admin::server.ui.off') }}</span>@endif</td>
                        <td class="sv-r">{{ number_format($p['today']) }}</td></tr>
                @endforeach
            </tbody></table>
        </div>
        <div>
            <span class="sv-note">{{ __('system_admin::server.ui.ai_recent') }}@unless ($ai['shows_who']) — {{ __('system_admin::server.ui.ai_no_text') }}@endunless</span>
            <div class="sv-wide"><table class="sv-tbl"><tbody>
                @forelse ($ai['recent'] as $r)
                    <tr><td>{{ $when($r['at']) }}</td>
                        @if ($isPlatform)<td translate="no">{{ $r['company'] }}</td>@endif
                        @if ($ai['shows_who'])<td>{{ $r['who'] ?? '—' }}</td>@endif
                        <td>{{ __('system_admin::server.ui.ai_kind.'.$r['kind']) }}</td>
                        @if ($ai['shows_who'])<td class="sv-ai-text">{{ $r['text'] ?? '—' }}</td>@endif
                        <td class="sv-r"><span class="sv-pill" data-state="{{ $r['state'] }}">{{ __('system_admin::server.ui.ai_result.'.$r['result']) }}</span>
                            @if ($r['ms'] !== null)<span class="sv-note">{{ __('system_admin::server.ui.ai_secs', ['s' => number_format($r['ms'] / 1000, 1)]) }}</span>@endif</td></tr>
                @empty
                    <tr><td class="sv-note">{{ __('system_admin::server.ui.ai_nothing_yet') }}</td></tr>
                @endforelse
            </tbody></table></div>
        </div>
    </div>
</section>
