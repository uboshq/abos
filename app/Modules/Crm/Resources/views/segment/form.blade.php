{{--
    গ্রাহকের ভাগ — নতুন বা বদল; নিয়মের ভাগে নিয়ম, হাতে বাছায় সদস্য ([[SegmentController]], নিয়ম [[Segments]]-এ)।
--}}
@php
    $editing = $segment->exists;
    $now = [];
    foreach ((array) $segment->rules as $r) {
        $v = $r['value'] ?? true;
        $now[$r['rule']] = is_bool($v) ? ($v ? '1' : '0') : $v;
    }
    $yesNo = ['1' => __('crm::segment.yes'), '0' => __('crm::segment.no')];
    $customerOptions = collect($customers)->pluck('label', 'id')->all();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $editing ? $segment->name : __('crm::segment.new') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$editing ? $segment->name : __('crm::segment.new')" :subtitle="__('crm::segment.segments_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <form method="POST" action="{{ $editing ? route('crm.segment.update', $segment->id) : route('crm.segment.store') }}" class="space-y-4">
        @csrf
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-ui.field name="name" :label="__('crm::segment.name')" required :value="old('name', $segment->name)" />
            <x-ui.select name="kind" id="segment-kind" :label="__('crm::segment.kind')" required
                         :options="__('crm::segment.kinds')" :selected="old('kind', $segment->kind)"
                         :hint="$editing ? __('crm::segment.kind_fixed') : null" />
            @if ($count !== null)
                <p class="self-end text-sm">{{ __('crm::segment.count') }}: <strong>{{ $count }}</strong></p>
            @endif
        </section>

        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
            <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::segment.rules') }}
                <span class="block text-xs font-normal text-(--color-ink-muted)">{{ __('crm::segment.rules_hint') }}</span></h2>
            <x-ui.select name="rules[branch]" id="rule-branch" :label="__('crm::segment.rule.branch')"
                         :options="$branches->all()" :placeholder="__('crm::segment.any')"
                         :selected="old('rules.branch', $now['branch'] ?? null)" />
            <x-ui.field name="rules[customer_type]" id="rule-customer-type" :label="__('crm::segment.rule.customer_type')"
                        :value="old('rules.customer_type', $now['customer_type'] ?? null)" />
            <x-ui.select name="rules[mark]" id="rule-mark" :label="__('crm::segment.rule.mark')"
                         :options="$marks->all()" :placeholder="__('crm::segment.any')"
                         :selected="old('rules.mark', $now['mark'] ?? null)" />
            <x-ui.select name="rules[tier]" id="rule-tier" :label="__('crm::segment.rule.tier')"
                         :options="$tiers->all()" :placeholder="__('crm::segment.any')"
                         :selected="old('rules.tier', $now['tier'] ?? null)" />
            <x-ui.select name="rules[has_phone]" id="rule-has-phone" :label="__('crm::segment.rule.has_phone')"
                         :options="$yesNo" :placeholder="__('crm::segment.any')"
                         :selected="old('rules.has_phone', $now['has_phone'] ?? null)" />
            <x-ui.select name="rules[has_email]" id="rule-has-email" :label="__('crm::segment.rule.has_email')"
                         :options="$yesNo" :placeholder="__('crm::segment.any')"
                         :selected="old('rules.has_email', $now['has_email'] ?? null)" />
            @foreach (['created_within_days', 'bought_within_days', 'not_bought_days'] as $days)
                <x-ui.field :name="'rules[' . $days . ']'" :id="'rule-' . $days" type="number" min="1" max="3650"
                            :label="__('crm::segment.rule.' . $days)" :value="old('rules.' . $days, $now[$days] ?? null)" />
            @endforeach
            {{-- ⭐ অন্য মডিউলের নিয়ম — যেমন বিউটির শেষ আসা, সেবা, খরচ (পরিকল্পনা ৭১; [[\App\Core\Contracts\ContributesSegmentRules]]) --}}
            @foreach (($contributed ?? []) as $key => $r)
                @if ($r['kind'] === 'choice')
                    <x-ui.select :name="'rules[' . $key . ']'" :id="'rule-' . $key" :label="$r['label']"
                                 :options="$r['options'] ?? []" :placeholder="__('crm::segment.any')"
                                 :selected="old('rules.' . $key, $now[$key] ?? null)" />
                @else
                    <x-ui.field :name="'rules[' . $key . ']'" :id="'rule-' . $key" type="number" min="1" :step="$r['kind'] === 'money' ? 'any' : '1'"
                                :label="$r['label']" :value="old('rules.' . $key, $now[$key] ?? null)" />
                @endif
            @endforeach
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.segment.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>

    @if ($editing && $segment->kind === 'static')
        <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('crm::segment.members') }}</h2>
            <form method="POST" action="{{ route('crm.segment.add', $segment->id) }}" class="mb-3 flex items-end gap-2">
                @csrf
                <x-ui.select name="customer_id" id="segment-customer" :label="__('crm::segment.customer')" required
                             :options="$customerOptions" />
                <x-ui.button type="submit" tone="secondary" icon="plus">{{ __('crm::segment.add') }}</x-ui.button>
            </form>
            <table class="ui-list w-full text-sm">
                <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <td>{{ $member->drillLabel() }}</td>
                            <td class="w-24 text-right">
                                <form method="POST" action="{{ route('crm.segment.remove', [$segment->id, $member->id]) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="danger">{{ __('crm::segment.remove') }}</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    @if ($editing && ! $segment->retired_at)
        <form method="POST" action="{{ route('crm.segment.retire', $segment->id) }}" class="mt-4">
            @csrf
            <x-ui.button type="submit" tone="danger" :title="__('crm::segment.retire_hint')">{{ __('crm::segment.retire') }}</x-ui.button>
        </form>
    @endif
</x-layouts.app>
