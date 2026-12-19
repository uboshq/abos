{{-- ⭐ বিউটি — প্যাকেজ আর সদস্যপদের পরিকল্পনা ([[PrepaidSaleController::plans()]]); দাম আর ভ্যাটের হার এখানে, বেচা গ্রাহকের পাতা থেকে --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::prepaid.plans_title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::prepaid.plans_title')" :subtitle="__('beauty::prepaid.plans_hint')" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)">{{ session('status') }}</p> @endif
    <x-ui.errors />

    <div class="grid gap-3 md:grid-cols-2">
        @foreach ([['package', $packages], ['membership', $memberships]] as [$kind, $rows])
            <section data-boxed data-plans="{{ $kind }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                <h2 class="mb-2 font-semibold">{{ __('beauty::guest.kind.'.$kind) }}</h2>
                @if ($rows->isEmpty())
                    <x-ui.empty-state :message="__('beauty::prepaid.no_plans')" />
                @else
                    <table class="ui-list w-full">
                        <thead><tr>
                            <th scope="col" class="text-left">{{ __('beauty::guest.name') }}</th>
                            <th scope="col" class="text-right">{{ __('beauty::prepaid.price') }}</th>
                            <th scope="col" class="text-left">{{ $kind === 'package' ? __('beauty::prepaid.validity_days') : __('beauty::prepaid.period') }}</th>
                            <th scope="col"></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($rows as $p)
                                <tr data-plan-row="{{ $p->public_id }}">
                                    <td>{{ $p->name_en }} @unless ($p->is_active) <x-ui.badge tone="draft">{{ __('beauty::prepaid.off') }}</x-ui.badge> @endunless</td>
                                    <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($p->price) }}</td>
                                    <td>{{ $kind === 'package' ? ($p->validity_days ?? '—') : __('beauty::prepaid.periods.'.$p->period) }}</td>
                                    <td class="text-right">
                                        <form method="POST" action="{{ route('beauty.prepaid.plans.toggle', [$kind, $p->public_id]) }}">
                                            @csrf
                                            <x-ui.button type="submit" tone="ghost">{{ $p->is_active ? __('beauty::prepaid.turn_off') : __('beauty::prepaid.turn_on') }}</x-ui.button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <x-ui.list-totals :rows="$rows" />
                    <x-ui.pager :rows="$rows" />
                @endif
            </section>
        @endforeach
    </div>

    <section data-boxed data-plan-form class="mt-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::prepaid.new_plan') }}</h2>
        <form method="POST" action="{{ route('beauty.prepaid.plans.store') }}" class="grid gap-2 sm:grid-cols-3">
            @csrf
            <x-ui.select name="kind" :label="__('beauty::prepaid.kind')" :options="['package' => __('beauty::guest.kind.package'), 'membership' => __('beauty::guest.kind.membership')]" required />
            <x-ui.field name="name_en" :label="__('beauty::prepaid.name_en')" required />
            <x-ui.field name="name_bn" :label="__('beauty::prepaid.name_bn')" />
            <x-ui.field name="price" :label="__('beauty::prepaid.price')" numeric required />
            <x-ui.select name="vat_rate_id" :label="__('beauty::prepaid.vat')" :options="$taxes" placeholder="—" />
            <x-ui.field name="validity_days" type="number" :label="__('beauty::prepaid.validity_days')" :hint="__('beauty::prepaid.package_only')" />
            <x-ui.select name="period" :label="__('beauty::prepaid.period')" :options="collect(\App\Modules\Beauty\Prepaid\BeautyPrepaidStore::PERIOD_MONTHS)->keys()->mapWithKeys(fn ($k) => [$k => __('beauty::prepaid.periods.'.$k)])->all()" placeholder="—" :hint="__('beauty::prepaid.membership_only')" />
            <x-ui.field name="discount_percent" :label="__('beauty::prepaid.discount_percent')" numeric :hint="__('beauty::prepaid.membership_only')" />
            <x-ui.field name="freeze_max_days" type="number" :label="__('beauty::prepaid.freeze_max_days')" :hint="__('beauty::prepaid.membership_only')" />
            <p class="text-xs text-(--color-ink-muted) sm:col-span-3">{{ __('beauty::prepaid.lines_hint') }}</p>
            @for ($i = 0; $i < 3; $i++)
                <x-ui.select :name="'service_id['.$i.']'" :id="'plan-svc-'.$i" :label="__('beauty::prepaid.service')" :options="$services" placeholder="—" />
                <x-ui.field :name="'sessions['.$i.']'" :id="'plan-sessions-'.$i" type="number" :label="__('beauty::prepaid.sessions')" />
                <div></div>
            @endfor
            <div><x-ui.button type="submit" tone="primary">{{ __('beauty::guest.save') }}</x-ui.button></div>
        </form>
    </section>
</x-layouts.app>
