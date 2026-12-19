{{-- ⭐ বিউটি একাডেমি — এক ব্যাচ ([[AcademyController::batch()]]): ছাত্র, ফি আর কিস্তি আদায়, হাজিরা, সার্টিফিকেট, ব্যাচ শুরু/শেষ --}}
@php
    $box = 'mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm';
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm';
    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $active = $rows->where('state', 'active');
    // ⓘ তালিকার মোট — নিট, পাওয়া, বাকি (কলামে যা দেখায়, তারই যোগ)
    $sumNet = $rows->reduce(fn (string $s, $e): string => bcadd($s, bcsub((string) $e->fee, (string) $e->discount, 4), 4), '0');
    $sumPaid = $rows->reduce(fn (string $s, $e): string => bcadd($s, (string) ($e->paid ?? '0'), 4), '0');
    $sumDue = bcsub($sumNet, $sumPaid, 4);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $batch->name }}</x-slot:title>
    <x-ui.page-header :title="$batch->name.' — '.$batch->course?->name"
        :subtitle="$batch->starts_on?->format('d/m/Y').' – '.($batch->ends_on?->format('d/m/Y') ?? '…').' · '.__('beauty::academy.state.'.$batch->state).' · '.__('beauty::academy.seats', ['n' => $rows->where('state', '!=', 'dropped')->count(), 'cap' => $batch->capacity])" />

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        @if ($batch->state === 'open')
            <form method="POST" action="{{ route('beauty.academy.start', ['batch' => $batch->public_id]) }}">@csrf<x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.start') }}</x-ui.button></form>
        @endif
        @if ($batch->state !== 'closed')
            <form method="POST" action="{{ route('beauty.academy.close', ['batch' => $batch->public_id]) }}" data-academy-close>@csrf<x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.close') }}</x-ui.button></form>
        @endif
    </div>
    <x-ui.errors />

    <section data-boxed data-academy-students class="{{ $box }}">
        <table class="ui-list w-full">
            <thead><tr>
                <th>{{ __('beauty::academy.f.student') }}</th><th class="num">{{ __('beauty::academy.f.net') }}</th><th class="num">{{ __('beauty::academy.f.paid') }}</th><th class="num">{{ __('beauty::academy.f.due') }}</th>
                <th class="num">{{ __('beauty::academy.f.attendance') }}</th><th>{{ __('beauty::academy.f.state') }}</th><th>{{ __('beauty::academy.pay') }}</th><th></th>
            </tr></thead>
            <tbody>
                @foreach ($rows as $e)
                    @php($net = bcsub((string) $e->fee, (string) $e->discount, 4))
                    @php($due = bcsub($net, (string) ($e->paid ?? '0'), 4))
                    <tr data-academy-enrolment="{{ $e->id }}">
                        <td>{{ $e->student?->name }} <span class="text-xs text-(--color-ink-muted)">{{ $e->student?->phone }}</span></td>
                        <td class="num tabular-nums">{{ $money($net) }}</td>
                        <td class="num tabular-nums">{{ $money($e->paid ?? '0') }}</td>
                        <td class="num tabular-nums">{{ $money($due) }}</td>
                        <td class="num tabular-nums">{{ (int) $e->present_days }}/{{ (int) $e->days }}</td>
                        <td>
                            @if ($e->certificate_no)
                                <a class="text-(--color-link) hover:underline" href="{{ route('beauty.academy.certificate', ['batch' => $batch->public_id, 'enrolment' => $e->public_id]) }}" target="_blank">{{ $e->certificate_no }}</a>
                            @else
                                <x-ui.badge :tone="$e->state === 'dropped' ? 'draft' : 'info'">{{ __('beauty::academy.state.'.$e->state) }}</x-ui.badge>
                            @endif
                        </td>
                        <td>
                            @if ($e->state !== 'dropped' && bccomp($due, '0', 4) > 0)
                                <form method="POST" action="{{ route('beauty.academy.pay', ['batch' => $batch->public_id, 'enrolment' => $e->public_id]) }}" class="flex flex-wrap items-end gap-1">
                                    @csrf
                                    <input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                    <input name="amount" inputmode="decimal" required value="{{ bcadd($due, '0', 2) }}" aria-label="{{ __('beauty::academy.pay') }} — {{ $e->student?->name }}" class="{{ $field }} w-28">
                                    <x-ui.money-account name="money_account_id" :accounts="$accounts" compact required />
                                    <x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.pay') }}</x-ui.button>
                                </form>
                            @elseif ($e->state === 'dropped' && bccomp((string) ($e->held ?? '0'), '0', 4) > 0)
                                {{-- ছেড়ে যাওয়া ছাত্রের অগ্রিম: ফেরত, নয়তো রেখে দেওয়া (আয়ে) — আপনা-আপনি আয়ে যায় না --}}
                                <div data-academy-held class="flex flex-col gap-1">
                                    <span class="text-(--color-ink-muted)">{{ __('beauty::academy.held', ['amount' => $money($e->held)]) }}</span>
                                    <form method="POST" action="{{ route('beauty.academy.refund', ['batch' => $batch->public_id, 'enrolment' => $e->public_id]) }}" class="flex flex-wrap items-end gap-1">
                                        @csrf
                                        <input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                        <input name="amount" inputmode="decimal" required value="{{ bcadd((string) $e->held, '0', 2) }}" aria-label="{{ __('beauty::academy.refund') }} — {{ $e->student?->name }}" class="{{ $field }} w-28">
                                        <x-ui.money-account name="money_account_id" :accounts="$accounts" compact required />
                                        <x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.refund') }}</x-ui.button>
                                    </form>
                                    <form method="POST" action="{{ route('beauty.academy.forfeit', ['batch' => $batch->public_id, 'enrolment' => $e->public_id]) }}">@csrf<input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}"><x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.forfeit') }}</x-ui.button></form>
                                </div>
                            @endif
                        </td>
                        <td>
                            @if ($e->state === 'active')
                                <form method="POST" action="{{ route('beauty.academy.certify', ['batch' => $batch->public_id, 'enrolment' => $e->public_id]) }}" class="inline">@csrf<x-ui.button type="submit" tone="primary">{{ __('beauty::academy.certify') }}</x-ui.button></form>
                                <form method="POST" action="{{ route('beauty.academy.drop', ['batch' => $batch->public_id, 'enrolment' => $e->public_id]) }}" class="inline">@csrf<x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.drop') }}</x-ui.button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <x-ui.list-totals :rows="$rows->count()" :totals="[
            ['label' => __('beauty::academy.f.net'), 'value' => $money($sumNet)],
            ['label' => __('beauty::academy.f.paid'), 'value' => $money($sumPaid), 'tone' => 'ok'],
            ['label' => __('beauty::academy.f.due'), 'value' => $money($sumDue), 'tone' => 'bad'],
        ]" />
    </section>

    @if ($batch->state !== 'closed')
        <section data-boxed data-academy-enrol class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('beauty::academy.enrol') }}</h2>
            <form method="POST" action="{{ route('beauty.academy.enrol', ['batch' => $batch->public_id]) }}" class="grid gap-3 sm:grid-cols-4">
                @csrf
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.student') }}</span><input name="name" required maxlength="120" value="{{ old('name') }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.phone') }}</span><input name="phone" maxlength="30" inputmode="tel" value="{{ old('phone') }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.discount') }}</span><input name="discount" inputmode="decimal" value="{{ old('discount') }}" class="{{ $field }}"></label>
                <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('beauty::academy.enrol') }}</x-ui.button></div>
            </form>
        </section>
    @endif

    @if ($active->isNotEmpty())
        <section data-boxed data-academy-attendance class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('beauty::academy.attendance') }}</h2>
            <form method="POST" action="{{ route('beauty.academy.attendance', ['batch' => $batch->public_id]) }}" class="flex flex-col gap-2">
                @csrf
                <label class="flex max-w-xs flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.date') }}</span><input type="date" name="date" required value="{{ old('date', $today) }}" class="{{ $field }}"></label>
                <div class="flex flex-wrap gap-4">
                    @foreach ($active as $e)
                        <label class="flex items-center gap-2"><input type="checkbox" name="present[]" value="{{ $e->id }}" checked> {{ $e->student?->name }}</label>
                    @endforeach
                </div>
                <div><x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.mark') }}</x-ui.button></div>
            </form>
        </section>
    @endif
</x-layouts.app>
