{{--
    ⭐ আমার ব্যাকআপ — গ্রাহক কোম্পানি নিজের ডেটা নিজের কাছে রাখে (মালিক, ২১ ডিসেম্বর ২০২৬; [[OwnBackupController]])।
    দুই পথ: এখনই নামানো (পেন ড্রাইভ), আর কম্পিউটারে ঘণ্টায় ঘণ্টায় (একবার একটা ফাইল চালালেই)।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('system_admin::own_backup.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('system_admin::own_backup.title')" :subtitle="__('system_admin::own_backup.intro')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <div class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3 text-sm" data-own-backup-last>
        <span class="text-(--color-ink-muted)">{{ __('system_admin::own_backup.last') }}:</span>
        <b>{{ $last ? $last->timezone(config('app.timezone'))->format('d-m-Y h:i A') : __('system_admin::own_backup.never') }}</b>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-5">
            <h2 class="text-lg font-semibold">{{ __('system_admin::own_backup.now_title') }}</h2>
            <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('system_admin::own_backup.now_note') }}</p>
            @can('hr.salary.view')
            <x-ui.button tone="primary" :href="route('system_admin.own_backup.download')" class="mt-4" data-own-backup-download>
                {{ __('system_admin::own_backup.now_button') }}
            </x-ui.button>
            @else
            <p class="mt-4 text-sm text-(--color-ink-muted)" data-own-backup-needs-salary-key>{{ __('system_admin::own_backup.needs_salary_key') }}</p>
            @endcan
        </section>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-5">
            <h2 class="text-lg font-semibold">{{ __('system_admin::own_backup.pc_title') }}</h2>
            <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('system_admin::own_backup.pc_note') }}</p>
            <p class="mt-2 text-sm font-medium" data-own-backup-agent>
                {{ $agentOn ? __('system_admin::own_backup.pc_on', ['since' => \Illuminate\Support\Carbon::parse($agentSince)->timezone(config('app.timezone'))->format('d-m-Y')]) : __('system_admin::own_backup.pc_off') }}
            </p>
            <div class="mt-4 flex flex-wrap gap-2">
                @can('hr.salary.view')
                <form method="POST" action="{{ route('system_admin.own_backup.agent') }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('system_admin::own_backup.pc_button') }}</x-ui.button>
                </form>
                @endcan
                @if ($agentOn)
                    <form method="POST" action="{{ route('system_admin.own_backup.revoke') }}">
                        @csrf
                        <x-ui.button type="submit" tone="ghost">{{ __('system_admin::own_backup.revoke') }}</x-ui.button>
                    </form>
                @endif
            </div>
        </section>

        {{-- ⭐ সার্ভারেও রাখা কপি — ঘণ্টায়/দিনে, ফাইলের তালিকা (১৬ ডিসেম্বরের পাতা; এক মেনুতে এক জায়গা — গভীর অডিট ২১ ডিসেম্বর ২০২৬) --}}
        @if (\App\Http\Controllers\Platform\CompanyBackupController::shownInMenu())
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-5 md:col-span-2" data-own-backup-server>
                <h2 class="text-lg font-semibold">{{ __('system_admin::own_backup.server_title') }}</h2>
                <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('system_admin::own_backup.server_note') }}</p>
                <x-ui.button tone="secondary" :href="route('platform.cbk.index')" class="mt-4">{{ __('system_admin::own_backup.server_open') }}</x-ui.button>
            </section>
        @endif
    </div>
</x-layouts.app>
