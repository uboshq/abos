{{--
    ⭐ "Apps" রূপের হোম — Odoo 17 Enterprise-এর "Home Menu": হালকা ঢালের জমিনে প্রতিটা অ্যাপ একটা রঙিন চৌকো (৭০px, ৪px কোণ)
    আর নিচে নাম, সারিতে ছয়টা (CHECKLIST odoo-17)।

    ⛔ একটাও সংখ্যা বাদ নয়: এই ফাইলটা [[workspace.home]]-এর ভিতর থেকে `@include` হয় — হোমের বাকি অংশ (চার্ট, সূচক, টাকার
    বাক্স, করণীয়) এর নিচে থেকেই যায়। অ্যাপগুলো একই `$menu` থেকে — মেনুতে যা নেই (চাবি নেই, মডিউল বন্ধ) তা এখানেও নেই।
--}}
@php
    $odooApps = collect($menu)->map(function (array $module) {
        $first = collect($module['groups'])->flatten(1)->firstWhere('url', '!==', null);

        return $first ? ['code' => $module['code'], 'label' => $module['label'], 'icon' => $module['icon'], 'url' => $first['url']] : null;
    })->filter()->values();
@endphp

<section data-odoo-home class="odoo-home" aria-label="{{ __('core.ui.launcher') }}">
    <div class="odoo-apps" data-odoo-apps>
        @foreach ($odooApps as $app)
            <a href="{{ $app['url'] }}" class="odoo-app">
                <span class="odoo-app-i" style="background: var(--color-module-{{ $app['code'] }}, var(--color-brand-600))" aria-hidden="true">
                    <x-ui.icon :name="$app['icon']" :size="34" drawn />
                </span>
                <span class="odoo-app-l">{{ $app['label'] }}</span>
            </a>
        @endforeach
    </div>
</section>
