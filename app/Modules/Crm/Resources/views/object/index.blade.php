{{-- নিজের ধরনের রেকর্ড — ধরনগুলো আর নতুন ধরন ([[CustomObjectController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::object.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::object.title')" :subtitle="__('crm::object.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-list w-full text-sm" data-custom-objects>
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::object.name') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::object.links_to') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::object.records') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($objects as $o)
                    <tr>
                        <td><a class="text-(--color-link) hover:underline" href="{{ route('crm.object.show', $o->id) }}">{{ $o->name() }}</a></td>
                        <td>{{ __('crm::object.links.' . $o->links_to) }}</td>
                        <td class="text-right tabular-nums">{{ $counts[$o->id] ?? 0 }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-(--color-ink-muted)">{{ __('crm::object.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    @if ($canDesign)
        <form method="POST" action="{{ route('crm.object.define') }}" data-boxed
              class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-3">{{ __('crm::object.new') }}</h2>
            <x-ui.field name="name_en" :label="__('crm::object.name_en')" :value="old('name_en')" required />
            <x-ui.field name="name_bn" :label="__('crm::object.name_bn')" :value="old('name_bn')" />
            <x-ui.select name="links_to" :label="__('crm::object.links_to')" :selected="old('links_to', 'none')"
                         :options="collect(\App\Modules\Crm\Models\CustomObject::LINKS)->mapWithKeys(fn ($l) => [$l => __('crm::object.links.' . $l)])->all()" />
            <div class="sm:col-span-3">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>
