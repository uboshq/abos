{{--
    ⭐ সার্ভিস — ওয়েটারের পর্দা: মেঝে আর "পরিবেশনের অপেক্ষায়" (মালিক, ১৭ ডিসেম্বর ২০২৬; [[ServiceController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; পাতা নতুন করে খুললেই সর্বশেষ অবস্থা।
--}}
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 0))
@php($tones = \App\Modules\Restaurant\Services\FloorBoard::TONES)
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.service') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::menu.service')" :subtitle="__('restaurant::service.lead')" />

    <div class="space-y-4" data-rest-service>

        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <div class="grid gap-4 lg:grid-cols-3">
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 lg:col-span-2" data-service-floor>
                <h2 class="mb-3 font-semibold">{{ __('restaurant::service.floor_h') }}</h2>
                @forelse ($tables->groupBy(fn ($t) => $t->area ?? '—') as $area => $group)
                    <h3 class="mt-2 mb-2 text-sm font-semibold text-(--color-ink-muted)">{{ $area }}</h3>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4">
                        @foreach ($group as $t)
                            @php($state = $states[$t->id] ?? 'free')
                            @php($o = $live[$t->id] ?? null)
                            <div class="rounded-(--radius-card) border border-(--color-border) p-3" data-service-table="{{ $t->code }}" data-state="{{ $state }}">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-lg font-bold">{{ $t->code }}</p>
                                    <x-ui.badge :tone="$tones[$state] ?? 'draft'">{{ __('restaurant::tables.state_'.$state) }}</x-ui.badge>
                                </div>
                                @if ($o)
                                    <p class="text-sm"><a class="underline" href="{{ route('restaurant.order.show', $o->id) }}">{{ $o->order_no }}</a> · {{ __('restaurant::service.guests', ['n' => $o->covers]) }}</p>
                                    @if ($alertMin > 0 && $o->minutesOpen() >= $alertMin)
                                        {{-- ⭐ অনেকক্ষণ খোলা টেবিল লাল — বিল ভুলে যাওয়া বা অতিথি অপেক্ষায় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬) --}}
                                        <p class="text-xs font-semibold text-(--color-danger)" data-long-open role="status">{{ __('restaurant::orders.long_open', ['n' => $o->minutesOpen()]) }} · {{ $o->waiter?->name }}</p>
                                    @else
                                        <p class="text-xs text-(--color-ink-muted)">{{ __('restaurant::orders.minutes', ['n' => $o->minutesOpen()]) }} · {{ $o->waiter?->name }}</p>
                                    @endif
                                    <p class="font-semibold tabular-nums">{{ $money($o->total()) }}</p>
                                    @if ($o->status === 'billed')<x-ui.badge tone="pending">{{ __('restaurant::service.at_counter') }}</x-ui.badge>@endif
                                @elseif ($state === 'cleaning' && $canManage)
                                    <form method="POST" action="{{ route('restaurant.table.cleaned', $t->id) }}" class="mt-2">
                                        @csrf
                                        <x-ui.button type="submit">{{ __('restaurant::tables.mark_cleaned') }}</x-ui.button>
                                    </form>
                                @elseif ($canManage)
                                    <p class="text-xs text-(--color-ink-muted)">{{ $t->seats }} · {{ __('restaurant::tables.shape_'.$t->shape) }}</p>
                                    {{-- ⭐ এক চাপে এই টেবিলেরই অর্ডার খোলে, সোজা পদ যোগের পাতায় — আগে খালি ফর্মে যেত, টেবিল আবার বাছতে হত
                                         (গভীর অডিট, ২১ ডিসেম্বর ২০২৬) --}}
                                    <form method="POST" action="{{ route('restaurant.order.store') }}" class="mt-1" data-service-open="{{ $t->code }}">
                                        @csrf
                                        <input type="hidden" name="kind" value="dine_in">
                                        <input type="hidden" name="table_id" value="{{ $t->id }}">
                                        <x-ui.button type="submit">{{ __('restaurant::service.open_table') }}</x-ui.button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @empty
                    <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::tables.none') }}</p>
                @endforelse
            </section>

            <div class="space-y-4">
                <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-service-ready>
                    <h2 class="mb-3 font-semibold">{{ __('restaurant::service.ready_h') }}</h2>
                    @forelse ($ready as $k)
                        @php($line = $lineOrder[$k->source_id] ?? null)
                        <div class="mb-2 flex items-center justify-between gap-2 border-b border-(--color-border) pb-2" data-ready-ticket="{{ $k->id }}">
                            <div>
                                <p class="font-semibold">{{ \App\Core\Support\Money::quantity((string) $k->qty, 3) }} × {{ $k->product?->name() }}</p>
                                <p class="text-xs text-(--color-ink-muted)">{{ $line?->order?->table?->code ?? $k->document_no }} · {{ $k->note }}</p>
                            </div>
                            @if ($canManage)
                                <form method="POST" action="{{ route('restaurant.service.served', $k->id) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="success">{{ __('restaurant::service.served_btn') }}</x-ui.button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::service.nothing_ready') }}</p>
                    @endforelse
                </section>

                <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-service-away>
                    <h2 class="mb-3 font-semibold">{{ __('restaurant::service.away_h') }}</h2>
                    @forelse ($away as $o)
                        <p class="mb-1 text-sm"><a class="underline" href="{{ route('restaurant.order.show', $o->id) }}">{{ $o->order_no }}</a> · {{ __('restaurant::orders.kind_'.$o->kind) }} · {{ $o->guest_name }} · <span class="tabular-nums">{{ $money($o->total()) }}</span> · {{ __('restaurant::orders.status_'.$o->status) }}</p>
                    @empty
                        <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::service.nothing_ready') }}</p>
                    @endforelse
                </section>
            </div>
        </div>
    </div>
</x-layouts.app>
