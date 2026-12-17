{{--
    লিডের পাতায় CRM-এর অংশ — স্কোর কোথা থেকে, আর একই মানুষ কি আগে থেকে আছে ([[LeadScoring]], [[LeadDuplicates]])।
    বিক্রির লিডের পাতা কেবল এটাকে ডাকে; CRM বন্ধ বা রুট না থাকলে কিছুই আঁকা হয় না।

    ⛔ একই-লিডের তালিকা দেখার দেয়ালে ছাঁকা: বিক্রয়কর্মী কেবল নিজের লিড দেখেন, গ্রাহক কেবল গ্রাহক দেখার চাবিতে আর
    নিজের শাখার — অন্যের লিডের নম্বরও এখানে ফাঁস হয় না।
--}}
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
    </dl>

    @if ($twins->isNotEmpty() || $sameCustomers->isNotEmpty())
        <h3 class="mt-4 mb-2 text-sm font-semibold">{{ __('crm::lead.maybe_same') }}</h3>
        <ul class="space-y-2 text-sm">
            @foreach ($twins as $twin)
                <li class="flex flex-wrap items-center gap-2">
                    <a class="text-(--color-link) hover:underline" href="{{ route('sales.lead.show', $twin->id) }}">{{ $twin->document_no }}</a>
                    <span>{{ $twin->name }} · {{ $twin->phone ?: $twin->email }}</span>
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
                    <a class="text-(--color-link) hover:underline" href="{{ route('customer.show', $customer) }}">{{ $customer->name() }} · {{ $customer->code }}</a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
