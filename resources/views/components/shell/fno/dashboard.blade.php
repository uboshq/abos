{{--
    ⭐ F&O রূপের হোম — Finance and Operations-এর "Dashboard" (CHECKLIST d365-finance-operations #12–#16)।

    উপরে পুরো চওড়া ২৭২px পটি, তাতে কোম্পানির নাম (Microsoft-এর ব্যানারের ছবি ওদের নিজের, তাই আমরা ওটা নিই না — একই মাপের নেভি
    পটি); নিচে বাঁয়ে মাসের ক্যালেন্ডার আর "আমার কাজ"-এর লিংক, ডানে "ওয়ার্কস্পেস" — প্রতিটা মডিউল একটা সাদা টালি (২৫২ × ৮২)।

    ⛔ একটাও নতুন সংখ্যা নয়, একটাও বাদ নয়: এই ফাইলটা [[workspace.home]]-এর ভিতর থেকে `@include` হয়, তাই "আমার কাজ" হোমেরই
    `$todayWork` / `$waiting` (একই সংখ্যা, একই লিংক); হোমের বাকি অংশ — চার্ট, সূচক, টাকার বাক্স — এর নিচে থেকেই যায়।
--}}
@php
    $fnoCompany = \App\Models\Company::query()->find(\App\Core\Support\CompanyContext::id());
    $fnoToday = now();
    $fnoFirst = $fnoToday->copy()->startOfMonth();
    $fnoLead = $fnoFirst->dayOfWeek; // ⓘ রবিবার = ০, F&O-র ক্যালেন্ডারের মতো রবি থেকে
    $fnoDays = $fnoToday->daysInMonth;
    $fnoWork = ($layout->shows('exceptions') ? $todayWork->concat($waiting) : collect())->values();
    $fnoModules = collect($menu)->map(function (array $module) {
        $first = collect($module['groups'])->flatten(1)->firstWhere('url', '!==', null);

        return $first ? ['label' => $module['label'], 'icon' => $module['icon'], 'url' => $first['url']] : null;
    })->filter()->values();
    $fnoWeek = ['রবি', 'সোম', 'মঙ্গল', 'বুধ', 'বৃহঃ', 'শুক্র', 'শনি'];
    if (app()->getLocale() === 'en') {
        $fnoWeek = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
    }
@endphp

<section data-fno-dash class="fno-dash" aria-label="{{ __('core.menu.dashboard') }}">
    <div class="fno-banner">
        <h2 class="fno-banner-h">{{ __('fno.welcome', ['company' => $fnoCompany?->name() ?? 'ABOS']) }}</h2>
    </div>

    <div class="fno-dash-body">
        <div class="fno-dash-left">
            <div class="fno-cal" aria-label="{{ $fnoToday->translatedFormat('F Y') }}">
                <p class="fno-cal-m"><span>{{ $fnoToday->translatedFormat('F') }}</span> <span class="tabular">{{ $fnoToday->format('Y') }}</span></p>
                <table>
                    <thead><tr>@foreach ($fnoWeek as $d)<th scope="col">{{ $d }}</th>@endforeach</tr></thead>
                    <tbody>
                        @for ($cell = 0, $day = 1; $day <= $fnoDays; $cell += 7)
                            <tr>
                                @for ($i = 0; $i < 7; $i++)
                                    @if (($cell + $i) < $fnoLead || $day > $fnoDays)
                                        <td></td>
                                    @else
                                        <td @class(['tabular', 'is-today' => $day === $fnoToday->day]) @if ($day === $fnoToday->day) aria-current="date" @endif>{{ $day++ }}</td>
                                    @endif
                                @endfor
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>

            @if ($fnoWork->isNotEmpty())
                <h2 class="fno-work-h">{{ __('fno.my_work') }}</h2>
                <ul class="fno-work" data-fno-work>
                    @foreach ($fnoWork as $widget)
                        <li><a href="{{ $widget->href }}"><span class="min-w-0 truncate">{{ $widget->label }}</span> <b class="tabular">{{ $widget->value }}</b></a></li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="fno-dash-tiles">
            <h2 class="fno-sec">{{ __('fno.workspaces') }}</h2>
            <div class="fno-tiles" data-fno-tiles>
                @foreach ($fnoModules as $module)
                    <a href="{{ $module['url'] }}" class="fno-tile">
                        <x-ui.icon :name="$module['icon']" :size="32" drawn class="shrink-0" />
                        <span>{{ $module['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</section>
