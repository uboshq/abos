{{--
    লিডের পাতায় CRM-এর অংশ — স্কোর কোথা থেকে, আর একই মানুষ কি আগে থেকে আছে ([[LeadScoring]], [[LeadDuplicates]])।
    বিক্রির লিডের পাতা কেবল এটাকে ডাকে; CRM বন্ধ বা রুট না থাকলে কিছুই আঁকা হয় না।

    ⛔ একই-লিডের তালিকা দেখার দেয়ালে ছাঁকা: বিক্রয়কর্মী কেবল নিজের লিড দেখেন, গ্রাহক কেবল গ্রাহক দেখার চাবিতে আর
    নিজের শাখার — অন্যের লিডের নম্বরও এখানে ফাঁস হয় না।
--}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    $user = auth()->user();
    $parts = app(\App\Modules\Crm\Services\LeadScoring::class)->parts($lead);
    $rules = \App\Modules\Crm\Models\ScoreRule::query()->whereIn('code', array_column($parts, 'code'))->get()->keyBy('code');
    $open = in_array($lead->status, [\App\Modules\Sales\Models\Lead::NEW, \App\Modules\Sales\Models\Lead::CONTACTED, \App\Modules\Sales\Models\Lead::QUALIFIED], true);
    $found = $open ? app(\App\Modules\Crm\Services\LeadDuplicates::class)->for($lead) : ['leads' => [], 'customers' => []];
    $twins = $found['leads'] === [] ? collect()
        : app(\App\Modules\Sales\Services\LeadService::class)->visibleTo($user)->whereIn('id', $found['leads'])->orderBy('id')->get();
    $sameCustomers = $found['customers'] === [] || ! $user?->can('customer.view') ? collect()
        : \App\Modules\Customer\Models\Customer::query()->inViewedBranch()->whereIn('id', $found['customers'])->orderBy('id')->get();
    $canMerge = (bool) $user?->can('sales.lead.manage');
    /* ⭐ পরের কাজ আর কলের খাতা — "আমার দিন"-এর একই কাজ ([[ActivityController]]) */
    $canWork = (bool) $user?->can('crm.activity.view');
    $steps = $canWork ? \App\Modules\Crm\Models\Activity::query()->where('lead_id', $lead->id)
        ->orderByRaw("case when status = 'open' then 0 else 1 end")->orderByDesc('due_at')->limit(8)->get() : collect();
    $dial = $lead->phone && $fieldGuard->seesContact() ? preg_replace('/[^0-9+]/', '', (string) $lead->phone) : null;
    /* ⭐ জেতা/হারা লিড থেকে শেখা সম্ভাবনা — চলতি ওজনে এখনই গোনা, তাই নতুন লিডেও ([[LeadChance]]) */
    $learned = $open ? \App\Modules\Crm\Models\LeadModel::query()->first() : null;
    $likely = $learned ? \App\Modules\Crm\Services\LeadChance::chance($lead, $learned->weights) : null;
    /* ⭐ দ্বিতীয় ফাঁক ৯ — কার্ডের ছবি আর একত্র করার ইতিহাস */
    $card = app(\App\Modules\Crm\Services\CardReader::class)->cardOf($lead);
    $merges = app(\App\Modules\Crm\Services\LeadDuplicates::class)->historyOf($lead);
@endphp

<section data-boxed data-crm-lead class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-3 font-semibold">{{ __('crm::lead.title') }}</h2>

    <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
        <dt class="text-(--color-ink-muted)">{{ __('crm::lead.score') }}</dt>
        <dd>
            <strong>{{ (int) $lead->score }}</strong>
            @if ($parts !== [])
                <span class="text-(--color-ink-muted)">
                    ({{ collect($parts)->map(fn ($p) => ($rules[$p['code']]?->{app()->getLocale() === 'bn' ? 'name_bn' : 'name_en'} ?: $p['code']) . ' +' . $p['points'])->join(', ') }})
                </span>
            @endif
        </dd>
        @if ($open && $learned)
            <dt class="text-(--color-ink-muted)">{{ __('crm::lead.chance') }}</dt>
            <dd data-lead-chance>
                @if ($likely)
                    <strong>{{ $likely['chance'] }}%</strong>
                    @if ($likely['reasons'] !== [])
                        <span class="text-(--color-ink-muted)">
                            ({{ collect($likely['reasons'])->map(fn ($r) => __('crm::lead.features.' . $r['feature']) . ': ' . __('crm::lead.feature_values.' . $r['value']) . ' ' . ($r['pull'] > 0 ? '▲' : '▼'))->join(', ') }})
                        </span>
                    @endif
                    <span class="block text-xs text-(--color-ink-muted)">{{ __('crm::lead.chance_from', ['won' => $learned->won, 'lost' => $learned->lost]) }}</span>
                @else
                    <span class="text-(--color-ink-muted)">{{ __('crm::lead.chance_none', ['n' => \App\Modules\Crm\Services\LeadChance::MIN_EACH]) }}</span>
                @endif
            </dd>
        @endif
    </dl>

    @if ($twins->isNotEmpty() || $sameCustomers->isNotEmpty())
        <h3 class="mt-4 mb-2 text-sm font-semibold">{{ __('crm::lead.maybe_same') }}</h3>
        <ul class="space-y-2 text-sm">
            @foreach ($twins as $twin)
                <li class="flex flex-wrap items-center gap-2">
                    <a class="text-(--color-link) hover:underline" href="{{ route('sales.lead.show', $twin->id) }}">{{ $twin->document_no }}</a>
                    <span>{{ $twin->name }} · {{ $twin->phone ? $fieldGuard->phone($twin->phone) : $fieldGuard->email($twin->email) }}</span>
                    @if ($canMerge)
                        <form method="POST" action="{{ route('crm.lead.merge', [$lead->id, $twin->id]) }}">
                            @csrf
                            <x-ui.button type="submit" tone="secondary">{{ __('crm::lead.merge_here', ['no' => $twin->document_no]) }}</x-ui.button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('crm.lead.dismiss', [$lead->id, $twin->id]) }}">
                        @csrf
                        <x-ui.button type="submit" tone="secondary">{{ __('crm::lead.not_same') }}</x-ui.button>
                    </form>
                </li>
            @endforeach
            @foreach ($sameCustomers as $customer)
                <li class="flex flex-wrap items-center gap-2">
                    <span>{{ __('crm::lead.already_customer') }}</span>
                    <a class="text-(--color-link) hover:underline" href="{{ route('customer.show', $customer) }}">{{ $customer->nameWithPoint() }} · {{ $customer->code }}</a>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($canWork)
        <h3 class="mt-4 mb-2 text-sm font-semibold">{{ __('crm::activity.on_lead') }}
            @if ($dial)
                <a class="ml-2 font-normal text-(--color-link) hover:underline" href="tel:{{ $dial }}" data-call>{{ __('crm::activity.call') }} {{ $lead->phone }}</a>
            @endif
        </h3>
        <ul class="space-y-1 text-sm" data-lead-steps>
            @forelse ($steps as $step)
                <li>
                    <span class="tabular-nums">{{ $step->due_at->format('d M, H:i') }}</span>
                    · {{ __('crm::activity.kind.' . $step->kind) }} · {{ $step->subject }}
                    <span class="text-(--color-ink-muted)">· {{ __('crm::activity.status.' . $step->status) }}@if ($step->outcome) — {{ $step->outcome }}@endif</span>
                </li>
            @empty
                <li class="text-(--color-ink-muted)">{{ __('crm::activity.nothing') }}</li>
            @endforelse
        </ul>
        <form method="POST" action="{{ route('crm.activity.store') }}" class="mt-3 grid gap-2 sm:grid-cols-2">
            @csrf
            <input type="hidden" name="lead_id" value="{{ $lead->id }}">
            <x-ui.select name="kind" id="lead-step-kind" :label="__('crm::activity.what')"
                         :options="collect(\App\Modules\Crm\Services\Activities::KINDS)->mapWithKeys(fn ($k) => [$k => __('crm::activity.kind.' . $k)])->all()" :selected="'call'" required />
            <x-ui.field name="subject" id="lead-step-subject" :label="__('crm::activity.subject')" required />
            <x-ui.field name="due_at" id="lead-step-due" type="datetime-local" :label="__('crm::activity.when')" :value="now()->format('Y-m-d\TH:i')" required />
            <x-ui.field name="outcome" id="lead-step-outcome" :label="__('crm::activity.outcome')" />
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="happened" value="0">
                <input type="checkbox" name="happened" value="1">
                {{ __('crm::activity.happened') }}
            </label>
            <div>
                <x-ui.button type="submit" tone="secondary">{{ __('crm::activity.add') }}</x-ui.button>
            </div>
        </form>
    @endif

    {{-- ⭐ দ্বিতীয় ফাঁক ৯ — কার্ডের ছবি, আর একত্র করার ইতিহাস ([[CardReader]], [[LeadDuplicates::historyOf()]]) --}}
    @if ($card)
        <p class="mt-3 text-sm"><a class="text-(--color-link) underline" href="{{ route('crm.card.image', $lead->id) }}" target="_blank" rel="noopener">{{ __('crm::card.open_card') }}</a></p>
    @endif
    @if ($merges->isNotEmpty())
        <h3 class="mt-4 mb-1 text-sm font-semibold">{{ __('crm::card.merges') }}</h3>
        <ul class="space-y-2 text-sm" data-lead-merges>
            @foreach ($merges as $merge)
                <li>
                    @if ((int) $merge->kept_lead_id === (int) $lead->id)
                        {{ __('crm::card.merged_in', ['no' => $merge->dropped_no, 'who' => $merge->mergedBy?->name ?? '-', 'at' => $merge->merged_at->format('d M Y, H:i')]) }}
                        <span class="block text-xs text-(--color-ink-muted)">
                            {{ __('crm::card.merge_before', ['name' => $merge->dropped_before['name'] ?? '-', 'phone' => $fieldGuard->phone($merge->dropped_before['phone'] ?? '') ?: '-', 'email' => $fieldGuard->email($merge->dropped_before['email'] ?? '') ?: '-']) }}
                            @if ($merge->filled !== [])
                                · {{ __('crm::card.merge_filled', ['list' => implode(', ', array_keys($merge->filled))]) }}
                            @endif
                            · {{ __('crm::card.merge_moved', ['a' => $merge->moved['activities'] ?? 0, 'o' => $merge->moved['opportunities'] ?? 0, 'w' => $merge->moved['web_form_entries'] ?? 0, 'f' => $merge->moved['followups_stopped'] ?? 0]) }}
                        </span>
                    @else
                        {{ __('crm::card.merged_into', ['no' => $merge->kept?->document_no ?? '-', 'who' => $merge->mergedBy?->name ?? '-', 'at' => $merge->merged_at->format('d M Y, H:i')]) }}
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
