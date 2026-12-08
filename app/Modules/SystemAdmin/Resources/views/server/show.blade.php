{{--
    ⭐ সার্ভার ড্যাশবোর্ড — মালিকের অনুমোদিত নমুনা (NEXUS samples/server-dashboard-7-dec, ৭ ডিসেম্বর ২০২৬), ABOS-এর নিজের রূপে।
    ⓘ তিন স্তর ([[ServerAccess]]): প্ল্যাটফর্ম অ্যাডমিন সব সার্ভার; নিজ সার্ভারের গ্রাহক কেবল নিজেরটা, কেবল দেখা; শেয়ার্ড গ্রাহক কেবল
      নিজের ব্যবহার। ⛔ কোনো বোতাম সার্ভারে কিছু বদলায় না। ⛔ সার্ভার যা দেয় না তা "এই সার্ভার এটা দেয় না" আর কারণ — কখনো বানানো নয়।
    ⓘ জাভাস্ক্রিপ্ট নেই: সার্ভার আর সময়ের ঘর লিংক, "নামান ▾" <details>, চার্ট সার্ভারেই আঁকা।
--}}
@use('App\Modules\SystemAdmin\ServerWatch\Format')
@php
    $s = $board['sections'] ?? [];
    $level = $board['level'];
    $isPlatform = $level === 'platform';
    $here = fn (array $q) => route('system_admin.server', array_filter(['host' => $board['host']['code'] ?? null, 'range' => $board['range']] + $q));
    $ok = fn (?array $item) => is_array($item) && ($item['state'] ?? 'unavailable') !== 'unavailable';
    $stateText = fn (?string $state) => __('system_admin::server.ui.state_'.($state ?? 'unavailable'));
    $when = fn (?string $at) => $at ? \App\Core\Support\DateFormat::spoken(\Illuminate\Support\Carbon::parse($at)->setTimezone(config('app.timezone'))) : '—';
    $charts = $board['charts'] ?? [];
    $scopeNote = fn (?array $item) => ($item['detail']['scope'] ?? null) === 'account' ? __('system_admin::server.ui.scope_account') : (($item['detail']['scope'] ?? null) === 'host' ? __('system_admin::server.ui.scope_host') : null);
    $bandColour = ['good' => 'var(--color-success)', 'warm' => '#eab308', 'hot' => 'var(--color-warning)', 'danger' => 'var(--color-danger)'];
    $mayBackups = \Illuminate\Support\Facades\Route::has('backup.index') && auth()->user()->can('backup.view');
    $stale = isset($board['age_seconds']) && $board['age_seconds'] > 900;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('system_admin::server.ui.title') }}</x-slot:title>
    <x-page-css name="server" />

    <x-slot:header>
        <x-ui.page-header :title="__('system_admin::server.ui.title')" :info="__('system_admin::server.ui.who_'.$level)" />
    </x-slot:header>

    <div data-server-board data-level="{{ $level }}">
        @if (session('saved'))
            <div role="status" class="sv-saved">{{ session('saved') }}</div>
        @endif
        @error('hosting')<div role="alert" class="sv-saved" data-state="bad">{{ $message }}</div>@enderror
        @if ($level === 'shared')
            {{-- ── শেয়ার্ড গ্রাহক: কেবল নিজের ব্যবহার, সেবার মান, শেষ ব্যাকআপ — যন্ত্রের ভেতর কখনো নয় ── --}}
            {{-- ⓘ নমুনার মতো ৭ বা ৩০ দিন; ঘণ্টার মাপ শেয়ার্ড গ্রাহকের কাজে লাগে না --}}
            <div class="sv-bar">
                @foreach (['7d', '30d'] as $r)
                    <a class="sv-chip" href="{{ route('system_admin.server', ['range' => $r]) }}" aria-current="{{ $board['days'] === ($r === '7d' ? 7 : 30) ? 'true' : 'false' }}">{{ __('system_admin::server.ui.range_'.$r) }}</a>
                @endforeach
            </div>
            @php
                $daily = $board['daily'];
                $at = fn (string $d) => \Illuminate\Support\Carbon::parse($d, config('app.timezone'))->toIso8601String();
            @endphp
            <div class="sv-g2" data-sv="shared-top">
                <section class="sv-card" data-sv="daily">
                    <h2>{{ __('system_admin::server.ui.daily_use') }} <span class="sv-side">{{ __($board['days'] === 7 ? 'system_admin::server.ui.last_7_days' : 'system_admin::server.ui.last_30_days') }}</span></h2>
                    <span class="sv-note">{{ __('system_admin::server.ui.daily_people') }}</span>
                    @include('system_admin::server.partials.chart', ['series' => [['points' => array_map(fn ($d) => ['at' => $at($d['day']), 'value' => $d['people']], $daily), 'name' => __('system_admin::server.ui.daily_people'), 'tone' => 1]], 'label' => __('system_admin::server.ui.daily_people')])
                    <span class="sv-note">{{ __('system_admin::server.ui.daily_records') }}</span>
                    @include('system_admin::server.partials.chart', ['series' => [['points' => array_map(fn ($d) => ['at' => $at($d['day']), 'value' => $d['records']], $daily), 'name' => __('system_admin::server.ui.daily_records'), 'tone' => 2]], 'label' => __('system_admin::server.ui.daily_records')])
                </section>
                <section class="sv-card" data-sv="service">
                    <h2>{{ __('system_admin::server.ui.service_level') }} <span class="sv-side">{{ __('system_admin::server.ui.last_30_days') }}</span></h2>
                    <div class="sv-big">{{ $board['service_level_30d'] !== null ? number_format($board['service_level_30d'], 2).'%' : '—' }}</div>
                    @if ($board['service_level_30d'] === null)
                        @include('system_admin::server.partials.none', ['item' => ['reason' => 'no_uptime_checks', 'reason_text' => __('system_admin::server.reason.no_uptime_checks')]])
                    @endif
                    <p class="sv-note">{{ __('system_admin::server.ui.last_backup') }}: {{ $when($board['last_backup']['at'] ?? null) }}
                        @if ($board['last_backup'])<span class="sv-pill" data-state="{{ $board['last_backup']['state'] }}">{{ $stateText($board['last_backup']['state']) }}</span>@endif</p>
                    <h2>{{ __('system_admin::server.ui.space') }}</h2>
                    @include('system_admin::server.partials.none', ['item' => ['reason' => 'no_package', 'reason_text' => __('system_admin::server.reason.no_package')]])
                </section>
            </div>
            <div class="sv-kpis" data-sv="shared-kpis">
                <div class="sv-card"><span class="sv-note">{{ __('system_admin::server.ui.users') }}</span><b>{{ number_format($board['usage']['users']) }}</b></div>
                <div class="sv-card"><span class="sv-note">{{ __('system_admin::server.ui.branches') }}</span><b>{{ number_format($board['usage']['branches']) }}</b></div>
                <div class="sv-card"><span class="sv-note">{{ __('system_admin::server.ui.files_pictures') }}</span><b>{{ Format::bytes($board['usage']['file_bytes']) }}</b></div>
                <div class="sv-card"><span class="sv-note">{{ __('system_admin::server.ui.mail_month') }}</span>
                    @if ($board['usage']['mail_month'] !== null)<b>{{ number_format($board['usage']['mail_month']) }}</b>
                    @else @include('system_admin::server.partials.none', ['item' => ['reason' => 'no_mail_module', 'reason_text' => __('system_admin::server.reason.no_mail_module')]]) @endif</div>
            </div>
            <p class="sv-note" data-sv="shared-why">{{ __('system_admin::server.ui.shared_why') }}</p>
        @else
            {{-- ── সার্ভার আর সময় বাছাই; সরাসরি; সতর্কসীমা; নামান ── --}}
            <div class="sv-bar">
                @if ($isPlatform)
                    @foreach ($board['hosts'] as $h)
                        <a class="sv-chip" href="{{ route('system_admin.server', ['host' => $h['code'], 'range' => $board['range']]) }}"
                           aria-current="{{ ($board['host']['code'] ?? null) === $h['code'] ? 'true' : 'false' }}">{{ $h['name'] }}</a>
                    @endforeach
                @elseif ($board['host'])
                    <span class="sv-chip" aria-current="true">{{ $board['host']['name'] }}</span>
                @endif
                @foreach ($ranges as $r)
                    <a class="sv-chip" href="{{ $here(['range' => $r]) }}" aria-current="{{ $board['range'] === $r ? 'true' : 'false' }}">{{ __('system_admin::server.ui.range_'.$r) }}</a>
                @endforeach
                <span class="sv-sp"></span>
                @if ($board['taken_at'] ?? null)
                    <span class="sv-live" @if ($stale) data-stale @endif><i aria-hidden="true"></i>{{ __($stale ? 'system_admin::server.ui.stale' : 'system_admin::server.ui.live', ['age' => Format::duration(\App\Modules\SystemAdmin\ServerWatch\Measure::of($board['age_seconds']))]) }}</span>
                @endif
                <details class="sv-menu" data-esc-menu>
                    <summary>{{ __('system_admin::server.ui.download') }} <span aria-hidden="true">▾</span></summary>
                    <div>
                        <a href="{{ route('system_admin.server.export', array_filter(['host' => $board['host']['code'] ?? null, 'range' => $board['range'], 'format' => 'csv'])) }}">{{ __('system_admin::server.ui.download_csv') }}</a>
                        <a href="{{ route('system_admin.server.export', array_filter(['host' => $board['host']['code'] ?? null, 'range' => $board['range'], 'format' => 'json'])) }}">{{ __('system_admin::server.ui.download_json') }}</a>
                    </div>
                </details>
            </div>

            @if (! $board['host'] || ! ($board['taken_at'] ?? null))
                <x-ui.empty-state :message="__('system_admin::server.ui.nothing_yet')" />
                {{-- ⓘ কোপাইলটের খাতা সার্ভারের মাপের ওপর নির্ভর করে না — মাপ না থাকলেও এআই বাক্স থাকে --}}
                @isset($board['ai'])
                    <div class="sv-gap-top">@include('system_admin::server.partials.ai', ['ai' => $board['ai']])</div>
                @endisset
            @else
                {{-- ── উপরের চার কার্ড আর চার সংখ্যা ── --}}
                <div class="sv-top">
                    <section class="sv-card" data-sv="cpu">
                        <h2>CPU <span class="sv-side">{{ collect([$s['cpu']['model']['detail']['text'] ?? null, $ok($s['cpu']['cores']) ? __('system_admin::server.ui.cores', ['n' => Format::item($s['cpu']['cores'], 0)]) : null, $ok($s['cpu']['ghz']) ? Format::item($s['cpu']['ghz'], 1) : null])->filter()->implode(' · ') }}</span></h2>
                        @if ($ok($s['cpu']['percent']))
                            <div class="sv-big"><b>{{ Format::item($s['cpu']['percent'], 0) }}</b>
                                <span class="sv-note">{{ __('system_admin::server.ui.now') }}@if ($s['cpu']['peak_24h'] !== null) · {{ __('system_admin::server.ui.peak_24h', ['v' => $s['cpu']['peak_24h'].'%']) }}@endif @if ($scopeNote($s['cpu']['percent'])) · {{ $scopeNote($s['cpu']['percent']) }}@endif</span></div>
                            @include('system_admin::server.partials.chart', ['series' => [['points' => $charts['cpu.percent'] ?? [], 'name' => 'CPU', 'tone' => 1]], 'max' => 100, 'unit' => '%', 'label' => __('system_admin::server.ui.cpu_chart')])
                        @else
                            @include('system_admin::server.partials.none', ['item' => $s['cpu']['percent']])
                        @endif
                        <p class="sv-note">{{ __('system_admin::server.ui.load') }}:
                            @if ($ok($s['cpu']['load'][0])) {{ collect($s['cpu']['load'])->map(fn ($l) => Format::item($l, 2))->implode(' · ') }}@if ($scopeNote($s['cpu']['load'][0])) — {{ $scopeNote($s['cpu']['load'][0]) }}@endif
                            @else {{ $s['cpu']['load'][0]['reason_text'] ?? '—' }} @endif</p>
                    </section>

                    <section class="sv-card" data-sv="ram">
                        <h2>RAM <span class="sv-side">@if ($ok($s['ram']['total'])){{ __('system_admin::server.ui.total', ['v' => Format::item($s['ram']['total'])]) }}@endif</span></h2>
                        @if ($ok($s['ram']['used']) && isset($s['ram']['judged']))
                            <div class="sv-big"><b data-tone="{{ $s['ram']['judged']['state'] }}">{{ Format::item($s['ram']['used']) }}</b>
                                <span class="sv-note">{{ __('system_admin::server.ui.of', ['total' => Format::item($s['ram']['total']), 'pct' => $s['ram']['judged']['percent']]) }}@if ($scopeNote($s['ram']['used'])) · {{ $scopeNote($s['ram']['used']) }}@endif</span></div>
                            @include('system_admin::server.partials.chart', ['series' => [['points' => collect($charts['ram.used_bytes'] ?? [])->map(fn ($p) => ['at' => $p['at'], 'value' => round(100 * $p['value'] / max(1, \App\Modules\SystemAdmin\ServerWatch\Measure::of($s['ram']['total']['value'])), 1)])->all(), 'name' => 'RAM', 'tone' => 3]], 'max' => 100, 'unit' => '%', 'line' => $s['ram']['judged']['line'], 'label' => __('system_admin::server.ui.ram_chart')])
                            <p class="sv-note">{{ __('system_admin::server.ui.free', ['v' => Format::bytes(\App\Modules\SystemAdmin\ServerWatch\Measure::of($s['ram']['total']['value']) - \App\Modules\SystemAdmin\ServerWatch\Measure::of($s['ram']['used']['value']))]) }} ·
                                Swap {{ $ok($s['ram']['swap']) ? Format::item($s['ram']['swap']) : $s['ram']['swap']['reason_text'] }} ·
                                <span data-tone="bad">┅ {{ __('system_admin::server.ui.alert_at', ['pct' => $s['ram']['judged']['line']]) }}</span></p>
                        @else
                            @include('system_admin::server.partials.none', ['item' => $s['ram']['used']])
                        @endif
                    </section>

                    <section class="sv-card" data-sv="temp">
                        <h2>{{ __('system_admin::server.ui.cpu_temp') }} <span class="sv-side">°C</span></h2>
                        @if ($ok($s['temp']) && isset($s['temp']['band']))
                            <div class="sv-big"><b data-tone="{{ $s['temp']['state'] }}">{{ Format::item($s['temp'], 0) }}</b>
                                <span class="sv-pill" data-state="{{ $s['temp']['state'] }}">{{ $s['temp']['band_text'] }}</span>
                                @if ($s['temp']['alert'])<span class="sv-note" data-tone="bad">{{ __('system_admin::server.ui.alert_sent') }}</span>@endif</div>
                            @php($tb = $s['temp']['bands'])
                            @include('system_admin::server.partials.chart', ['series' => [['points' => $charts['temp.cpu_c'] ?? [], 'name' => __('system_admin::server.ui.cpu_temp'), 'tone' => 4]], 'max' => 100, 'unit' => '°',
                                'bands' => [['from' => 0, 'to' => $tb['warm'], 'colour' => $bandColour['good']], ['from' => $tb['warm'], 'to' => $tb['hot'], 'colour' => $bandColour['warm']], ['from' => $tb['hot'], 'to' => $tb['danger'], 'colour' => $bandColour['hot']], ['from' => $tb['danger'], 'to' => 100, 'colour' => $bandColour['danger']]],
                                'label' => __('system_admin::server.ui.temp_chart')])
                        @else
                            @include('system_admin::server.partials.none', ['item' => $s['temp']])
                        @endif
                        @php($tb = $s['temp']['bands'])
                        <div class="sv-legend">
                            <span><i style="--sv-c: {{ $bandColour['good'] }}"></i>{{ __('system_admin::server.ui.band_good', ['to' => $tb['warm']]) }}</span>
                            <span><i style="--sv-c: {{ $bandColour['warm'] }}"></i>{{ __('system_admin::server.ui.band_warm', ['from' => $tb['warm'], 'to' => $tb['hot']]) }}</span>
                            <span><i style="--sv-c: {{ $bandColour['hot'] }}"></i>{{ __('system_admin::server.ui.band_hot', ['from' => $tb['hot'], 'to' => $tb['danger']]) }}</span>
                            <span><i style="--sv-c: {{ $bandColour['danger'] }}"></i>{{ __('system_admin::server.ui.band_danger', ['from' => $tb['danger']]) }}</span>
                        </div>
                    </section>

                    <section class="sv-card sv-disk" data-sv="disks">
                        @php($dk = $s['disks'])
                        <h2>{{ __('system_admin::server.ui.disks') }} <span class="sv-side">@if ($dk['rows'] !== []){{ __('system_admin::server.ui.disk_count', ['n' => count($dk['rows']), 'total' => Format::bytes($dk['total'])]) }}@endif</span></h2>
                        @if ($dk['rows'] === [])
                            @include('system_admin::server.partials.none', ['item' => $dk['unavailable']])
                        @else
                            <div class="sv-big"><b>{{ Format::bytes($dk['used']) }}</b><span class="sv-note">{{ __('system_admin::server.ui.disk_used_each') }}</span></div>
                            @foreach ($dk['rows'] as $row)
                                <div class="sv-dk" data-disk="{{ $row['subject'] }}" data-state="{{ $row['state'] }}">
                                    <div class="sv-h"><b>{{ $row['name'] }}</b><span class="sv-pill" data-state="{{ $row['state'] }}">{{ number_format($row['percent'], 0) }}%</span></div>
                                    @if ($row['use'] !== '' || $row['scope'] === 'account')<div class="sv-note">{{ $row['use'] !== '' ? $row['use'] : __('system_admin::server.ui.scope_account') }}</div>@endif
                                    <div class="sv-meter" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['percent'] }}" aria-label="{{ $row['name'] }}"><i data-state="{{ $row['state'] }}" style="width: {{ min(100, $row['percent']) }}%"></i></div>
                                    <div class="sv-h sv-note"><span class="sv-num">{{ Format::bytes($row['used']) }} / {{ Format::bytes($row['total']) }}</span>
                                        <span>{{ $row['full_in_days'] === null ? __('system_admin::server.ui.not_filling') : __('system_admin::server.ui.full_in', ['n' => $row['full_in_days']]) }}</span></div>
                                </div>
                            @endforeach
                            <p class="sv-note">{{ __('system_admin::server.ui.disk_rule', ['pct' => $dk['line']]) }}@if ($dk['over_line'] > 0) · <b data-tone="bad">{{ __('system_admin::server.ui.over_line', ['n' => $dk['over_line']]) }}</b>@endif</p>
                        @endif
                    </section>

                    <div class="sv-kpis">
                        <div class="sv-card" data-sv="uptime"><span class="sv-note">{{ __('system_admin::server.ui.uptime') }}</span>
                            @if ($ok($s['uptime']))<b>{{ Format::item($s['uptime']) }}</b>@if ($scopeNote($s['uptime']))<span class="sv-note">{{ $scopeNote($s['uptime']) }}</span>@endif
                            @else @include('system_admin::server.partials.none', ['item' => $s['uptime']]) @endif</div>
                        <div class="sv-card" data-sv="containers"><span class="sv-note">{{ __('system_admin::server.ui.containers') }}</span>
                            @if ($ok($s['containers']['running']))<b>{{ Format::item($s['containers']['running'], 0) }}</b>
                            @else @include('system_admin::server.partials.none', ['item' => $s['containers']['running']]) @endif</div>
                        <div class="sv-card" data-sv="last-backup"><span class="sv-note">{{ __('system_admin::server.ui.last_backup') }}</span>
                            @php($lb = $s['backups']['last'] ?? null)
                            @if (is_array($lb) && $ok($lb))
                                <b>@if ($mayBackups)<a class="sv-src" href="{{ route('backup.index') }}">{{ $when($lb['detail']['at'] ?? null) }}</a>@else{{ $when($lb['detail']['at'] ?? null) }}@endif</b>
                                <span class="sv-pill" data-state="{{ $lb['state'] }}">{{ $lb['state'] === 'ok' ? __('system_admin::server.ui.on_time') : $lb['reason_text'] }}</span>
                            @else @include('system_admin::server.partials.none', ['item' => $lb]) @endif</div>
                        <div class="sv-card" data-sv="web"><span class="sv-note">{{ __('system_admin::server.ui.web_p95') }}</span>
                            @include('system_admin::server.partials.none', ['item' => ['reason' => 'not_measured_yet', 'reason_text' => __('system_admin::server.reason.not_measured_yet')]])</div>
                    </div>
                </div>

                {{-- ── নিজের ভাগের সীমা (শেয়ার্ড cPanel) ── --}}
                @if (($s['limits'] ?? []) !== [])
                    <section class="sv-card" data-sv="limits">
                        <h2>{{ __('system_admin::server.ui.limits') }} <span class="sv-side">{{ __('system_admin::server.ui.limits_note') }}</span></h2>
                        <div class="sv-wide"><table class="sv-tbl"><thead><tr><th>{{ __('system_admin::server.ui.limit') }}</th><th class="sv-r">{{ __('system_admin::server.ui.used') }}</th><th class="sv-r">{{ __('system_admin::server.ui.ceiling') }}</th><th class="sv-r">%</th></tr></thead><tbody>
                            @foreach ($s['limits'] as $key => $lim)
                                @php($cap = $lim['detail']['limit'] ?? null)
                                @php($bytes = str_ends_with($key, '_bytes'))
                                <tr><td>{{ __('system_admin::server.limit.'.$key) }}</td>
                                    <td class="sv-r">{{ $bytes ? Format::bytes($lim['value']) : Format::item($lim, 0) }}</td>
                                    <td class="sv-r">{{ $cap === null ? '—' : ($bytes ? Format::bytes(\App\Modules\SystemAdmin\ServerWatch\Measure::of($cap)) : number_format(\App\Modules\SystemAdmin\ServerWatch\Measure::of($cap))) }}</td>
                                    <td class="sv-r">{{ Format::percent($lim['value'], $cap === null ? null : \App\Modules\SystemAdmin\ServerWatch\Measure::of($cap)) ?? '—' }}</td></tr>
                            @endforeach
                        </tbody></table></div>
                    </section>
                @endif

                {{-- ── এআই — কী করছে (দফা ঘ) ── --}}
                @if (isset($board['ai']))
                    @include('system_admin::server.partials.ai', ['ai' => $board['ai']])
                @endif

                {{-- ── নেটওয়ার্ক আর ডিস্ক পড়া/লেখা ── --}}
                <div class="sv-g2">
                    <section class="sv-card" data-sv="network">
                        <h2>{{ __('system_admin::server.ui.network') }} <span class="sv-side">Mbps</span></h2>
                        @if ($ok($s['network']['in']))
                            @include('system_admin::server.partials.chart', ['series' => [['points' => $charts['net.in_mbps'] ?? [], 'name' => __('system_admin::server.ui.net_in'), 'tone' => 1], ['points' => $charts['net.out_mbps'] ?? [], 'name' => __('system_admin::server.ui.net_out'), 'tone' => 2]], 'tall' => true, 'label' => __('system_admin::server.ui.network')])
                        @else
                            @include('system_admin::server.partials.none', ['item' => $s['network']['in']])
                        @endif
                    </section>
                    <section class="sv-card" data-sv="io">
                        <h2>{{ __('system_admin::server.ui.disk_io') }} <span class="sv-side">MB/s</span></h2>
                        @if ($ok($s['network']['read']))
                            @include('system_admin::server.partials.chart', ['series' => [['points' => $charts['io.read_mbs'] ?? [], 'name' => __('system_admin::server.ui.io_read'), 'tone' => 3], ['points' => $charts['io.write_mbs'] ?? [], 'name' => __('system_admin::server.ui.io_write'), 'tone' => 4]], 'tall' => true, 'label' => __('system_admin::server.ui.disk_io')])
                        @else
                            @include('system_admin::server.partials.none', ['item' => $s['network']['read']])
                        @endif
                    </section>
                </div>

                {{-- ── কন্টেইনার ── --}}
                @if ($s['containers']['rows'] !== [])
                    <section class="sv-card" data-sv="container-rows">
                        <h2>{{ __('system_admin::server.ui.containers') }} <span class="sv-side">{{ __('system_admin::server.ui.each_ram_cpu') }}</span></h2>
                        <div class="sv-wide"><table class="sv-tbl"><thead><tr><th>{{ __('system_admin::server.ui.name') }}</th><th class="sv-r">RAM</th><th class="sv-r">CPU</th></tr></thead><tbody>
                            @foreach ($s['containers']['rows'] as $c)
                                <tr><td>{{ $c['name'] }}</td><td class="sv-r">{{ Format::bytes($c['mem']) }}@if ($c['limit']) / {{ Format::bytes(\App\Modules\SystemAdmin\ServerWatch\Measure::of($c['limit'])) }}@endif</td><td class="sv-r">{{ $c['cpu'] === null ? '—' : number_format($c['cpu'], 1).'%' }}</td></tr>
                            @endforeach
                        </tbody></table></div>
                    </section>
                @endif

                {{-- ── ডাটাবেস · ব্যাকআপ · ডোমেইন ── --}}
                <div class="sv-g3">
                    <section class="sv-card" data-sv="database">
                        <h2>{{ __('system_admin::server.ui.database') }} <span class="sv-side">{{ $ok($s['database']['version'] ?? null) ? ($s['database']['version']['detail']['text'] ?? '') : '' }}</span></h2>
                        @if (($s['database']['state'] ?? null) === 'unavailable')
                            @include('system_admin::server.partials.none', ['item' => $s['database']])
                        @else
                            @php($db = $s['database'])
                            <table class="sv-tbl"><tbody>
                                @foreach ($db['sizes'] as $size)
                                    <tr><td>{{ $size['name'] }}</td><td class="sv-r">{{ Format::bytes($size['bytes']) }}</td></tr>
                                @endforeach
                                @foreach (['connections', 'cache_hit', 'slow_per_hour', 'lock_waits', 'migrations'] as $k)
                                    <tr data-db="{{ $k }}"><td>{{ __('system_admin::server.ui.db_'.$k) }}</td>
                                        <td class="sv-r">@if ($ok($db[$k])){{ Format::item($db[$k], $k === 'cache_hit' ? 1 : 0) }}@if ($k === 'connections' && isset($db[$k]['detail']['limit'])) / {{ $db[$k]['detail']['limit'] }}@endif
                                            @if (($db[$k]['detail']['scope'] ?? null) === 'shared_server')<span class="sv-note">({{ __('system_admin::server.ui.shared_server') }})</span>@endif
                                            @if ($db[$k]['state'] === 'warn' || $db[$k]['state'] === 'bad') <span class="sv-pill" data-state="{{ $db[$k]['state'] }}">{{ $db[$k]['reason_text'] ?? $stateText($db[$k]['state']) }}</span>@endif
                                        @else <span class="sv-note">{{ $db[$k]['reason_text'] }}</span>@endif</td></tr>
                                @endforeach
                            </tbody></table>
                        @endif
                    </section>

                    <section class="sv-card" data-sv="backups">
                        <h2>{{ __('system_admin::server.ui.backups_7d') }}</h2>
                        @if (($s['backups']['state'] ?? null) === 'unavailable')
                            @include('system_admin::server.partials.none', ['item' => $s['backups']])
                        @else
                            @php($bk = $s['backups'])
                            <table class="sv-tbl"><tbody>
                                @forelse ($bk['dumps'] as $dump)
                                    <tr data-backup-day><td>{{ $when($dump['at']) }}@if ($dump['files'] > 1) <span class="sv-note">· {{ __('system_admin::server.ui.files', ['n' => $dump['files']]) }}</span>@endif</td><td class="sv-r">{{ Format::bytes($dump['bytes']) }}</td></tr>
                                @empty
                                    <tr><td colspan="2"><span class="sv-pill" data-state="bad">{{ __('system_admin::server.reason.no_dump_found') }}</span></td></tr>
                                @endforelse
                            </tbody></table>
                            {{-- ⛔ প্রতিটা রানের নিজের লাইন — চাকরিটা আছে কি না নয় --}}
                            <table class="sv-tbl"><tbody>
                                @foreach ([['log', $bk['log']], ['offsite', $bk['offsite']], ['restore_drill', $bk['restore_drill']], ['script', $bk['script']]] as [$k, $item])
                                    <tr data-backup="{{ $k }}"><td>{{ __('system_admin::server.ui.backup_'.$k) }}</td>
                                        <td><span class="sv-pill" data-state="{{ $item['state'] }}">{{ $item['state'] === 'ok' ? __('system_admin::server.ui.state_ok') : ($item['reason_text'] ?? $stateText($item['state'])) }}</span>
                                            @if (! empty($item['detail']['failing_since']))<div class="sv-note">{{ __('system_admin::server.ui.failing_since', ['at' => $when($item['detail']['failing_since'])]) }}</div>@endif
                                            @if (! empty($item['detail']['at']) && $item['state'] === 'ok')<div class="sv-note">{{ $when($item['detail']['at']) }}</div>@endif</td></tr>
                                @endforeach
                                @foreach ($bk['status'] as $row)
                                    <tr data-backup-status="{{ $row['name'] }}"><td>{{ $row['name'] }}</td>
                                        <td><span class="sv-pill" data-state="{{ $row['state'] }}">{{ $row['state'] === 'ok' ? __('system_admin::server.ui.state_ok') : ($row['reason_text'] ?? $stateText($row['state'])) }}</span>
                                            @if (! empty($row['detail']['failing_since']))<div class="sv-note">{{ __('system_admin::server.ui.failing_since', ['at' => $when($row['detail']['failing_since'])]) }}</div>@endif
                                            @if (! empty($row['detail']['line']))<div class="sv-note">{{ $row['detail']['line'] }}</div>@endif</td></tr>
                                @endforeach
                            </tbody></table>
                        @endif
                    </section>

                    <section class="sv-card" data-sv="domains">
                        <h2>{{ __('system_admin::server.ui.domains') }}</h2>
                        @if (($s['domains']['state'] ?? null) === 'unavailable')
                            @include('system_admin::server.partials.none', ['item' => $s['domains']])
                        @elseif ($s['domains'] === [])
                            <p class="sv-note">{{ __('system_admin::server.ui.no_domains') }}</p>
                        @else
                            <table class="sv-tbl"><tbody>
                                @foreach ($s['domains'] as $d)
                                    <tr><td><a class="sv-src" href="https://{{ $d['domain'] }}" rel="noopener" target="_blank" translate="no">{{ $d['domain'] }}</a></td>
                                        <td><span class="sv-pill" data-state="{{ $d['answers'] === null ? 'unavailable' : ($d['answers'] ? 'ok' : 'bad') }}">{{ $d['answers'] === null ? '—' : ($d['answers'] ? __('system_admin::server.ui.up') : __('system_admin::server.ui.down')) }}</span></td>
                                        <td class="sv-r">@if ($ok($d['ssl']))<span class="sv-pill" data-state="{{ $d['ssl']['state'] }}">SSL {{ __('system_admin::server.ui.days', ['n' => (int) $d['ssl']['value']]) }}</span>@else<span class="sv-note">{{ $d['ssl']['reason_text'] }}</span>@endif</td></tr>
                                    @if ($d['uptime_30d'] !== null)
                                        <tr><td colspan="3" class="sv-note">{{ __('system_admin::server.ui.uptime_30d', ['pct' => number_format($d['uptime_30d'], 2), 'n' => $d['checks_30d']]) }}</td></tr>
                                    @endif
                                @endforeach
                            </tbody></table>
                        @endif
                    </section>
                </div>

                {{-- ── নির্ধারিত কাজ · নিরাপত্তা · অ্যাপের ভেতর ── --}}
                <div class="sv-g3">
                    {{-- ⭐ প্রতিটা কাজের শেষ চলা তার নিজের খাতার লাইন থেকে, পরেরবার সময়সূচি থেকে ([[JobsSource]]) --}}
                    <section class="sv-card" data-sv="jobs">
                        <h2>{{ __('system_admin::server.ui.jobs') }} <span class="sv-side">{{ __('system_admin::server.ui.jobs_side') }}</span></h2>
                        @if (! isset($s['jobs']['rows']))
                            @include('system_admin::server.partials.none', ['item' => $s['jobs'] ?? null])
                        @else
                            <div class="sv-scroll" tabindex="0" role="region" aria-label="{{ __('system_admin::server.ui.jobs') }}">
                                <table class="sv-tbl"><tbody>
                                    @foreach ($s['jobs']['rows'] as $job)
                                        <tr data-job="{{ $job['command'] }}"><td>{{ $job['name'] }}</td>
                                            <td><span class="sv-pill" data-state="{{ $job['state'] }}">{{ $job['state'] === 'ok' ? __('system_admin::server.ui.state_ok') : ($job['reason_text'] ?? $stateText($job['state'])) }}</span>
                                                @if (! empty($job['detail']['last_error']))<div class="sv-note" translate="no">{{ $job['detail']['last_error'] }}</div>@endif</td>
                                            <td class="sv-r sv-note">{{ empty($job['detail']['last_at']) ? __('system_admin::server.ui.job_not_run_yet') : $when($job['detail']['last_at']) }}
                                                · {{ $when($job['detail']['next'] ?? null) }}</td></tr>
                                    @endforeach
                                </tbody></table>
                            </div>
                        @endif
                    </section>

                    <section class="sv-card" data-sv="security">
                        <h2>{{ __('system_admin::server.ui.security') }}</h2>
                        <table class="sv-tbl"><tbody>
                            @foreach (['failed_logins', 'locked_now', 'open_ports', 'ssh_sessions', 'os_updates', 'smart'] as $k)
                                @php($item = $s['security'][$k])
                                <tr data-sec="{{ $k }}"><td>{{ __('system_admin::server.ui.sec_'.$k) }}</td>
                                    <td class="sv-r">@if ($ok($item))
                                        @if ($k === 'failed_logins' && \Illuminate\Support\Facades\Route::has('system_admin.login-security'))<a class="sv-src" href="{{ route('system_admin.login-security', ['tab' => 'failed']) }}">{{ Format::item($item, 0) }}</a>
                                        @elseif ($item['value'] !== null){{ Format::item($item, 0) }}@else<span class="sv-pill" data-state="{{ $item['state'] }}">{{ $stateText($item['state']) }}</span>@endif
                                    @else<span class="sv-note">{{ $item['reason_text'] }}</span>@endif</td></tr>
                            @endforeach
                        </tbody></table>
                    </section>

                    {{-- ⭐ সফটওয়্যার ও সংস্করণ — যন্ত্রের OS সবার জন্য; অ্যাপের সংস্করণ, PHP, ডাটাবেস কেবল এই অ্যাপের সার্ভারে --}}
                    <section class="sv-card" data-sv="app">
                        <h2>{{ __('system_admin::server.ui.software') }}</h2>
                        <table class="sv-tbl"><tbody>
                            <tr data-soft="os"><td>{{ __('system_admin::server.ui.os') }}</td>
                                <td>@if ($ok($s['os'] ?? null)){{ $s['os']['detail']['name'] ?? '—' }}@if (! empty($s['os']['detail']['kernel'])) <span class="sv-note" translate="no">{{ __('system_admin::server.ui.kernel') }} {{ $s['os']['detail']['kernel'] }}</span>@endif
                                    @else @include('system_admin::server.partials.none', ['item' => $s['os'] ?? null]) @endif</td></tr>
                            @if (($s['app']['state'] ?? null) !== 'unavailable')
                                <tr data-soft="release"><td>{{ __('system_admin::server.ui.release') }}</td><td>{{ $s['app']['release']['detail']['version'] ?? '—' }} <span class="sv-note" translate="no">{{ $s['app']['release']['detail']['sha'] ?? '' }}</span></td></tr>
                                <tr><td>{{ __('system_admin::server.ui.deployed') }}</td><td>{{ $when($s['app']['release']['detail']['deployed_at'] ?? null) }}</td></tr>
                                <tr data-soft="php"><td>PHP</td><td translate="no">{{ $s['app']['php']['detail']['text'] ?? '—' }}</td></tr>
                                <tr data-soft="db"><td>{{ __('system_admin::server.ui.database') }}</td><td translate="no">{{ $ok($s['database']['version'] ?? null) ? ($s['database']['version']['detail']['text'] ?? '—') : '—' }}</td></tr>
                            @endif
                        </tbody></table>
                        @if (($s['app']['state'] ?? null) === 'unavailable')
                            @include('system_admin::server.partials.none', ['item' => $s['app']])
                        @endif
                    </section>
                </div>

                {{-- ── বাইরের সেবা · কে দেখেছে ── --}}
                <div class="sv-g3">
                    {{-- ⭐ ABOS নিজে যা জানে কেবল তাই — বিজ্ঞপ্তির মাধ্যম, অফিসের SMS ফোন, সারি; ব্যালান্স জানা যায় না, তাই কারণসহ বলা ([[ServicesSource]]) --}}
                    <section class="sv-card" data-sv="services">
                        <h2>{{ __('system_admin::server.ui.services') }}</h2>
                        @if (($s['services']['state'] ?? null) === 'unavailable')
                            @include('system_admin::server.partials.none', ['item' => $s['services']])
                        @else
                            @php($sv = $s['services'])
                            <table class="sv-tbl"><tbody>
                                @forelse ($sv['channels'] as $ch)
                                    <tr data-channel="{{ $ch['channel'] }}"><td>{{ __('system_admin::server.ui.svc_'.$ch['channel']) }}</td>
                                        <td><span class="sv-pill" data-state="{{ $ch['state'] }}">{{ $ch['state'] === 'ok' ? __('system_admin::server.ui.state_ok') : ($ch['reason_text'] ?? $stateText($ch['state'])) }}</span></td>
                                        <td class="sv-r sv-note">@if ($isPlatform && $ch['on'] > 0){{ __('system_admin::server.ui.svc_companies', ['ok' => $ch['ok'], 'n' => $ch['on']]) }}<br>@endif
                                            @if ($ch['checked_at']){{ __('system_admin::server.ui.svc_checked', ['at' => $when($ch['checked_at'])]) }}@endif</td></tr>
                                @empty
                                    <tr><td colspan="3" class="sv-note">{{ __('system_admin::server.ui.svc_none') }}</td></tr>
                                @endforelse
                                @foreach ($sv['phones'] as $ph)
                                    <tr data-sms-phone><td>{{ __('system_admin::server.ui.svc_sms_phone') }} <span class="sv-note">{{ $ph['name'] }}</span></td>
                                        <td><span class="sv-pill" data-state="{{ $ph['state'] }}">{{ $ph['state'] === 'ok' ? __('system_admin::server.ui.state_ok') : ($ph['reason_text'] ?? $stateText($ph['state'])) }}</span></td>
                                        <td class="sv-r sv-note">{{ __('system_admin::server.ui.svc_seen', ['at' => $when($ph['detail']['last_seen_at'] ?? null)]) }}</td></tr>
                                @endforeach
                                <tr data-sms-waiting><td>{{ __('system_admin::server.ui.svc_sms_waiting') }}</td>
                                    <td colspan="2" class="sv-r">@if ($ok($sv['sms_waiting'])){{ Format::item($sv['sms_waiting'], 0) }}
                                        @if ($sv['sms_waiting']['state'] === 'warn') <span class="sv-pill" data-state="warn">{{ $sv['sms_waiting']['reason_text'] }}</span>@endif
                                    @else<span class="sv-note">{{ $sv['sms_waiting']['reason_text'] }}</span>@endif</td></tr>
                                <tr data-sms-balance><td>{{ __('system_admin::server.ui.svc_sms_balance') }}</td>
                                    <td colspan="2">@include('system_admin::server.partials.none', ['item' => $sv['sms_balance']])</td></tr>
                                <tr data-drive><td>{{ __('system_admin::server.ui.svc_drive') }}</td>
                                    <td colspan="2">@if ($ok($sv['drive']))<span class="sv-pill" data-state="{{ $sv['drive']['state'] }}">{{ $sv['drive']['state'] === 'ok' ? __('system_admin::server.ui.state_ok') : ($sv['drive']['reason_text'] ?? $stateText($sv['drive']['state'])) }}</span>
                                        @if (! empty($sv['drive']['detail']['at'])) <span class="sv-note">{{ $when($sv['drive']['detail']['at']) }}</span>@endif
                                    @else @include('system_admin::server.partials.none', ['item' => $sv['drive']]) @endif</td></tr>
                            </tbody></table>
                        @endif
                    </section>

                    @if ($isPlatform)
                        {{-- ⭐ কোম্পানিভেদে ব্যবহার, ৩০ দিন — কেবল গোনা; ডাটার মাপ কোম্পানি ধরে ভাগ হয় না, তাই কারণসহ বলা --}}
                        <section class="sv-card" data-sv="usage">
                            <h2>{{ __('system_admin::server.ui.usage') }} <span class="sv-side">{{ __('system_admin::server.ui.last_30_days') }}</span></h2>
                            <div class="sv-wide"><table class="sv-tbl"><thead><tr><th>{{ __('system_admin::server.ui.company') }}</th><th class="sv-r">{{ __('system_admin::server.ui.users') }}</th><th class="sv-r">{{ __('system_admin::server.ui.branches') }}</th><th class="sv-r">{{ __('system_admin::server.ui.sign_ins') }}</th><th class="sv-r">{{ __('system_admin::server.ui.copilot_questions') }}</th></tr></thead><tbody>
                                @foreach ($board['access'] as $a)
                                    <tr data-usage="{{ $a['id'] }}"><td>{{ $a['name'] }}</td>
                                        <td class="sv-r">{{ number_format($a['usage']['people']) }}</td><td class="sv-r">{{ number_format($a['usage']['branches']) }}</td>
                                        <td class="sv-r">{{ number_format($a['usage']['sign_ins_30d']) }}</td><td class="sv-r">{{ number_format($a['usage']['questions_30d']) }}</td></tr>
                                @endforeach
                            </tbody></table></div>
                            @include('system_admin::server.partials.none', ['item' => ['reason' => 'one_database', 'reason_text' => __('system_admin::server.reason.one_database')]])
                        </section>
                    @else
                        {{-- ⭐ কে দেখেছে — প্রতিটা দেখা লগে (মালিক, ৭ ডিসেম্বর ২০২৬) --}}
                        <section class="sv-card" data-sv="who-viewed">
                            <h2>{{ __('system_admin::server.ui.who_viewed') }} <span class="sv-side">{{ __('system_admin::server.ui.last_7_days') }}</span></h2>
                            <table class="sv-tbl"><tbody>
                                @forelse ($board['who_viewed'] as $v)
                                    <tr><td>{{ $v['name'] }}</td><td>{{ __('system_admin::server.ui.as_'.$v['as']) }}</td><td class="sv-r">{{ $when($v['last']) }} · {{ __('system_admin::server.ui.times', ['n' => $v['times']]) }}</td></tr>
                                @empty
                                    <tr><td class="sv-note">{{ __('system_admin::server.ui.nobody_viewed') }}</td></tr>
                                @endforelse
                            </tbody></table>
                        </section>
                    @endif
                </div>
            @endif

            {{-- ── "মালিককে দেখতে দিন" — নমুনার শেষ সারি; কেবল এই কোম্পানির সুপার অ্যাডমিন, কেবল নিজ সার্ভারে ── --}}
            @if ($ownerSwitch !== null && ! $isPlatform)
                <form class="sv-card sv-switchrow" data-sv="owner-switch" method="POST" action="{{ route('system_admin.server.owner') }}">@csrf
                    @include('system_admin::partials.switch', ['name' => 'owner_may_see', 'label' => __('system_admin::server.setting.owner_may_see'), 'checked' => $ownerSwitch['on']])
                    <span><span class="sv-note">{{ __('system_admin::server.ui.as_super_admin') }} ›</span> <b>{{ __('system_admin::server.setting.owner_may_see') }}</b>
                        <span class="sv-note">— {{ __('system_admin::server.ui.owner_switch_note') }}</span></span>
                    <button type="submit" class="sv-btn">{{ __('system_admin::server.ui.save') }}</button>
                </form>
            @elseif (($board['as'] ?? null) === 'owner')
                <p class="sv-note" data-sv="owner-switch">{{ __('system_admin::server.ui.owner_let_in') }}</p>
            @endif

            @if ($isPlatform)
                {{-- ── গ্রাহকদের সার্ভার দেখার অনুমতি — কেবল প্ল্যাটফর্ম অ্যাডমিন ── --}}
                <section class="sv-card" data-sv="access">
                    <h2>{{ __('system_admin::server.ui.access') }} <span class="sv-side">{{ __('system_admin::server.ui.access_note') }}</span></h2>
                    <div class="sv-wide"><table class="sv-tbl"><thead><tr><th>{{ __('system_admin::server.ui.company') }}</th><th>{{ __('system_admin::server.ui.hosting') }}</th><th>{{ __('system_admin::server.ui.screen') }}</th><th>{{ __('system_admin::server.ui.who_sees') }}</th>@if ($mayChangeHosting)<th><span class="sr-only">{{ __('system_admin::server.ui.change') }}</span></th>@endif</tr></thead><tbody>
                        @foreach ($board['access'] as $a)
                            <tr data-company="{{ $a['id'] }}"><td>{{ $a['name'] }}@unless ($a['active']) <span class="sv-note">({{ __('core.state.inactive') }})</span>@endunless</td>
                                @if ($mayChangeHosting)
                                    {{-- ⓘ সারির ফর্ম — হোস্টিং আর পর্দার সুইচ; বোতাম শেষ ঘরে (form="…") --}}
                                    <td><select class="sv-select" name="hosting" form="sv-acc-{{ $a['id'] }}" aria-label="{{ __('system_admin::server.ui.hosting') }} — {{ $a['name'] }}">
                                        @foreach (['own', 'shared'] as $kind)<option value="{{ $kind }}" @selected($a['hosting'] === $kind)>{{ __('system_admin::server.hosting_'.$kind) }}</option>@endforeach
                                    </select></td>
                                    <td>@include('system_admin::partials.switch', ['name' => 'screen_on', 'form' => 'sv-acc-'.$a['id'], 'label' => __('system_admin::server.setting.screen_on').' — '.$a['name'], 'checked' => $a['screen_on']])</td>
                                @else
                                    <td>{{ __('system_admin::server.hosting_'.$a['hosting']) }}</td>
                                    <td>@if ($a['hosting'] === 'own')<span class="sv-pill" data-state="{{ $a['screen_on'] ? 'ok' : 'info' }}">{{ $a['screen_on'] ? __('system_admin::server.ui.on') : __('system_admin::server.ui.off') }}</span>@else<span class="sv-note">{{ __('system_admin::server.ui.not_needed') }}</span>@endif</td>
                                @endif
                                <td class="sv-note">{{ $a['hosting'] === 'shared' ? __('system_admin::server.ui.sees_usage_only') : ($a['screen_on'] ? ($a['owner_may_see'] ? __('system_admin::server.ui.sees_admin_owner') : __('system_admin::server.ui.sees_admin')) : __('system_admin::server.ui.sees_nobody')) }}</td>
                                @if ($mayChangeHosting)
                                    <td class="sv-r"><form id="sv-acc-{{ $a['id'] }}" method="POST" action="{{ route('system_admin.server.access', $a['id']) }}">@csrf
                                        <button type="submit" class="sv-btn">{{ __('system_admin::server.ui.save') }}<span class="sr-only"> — {{ $a['name'] }}</span></button></form></td>
                                @endif</tr>
                        @endforeach
                    </tbody></table></div>
                </section>
            @endif
        @endif
    </div>
</x-layouts.app>
