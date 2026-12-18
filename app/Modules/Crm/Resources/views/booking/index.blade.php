{{-- বুকিং লিংক — কর্মীর দিক: লিংক, সামনের সাক্ষাৎ, নতুন লিংক ([[BookingPageController]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::booking.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::booking.title')" :subtitle="__('crm::booking.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('crm::booking.links') }}</h2>
        <table class="ui-list w-full text-sm" data-pages>
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::booking.link_title') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::booking.owner') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::booking.when_open') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::booking.address') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::booking.state') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pages as $p)
                    <tr>
                        <td>{{ $p->title }}</td>
                        <td>{{ $owners[$p->owner_user_id] ?? '-' }}</td>
                        <td>
                            {{ collect($p->weekdays)->map(fn ($d) => __('crm::booking.day.' . $d))->implode(', ') }}
                            · {{ $p->day_start }}–{{ $p->day_end }} · {{ __('crm::booking.minutes', ['n' => $p->duration_minutes]) }}
                        </td>
                        <td>
                            @if ($p->is_active)
                                <input type="text" readonly value="{{ route('crm.book.public', $p->token) }}" aria-label="{{ __('crm::booking.address') }}"
                                       class="w-72 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-xs">
                            @else
                                -
                            @endif
                        </td>
                        <td>
                            @if ($p->is_active)
                                <form method="POST" action="{{ route('crm.booking.close', $p->id) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ __('crm::booking.close') }}</x-ui.button>
                                </form>
                            @else
                                <x-ui.badge tone="draft">{{ __('crm::booking.closed') }}</x-ui.badge>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('crm::booking.no_links') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('crm::booking.upcoming') }}</h2>
        <table class="ui-list w-full text-sm" data-upcoming>
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::booking.when') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::booking.who') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::booking.link_title') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::booking.cancel') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($upcoming as $b)
                    <tr>
                        <td class="tabular-nums">{{ $b->starts_at->format('d M Y, H:i') }}</td>
                        <td>{{ $b->name }} <span class="text-(--color-ink-muted)">{{ $b->phone !== null ? $fieldGuard->phone($b->phone) : $fieldGuard->email($b->email) }}</span></td>
                        <td>{{ $titles[$b->page_id] ?? '-' }}</td>
                        <td>
                            <form method="POST" action="{{ route('crm.booking.cancel', $b->id) }}" class="flex items-center gap-2">
                                @csrf
                                <input type="text" name="reason" required maxlength="200" aria-label="{{ __('crm::booking.reason') }}" placeholder="{{ __('crm::booking.reason') }}"
                                       class="w-40 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-xs">
                                <x-ui.button type="submit" tone="secondary">{{ __('crm::booking.cancel') }}</x-ui.button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('crm::booking.no_upcoming') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <form method="POST" action="{{ route('crm.booking.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::booking.new_link') }}</h2>
        <x-ui.field name="title" :label="__('crm::booking.link_title')" :value="old('title')" required />
        @if (count($people) > 1)
            <x-ui.select name="owner_user_id" :label="__('crm::booking.owner')" :options="$people" :selected="old('owner_user_id', auth()->id())" />
        @endif
        @if ($branches !== [])
            <x-ui.select name="branch_id" :label="__('crm::booking.branch')" :options="$branches" :selected="old('branch_id')" required />
        @endif
        <x-ui.field name="duration_minutes" type="number" min="10" max="240" :label="__('crm::booking.duration')" :value="old('duration_minutes', 30)" />
        <x-ui.field name="buffer_minutes" type="number" min="0" max="120" :label="__('crm::booking.buffer')" :value="old('buffer_minutes', 0)" />
        <x-ui.field name="day_start" type="time" :label="__('crm::booking.day_start')" :value="old('day_start', '10:00')" />
        <x-ui.field name="day_end" type="time" :label="__('crm::booking.day_end')" :value="old('day_end', '17:00')" />
        <x-ui.field name="notice_hours" type="number" min="0" max="168" :label="__('crm::booking.notice')" :value="old('notice_hours', 4)" />
        <x-ui.field name="horizon_days" type="number" min="1" max="60" :label="__('crm::booking.horizon')" :value="old('horizon_days', 14)" />
        <x-ui.field name="per_day_limit" type="number" min="1" max="50" :label="__('crm::booking.per_day')" :value="old('per_day_limit', 8)" />
        <x-ui.field name="location" :label="__('crm::booking.location')" :value="old('location')" />
        <fieldset class="sm:col-span-2 xl:col-span-3">
            <legend class="mb-1 text-sm font-medium">{{ __('crm::booking.weekdays') }}</legend>
            <div class="flex flex-wrap gap-3">
                @foreach ($days as $d)
                    <label class="flex items-center gap-1 text-sm">
                        <input type="checkbox" name="weekdays[]" value="{{ $d }}" @checked(in_array($d, array_map('intval', (array) old('weekdays', [0, 1, 2, 3, 4, 6])), true))>
                        {{ __('crm::booking.day.' . $d) }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div class="sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
