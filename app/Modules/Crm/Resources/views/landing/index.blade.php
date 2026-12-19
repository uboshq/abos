{{-- ল্যান্ডিং পেজ — কর্মীর দিক: পাতা, দেখা-লিড-হার, নতুন ([[LandingPageController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::landing.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::landing.title')" :subtitle="__('crm::landing.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-list w-full text-sm" data-landing>
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::landing.page_title') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::landing.address') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::landing.views') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::landing.leads') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::landing.rate') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::landing.sources') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::landing.state') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pages as $p)
                    @php($s = $stats[$p->id])
                    <tr>
                        <td>{{ $p->title }}</td>
                        <td>
                            @if ($p->is_active)
                                <input type="text" readonly value="{{ route('crm.landing.public', $p->slug) }}" aria-label="{{ __('crm::landing.address') }}"
                                       class="w-64 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-xs">
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-right tabular-nums">{{ $s['views'] }}</td>
                        <td class="text-right tabular-nums">{{ $s['leads'] }}</td>
                        <td class="text-right tabular-nums">{{ $s['rate'] === null ? '-' : $s['rate'] . '%' }}</td>
                        <td class="text-xs">{{ collect($s['sources'])->map(fn ($n, $k) => $k . ' ' . $n)->implode(', ') ?: '-' }}</td>
                        <td>
                            @if ($p->is_active && $canManage)
                                <form method="POST" action="{{ route('crm.landing.close', $p->id) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ __('crm::landing.close') }}</x-ui.button>
                                </form>
                            @elseif (! $p->is_active)
                                <x-ui.badge tone="draft">{{ __('crm::landing.closed') }}</x-ui.badge>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-(--color-ink-muted)">{{ __('crm::landing.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('crm::landing.utm_help') }}</p>
    </section>

    @if ($canManage)
        <form method="POST" action="{{ route('crm.landing.store') }}" data-boxed
              class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-2">{{ __('crm::landing.new') }}</h2>
            <x-ui.field name="title" :label="__('crm::landing.page_title')" :value="old('title')" required />
            <x-ui.select name="web_form_id" :label="__('crm::landing.form')" :options="$forms" :selected="old('web_form_id')" required />
            @if ($branches !== [])
                <x-ui.select name="branch_id" :label="__('crm::landing.branch')" :options="$branches" :selected="old('branch_id')" required />
            @endif
            <x-ui.field name="button_label" :label="__('crm::landing.button')" :value="old('button_label')" />
            <div class="block sm:col-span-2">
                <label for="crm-landing-index-intro" class="mb-1 block text-sm font-medium">{{ __('crm::landing.intro') }}</label>
                <textarea id="crm-landing-index-intro" name="intro" rows="4" maxlength="3000"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('intro') }}</textarea>
            </div>
            <div class="block sm:col-span-2">
                <label for="crm-landing-index-points" class="mb-1 block text-sm font-medium">{{ __('crm::landing.points') }}</label>
                <textarea id="crm-landing-index-points" name="points" rows="4" maxlength="1500"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('points') }}</textarea>
            </div>
            <div class="sm:col-span-2">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>
