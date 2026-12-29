{{--
    ব্যবহারকারী — তৈরি ও সম্পাদনা।

    ── কেন রোল ও কোম্পানি দুইটাই এক পর্দায় ─────────────────────────────
    দুইটার একটা বাদ পড়লে ব্যবহারকারী লগইন করে খালি পর্দা পান: রোল ছাড়া
    কোনো মেনু নেই, কোম্পানি ছাড়া কোনো তথ্য নেই। আলাদা দুই পর্দায় রাখলে
    দ্বিতীয়টা ভুলে যাওয়া সহজ, আর তখন নতুন কর্মী ভাবেন ব্যবস্থাটা ভাঙা।
--}}
@php
    $isNew = ! $user->exists;

    $chosenRoles = collect(old('roles', $user->roles->pluck('name')->all()))->all();
    $chosenCompanies = collect(old('companies', $user->companies->pluck('id')->all()))
        ->map(fn ($id) => (int) $id)->all();

    // ⭐ ট্যাব (কন্ট্রোল প্যানেলের পরিকল্পনা, দফা ৮) — ভুল যে ট্যাবে, সেটাই খুলে থাকে ([[UserFormTabs]])
    $openTab = \App\Modules\SystemAdmin\Support\UserFormTabs::open(array_keys($errors->getMessages()), is_string(request()->query('tab')) ? request()->query('tab') : null);
    $tabs = ['identity' => __('system_admin::field.tab_identity'), 'access' => __('system_admin::field.tab_access'),
        'security' => __('system_admin::field.tab_security')] + (($effective ?? []) !== [] ? ['power' => __('system_admin::permission.effective_access')] : [])
        + ($isNew ? [] : ['history' => __('system_admin::field.tab_history')]);

    // ⭐ ইতিহাস ট্যাব — কন্ট্রোল প্যানেলের পরিকল্পনা, দফা ১৩: এই মানুষের সারির শেষ ২০টা বদল; মানগুলো খাতায় (নিরীক্ষার চাবিতে)
    $changes = $isNew ? collect() : \App\Models\AuditTrail::query()->forRecord($user::class, (int) $user->id)
        ->latest('id')->limit(20)->with(['user:id,name'])->withCount('changes')->get();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('system_admin::action.new_user') : $user->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header
            :title="$isNew ? __('system_admin::action.new_user') : $user->name"
            :subtitle="__('system_admin::message.users_note')" />
    </x-slot:header>

    {{-- ⭐ দফা ১৩: শেষ বদল আর বদলের ইতিহাস --}}
    <x-audit.last-change :subject="$user" />

    <form method="POST"
          action="{{ $isNew ? route('system_admin.user.store') : route('system_admin.user.update', $user) }}"
          x-data="{ tab: '{{ $openTab }}' }"
          class="space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless

        {{-- ⭐ ট্যাব — এক লম্বা পাতার বদলে (কন্ট্রোল প্যানেলের পরিকল্পনা, মালিকের অনুমোদিত, ২১ অক্টোবর ২০২৬, দফা ৮: পরিচয় · প্রবেশাধিকার ·
             নিরাপত্তা · আসল ক্ষমতা)। ⓘ সব ট্যাব একই ফর্মে — একবারে সংরক্ষণ, ঘরের নাম বদলায়নি। ভুল যে ট্যাবে, সেটাই খুলে থাকে। --}}
        <nav data-user-tabs role="tablist" class="flex flex-wrap gap-1 border-b border-(--color-border)">
            @foreach ($tabs as $key => $tabLabel)
                {{-- ⭐ দফা ১৪ (WAI-ARIA tabs): প্রতিটা ট্যাব তার অংশের নাম বলে (aria-controls), Tab-এ কেবল খোলা ট্যাবটায় থামে, ← → actions.js-এ --}}
                <button type="button" role="tab" data-user-tab-button="{{ $key }}" @click="tab = '{{ $key }}'"
                        id="user-tab-{{ $key }}" aria-controls="user-panel-{{ $key }}"
                        :tabindex="tab === '{{ $key }}' ? '0' : '-1'"
                        :aria-selected="tab === '{{ $key }}' ? 'true' : 'false'"
                        :class="tab === '{{ $key }}' ? 'border-(--color-brand-600) text-(--color-brand-700)' : 'border-transparent text-(--color-ink-muted)'"
                        class="-mb-px border-b-2 px-3 py-2 text-sm font-semibold">{{ $tabLabel }}</button>
            @endforeach
        </nav>

        @if ($errors->any())
            <div role="alert"
                 class="rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm
                        text-(--color-badge-danger-ink)">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- ⭐ প্রতিটা অংশের মাথায় নাম — সিস্টেম পর্দার নকশা, ১০ অক্টোবর ২০২৬ (ধাপ C, ব্যবহারকারীর ফর্ম)। ⓘ রোল আর কোম্পানির
             অংশে নাম আগেই ছিল, কেবল প্রথমটায় নয় — লম্বা পর্দায় চোখ কোথা থেকে শুরু করবে বুঝত না। --}}
        <section data-boxed data-form-section="identity" data-user-tab="identity" role="tabpanel" id="user-panel-identity" aria-labelledby="user-tab-identity" x-show="tab === 'identity'" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('system_admin::field.identity_and_login') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <x-ui.field name="name" :label="__('system_admin::field.user_name')"
                            :value="old('name', $user->name)" required />

                <x-ui.field name="email" type="email" :label="__('core.profile.email')"
                            :value="old('email', $user->email)" required />

                {{--
                    ⛔ লগইন নামের ঘরটা এখানে ছিল না — ২২ সেপ্টেম্বর ২০২৬,
                    মালিকের *"Login ID kothay?"*।

                    ⓘ ঘরটা `users`-এ বহুদিন আছে, লগইনের পর্দা সেটা
                    **মেনেও নেয়** ([[CredentialCheck]]), আর তালিকায়
                    কলামটাও দেখানো হয়। ⛔ কেবল বসানোর জায়গাটা ছিল
                    শুধু নিজের প্রোফাইলে।

                    ⚠️ ফলে প্রশাসক কারো লগইন নাম **দেখতে পেতেন, দিতে
                    পারতেন না** — নতুন কর্মীকে ইমেইল দিয়ে ঢুকিয়ে তারপর
                    "এবার নিজের প্রোফাইলে গিয়ে একটা আইডি বসান" বলতে হত।
                    ⓘ আবার সেই চেনা আকৃতি: অংশগুলো সবই ছিল, জোড়াটা নয়।

                    ⓘ নিয়মগুলো হুবহু [[ProfileController::updateProfile()]]-এর —
                    ছোট হাতের অক্ষরে শুরু, ৩ থেকে ৪০। দুই পর্দা দুই রকম
                    বললে একজন এমন আইডি বসাতে পারতেন যা দিয়ে তিনি নিজেই
                    আর লগইন করতে পারতেন না।
                --}}
                <x-ui.field name="login_id" :label="__('system_admin::field.login_id')"
                            :value="old('login_id', $user->login_id)"
                            :hint="__('system_admin::field.login_id_hint')" />

                <x-ui.select name="locale" :label="__('core.appearance.language')"
                             :options="['bn' => 'বাংলা', 'en' => 'English']"
                             :selected="old('locale', $user->locale ?? 'bn')" required />

                {{--
                    ⛔ মোবাইল ও মন্তব্যের ঘর দুইটাও এখানে ছিল না — একই
                    দিনে, একই কারণে ([[login_id]]-র টীকা দেখুন)।

                    ⚠️ দুইটাই **তালিকায় কলাম হিসেবে দেখানো হয়**, তাই
                    প্রশাসক ঘরগুলো দেখতেন আর ভাবতেন কেউ ভরেনি — অথচ
                    ভরার কোনো উপায়ই ছিল না। ⓘ মন্তব্যের কলামটা তিন
                    সারিতেই খালি ছিল, আর সেটাই ধরিয়ে দিল।

                    ⓘ মোবাইলটা কেবল যোগাযোগের ঘর নয় — [[CredentialCheck]]
                    ওটা দিয়েও লগইন করতে দেয়।
                --}}
                <x-ui.field name="mobile" :label="__('core.profile.mobile')"
                            :value="old('mobile', $user->mobile)" />

                {{-- ⭐ পদবি, বাংলা আর ইংরেজি — কেবল মালিক বসান (মালিক, ২৪ নভেম্বর ২০২৬): যিনি HR-এর কর্মী নন (স্টারলাইনের DSM,
                     এরিয়া ম্যানেজার, পরিচালক) তাঁর পদবি এখানে; HR-এর কর্মী হলে HR-এর পদবিই দেখায়। খালি থাকলে রোল দেখায়। --}}
                @if (auth()->user()?->hasRole('super_admin'))
                    <x-ui.field name="designation_bn" :label="__('system_admin::field.designation_bn')"
                                :value="old('designation_bn', $user->designation_bn)" />
                    <x-ui.field name="designation" :label="__('system_admin::field.designation')"
                                :value="old('designation', $user->designation)" />
                @endif

                {{-- ⓘ *"ছুটিতে আছেন"*, *"অক্টোবর থেকে বিক্রয়ে"* — যে কথাগুলো
                     কোনো ঘরে পড়ে না। ⛔ জায়গা না থাকলে মানুষ ওগুলো নামের
                     ঘরে লেখে, আর তখন নামটাই নষ্ট হয় (মাইগ্রেশনের টীকা)। --}}
                <x-ui.field name="remarks" :label="__('core.table.remarks')"
                            :value="old('remarks', $user->remarks)" />

                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="size-4"
                           @checked(old('is_active', $user->is_active ?? true))>
                    {{ __('core.state.active') }}
                </label>
            </div>
        </section>

        <section data-boxed data-form-section="security" data-user-tab="security" role="tabpanel" id="user-panel-security" aria-labelledby="user-tab-security" x-show="tab === 'security'"
                 class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('system_admin::field.tab_security') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {{-- পাসওয়ার্ড কখনো ভরে দেখানো হয় না — পর্দার HTML-এ থাকলে
                     যে কেউ দেখে ফেলতে পারতেন। সম্পাদনায় খালি মানে
                     "আগেরটাই থাক", মুছে দেওয়া নয়। --}}
                {{-- ⭐ মালিক, ৩০ সেপ্টেম্বর ২০২৬: *"passworad vew howar icon nai … passwoard 2 bar like confam
                     korlei valo vul hoyna"* — চোখের বোতাম, আর দ্বিতীয়বার লেখার ঘর; সার্ভার `confirmed` দিয়ে মেলায়।
                     ⓘ একই ধাঁচ পাসওয়ার্ড বদলের পাতার ([[auth.reset]]) — CSP-Alpine-এ চলে। দুই ঘর এক `show` মানে। --}}
                {{-- ⛔ নিজের পাসওয়ার্ড বদলাতে চলতি পাসওয়ার্ড — খোলা সেশন একাই অ্যাকাউন্ট দখল করতে না পারে (১৪ অক্টোবর ২০২৬) --}}
                @if (! $isNew && auth()->user()?->is($user))
                    <div>
                        <label for="current_password" class="mb-1 block text-sm font-medium">{{ __('system_admin::field.current_password') }}</label>
                        <input id="current_password" name="current_password" type="password" maxlength="191" autocomplete="current-password"
                               class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3">
                        <p class="mt-1 text-2xs text-(--color-ink-muted)">{{ __('system_admin::field.current_password_hint') }}</p>
                        @error('current_password')
                            <p class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <div x-data="{ show: false }" class="contents">
                    @foreach (['password', 'password_confirmation'] as $pw)
                        @php $bad = $errors->has($pw); @endphp
                        <div>
                            <label for="{{ $pw }}" class="mb-1 block text-sm font-medium">
                                {{ __('system_admin::field.'.$pw) }}
                                @if ($isNew)
                                    <span class="text-(--color-danger)" aria-hidden="true">*</span>
                                    <span class="sr-only">({{ __('core.form.required') }})</span>
                                @endif
                            </label>

                            <div class="relative">
                                {{-- ⓘ `new-password` — ব্রাউজার যেন নিজের সংরক্ষিত পাসওয়ার্ড বসিয়ে না দেয় --}}
                                <input id="{{ $pw }}" name="{{ $pw }}" maxlength="191"
                                       autocomplete="new-password"
                                       type="password" :type="show ? 'text' : 'password'"
                                       @if ($isNew) required @endif
                                       @if ($bad) aria-invalid="true" aria-describedby="{{ $pw }}-error" @endif
                                       @class([
                                           'h-(--spacing-field) w-full rounded-(--radius-field) border px-3 pe-12',
                                           'bg-(--color-surface-card)',
                                           'border-(--color-danger)' => $bad,
                                           'border-(--color-border)' => ! $bad,
                                       ])>

                                <button type="button" @click="show = ! show" data-password-eye
                                        class="absolute inset-y-0 end-0 flex w-12 items-center justify-center
                                               text-(--color-ink-muted)"
                                        aria-label="{{ __('auth.show_password') }}" :aria-label="show ? '{{ __('auth.hide_password') }}' : '{{ __('auth.show_password') }}'">
                                    <span x-show="! show"><x-ui.icon name="eye" :size="18" /></span>
                                    <span x-show="show" x-cloak><x-ui.icon name="eye_off" :size="18" /></span>
                                </button>
                            </div>

                            @if ($pw === 'password')
                                <p class="mt-1 text-2xs text-(--color-ink-muted)">
                                    {{ $isNew ? __('system_admin::field.password_hint') : __('system_admin::field.password_blank_hint') }}
                                </p>
                            @endif

                            @error($pw)
                                <p id="{{ $pw }}-error" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>

            </div>
        </section>

        {{-- ⭐ লগইনের আমন্ত্রণ (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ১ক–১খ; [[UserController::makeInvite()]]) — নিরাপত্তা ট্যাবে, নিজের বাক্সে।
             ⓘ বোতামগুলো এই ফর্মের ভিতরে, কিন্তু জমা পড়ে নিচের নিজের ফর্মে (`form=`) — ফর্মের ভিতরে ফর্ম HTML-এ চলে না, আর
             সংরক্ষণের ঘরগুলো লিংক বানানোর সাথে যায় না। লিংকটা একবারই দেখা যায় (flash), টেবিলে কেবল ছাপ। --}}
        @unless ($isNew || auth()->user()?->is($user))
            @php
                $inviteLink = session('invite_link');
                $inviteState = $lastInvite?->state();
            @endphp
            <section data-boxed data-user-invite id="user-invite" x-show="tab === 'security'" aria-labelledby="user-invite-title"
                     class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="user-invite-title" class="mb-1 font-semibold">{{ __('system_admin::message.invite_title') }}</h2>
                <p class="text-sm text-(--color-ink-muted)">{{ __('system_admin::message.invite_lead', ['hours' => \App\Core\Security\InviteLinks::HOURS]) }}</p>

                @error('invite')
                    <p role="alert" class="mt-2 text-sm text-(--color-danger)">{{ $message }}</p>
                @enderror

                @if (is_string($inviteLink))
                    <div role="status" class="mt-3 rounded-(--radius-field) border border-(--color-border) bg-(--color-badge-success-bg) p-3">
                        <p class="text-sm font-semibold text-(--color-badge-success-ink)">{{ __('system_admin::message.invite_made') }}</p>
                        <div class="mt-2 flex items-center gap-2">
                            <label for="user-invite-link" class="sr-only">{{ __('system_admin::message.invite_link_label') }}</label>
                            <input id="user-invite-link" readonly value="{{ $inviteLink }}" translate="no" spellcheck="false" autocomplete="off"
                                   class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 font-mono text-sm min-w-0">
                            <button type="button" x-data="copyField" @click="copy" data-copy-from="user-invite-link"
                                    class="inline-flex min-h-(--spacing-touch) shrink-0 items-center rounded-(--radius-field) bg-(--color-brand-500) px-4 text-sm font-semibold text-(--color-brand-ink) hover:bg-(--color-brand-600)">
                                <span x-show="! copied">{{ __('system_admin::message.invite_copy') }}</span>
                                <span x-show="copied" x-cloak role="status">{{ __('system_admin::message.invite_copied') }}</span>
                            </button>
                        </div>
                        <p class="mt-2 text-2xs text-(--color-ink-muted)">{{ __('system_admin::message.invite_for', ['name' => $user->name, 'until' => (string) session('invite_until')]) }}</p>
                    </div>
                @endif

                <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
                    <button type="submit" form="user-invite-make"
                            class="inline-flex min-h-(--spacing-touch) items-center rounded-(--radius-field) bg-(--color-brand-500) px-4 text-sm font-semibold text-(--color-brand-ink) hover:bg-(--color-brand-600)">
                        {{ $inviteState === 'open' ? __('system_admin::message.invite_make_again') : __('system_admin::message.invite_make') }}
                    </button>

                    @if ($inviteState === 'open')
                        <span class="inline-block rounded-(--radius-field) bg-(--color-badge-warning-bg) px-2 py-0.5 text-2xs text-(--color-badge-warning-ink)">
                            {{ __('system_admin::message.invite_open', ['until' => $lastInvite->expires_at->format('d-m-Y H:i')]) }}
                        </span>
                        <button type="submit" form="user-invite-revoke" class="min-h-(--spacing-touch) text-2xs text-(--color-link) underline hover:no-underline">
                            {{ __('system_admin::message.invite_revoke') }}
                        </button>
                    @elseif ($lastInvite !== null)
                        <span class="text-2xs text-(--color-ink-muted)">
                            {{ __('system_admin::message.invite_last_'.$inviteState, [
                                'date' => $lastInvite->created_at?->format('d-m-Y'),
                                'how' => $lastInvite->used_how === \App\Models\UserInvite::PASSWORD
                                    ? __('system_admin::message.invite_by_password')
                                    : __('auth.sso.name.'.(in_array($lastInvite->used_how, \App\Models\SsoApp::PROVIDERS, true) ? $lastInvite->used_how : 'any')),
                            ]) }}
                        </span>
                    @endif
                </div>
            </section>
        @endunless

        <section data-boxed data-user-tab="access" role="tabpanel" id="user-panel-access" aria-labelledby="user-tab-access" x-show="tab === 'access'" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('system_admin::field.roles') }}</h2>

            {{-- রোল ব্যবহারকারী ধরে, কোম্পানি ধরে নয় — আর সেটা লিখে
                 রাখা হয়েছে, কারণ পর্দা দেখে উল্টোটা ধরে নেওয়া সহজ।
                 কেউ দুই কোম্পানিতে দুই রকম অধিকার আশা করলে আজ সেটা
                 পাবেন না, আর না জানলে সেটাই একটা নিরাপত্তার ফাঁক। --}}
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('system_admin::message.roles_are_global') }}</p>

            <div class="mt-3 flex flex-wrap gap-x-6 gap-y-2">
                @foreach ($roles as $role)
                    @php
                        /*
                         * ⛔ সুপ্রিম কর্তৃত্বের ঘরটা তালাবদ্ধ — ২৫ সেপ্টেম্বর ২০২৬।
                         *
                         * ⭐ মালিকের কথা: *"role kokonoi edite kora zabena"*।
                         * ⓘ তালাটা কেবল **ইতিমধ্যেই যিনি ধরে আছেন** তাঁর ঘরে;
                         * নতুন করে দেওয়ার প্রশ্নটা [[UserPolicy::grantRole()]]-এই মীমাংসিত।
                         */
                        $held = in_array($role->name, $chosenRoles, true);
                        $locked = $held
                            && $role->name === \App\Core\Services\PermissionSyncer::SUPER_ADMIN_ROLE;
                    @endphp

                    <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                        <input type="checkbox" name="roles[]" value="{{ $role->name }}" class="size-4"
                               @checked($held) @disabled($locked)>

                        @if ($locked)
                            {{-- ⚠️ এই ঘরটা বাদ দিলে তালাটা নিজেই তালা ভাঙত।

                                 ⓘ `disabled` চেকবক্স ব্রাউজার **পাঠায়ই না**। ⛔ তাই
                                 শুধু নিষ্ক্রিয় করলে সংরক্ষণের সময় রোলটা তালিকায় থাকত না,
                                 আর সার্ভার সেটাকে *"তুলে নেওয়া হয়েছে"* পড়ত — অর্থাৎ নামউচ্চারণ
                                 করতে চাওয়া পর্দাটাই নামিয়ে দিত। --}}
                            <input type="hidden" name="roles[]" value="{{ $role->name }}">
                        @endif

                        {{ \App\Core\Support\RoleLabel::for($role->name) }}

                        @if ($locked)
                            <x-ui.icon name="lock" :size="14" class="text-(--color-ink-muted)" />
                            <span class="sr-only">{{ __('system_admin::validation.supreme_role_is_locked') }}</span>
                        @endif
                    </label>
                @endforeach
            </div>
        </section>

        <section data-boxed data-user-tab="access" role="tabpanel" aria-labelledby="user-tab-access" x-show="tab === 'access'" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('core.company.company') }}</h2>
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('system_admin::message.company_access_note') }}</p>

            <div class="mt-3 space-y-2">
                @foreach ($companies as $company)
                    <div class="flex flex-wrap items-center gap-3 rounded-(--radius-field)
                                border border-(--color-border) px-3 py-2 text-sm">
                        {{-- `peer` — নিচের সীমার ঘরগুলো এই টিকটার উপর নির্ভর করে --}}
                        <label class="peer flex min-h-(--spacing-touch) flex-1 items-center gap-2">
                            <input type="checkbox" name="companies[]" value="{{ $company->id }}" class="size-4"
                                   @checked(in_array($company->id, $chosenCompanies, true))>
                            <span class="font-medium">{{ $company->code }}</span>
                            <span>{{ $company->name() }}</span>
                        </label>

                        <label class="flex items-center gap-2 text-xs text-(--color-ink-muted)">
                            {{ __('core.company.branch') }}
                            <select name="default_branch[{{ $company->id }}]"
                                    class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border)
                                           bg-(--color-surface-card) px-2 text-sm">
                                <option value="">-</option>
                                @foreach ($branches[$company->id] ?? [] as $branch)
                                    <option value="{{ $branch->id }}"
                                        @selected(old("default_branch.{$company->id}",
                                            $user->companies->firstWhere('id', $company->id)?->pivot?->default_branch_id)
                                            == $branch->id)>
                                        {{ $branch->code }} - {{ $branch->name() }}
                                    </option>
                                @endforeach
                            </select>
                        </label>

                        {{--
                            দেখার সীমা — কোম্পানির ভেতরের দেয়াল (ভাগ চ)।

                            ── কেন কোম্পানির ঘরটা টিক না থাকলে এটা দেখা যায় না ──
                            সীমা বসে কেবল সেই কোম্পানিগুলোতে যেগুলোতে মানুষটা
                            ঢুকতে পারেন — যে কোম্পানিতে তিনি নেই, সেখানে "কোন
                            শাখা দেখবেন" প্রশ্নটার কোনো মানে নেই।

                            আগে ঘরগুলো তবু দেখা যেত। কেউ টিক দিয়ে সংরক্ষণ
                            করতেন, সারিটা বসত না, আর ফিরে এসে টিকটা উধাও —
                            কোনো ভুলের বার্তা ছাড়াই। ধরা পড়েছে ব্রাউজারে।

                            CSS-এ, JavaScript-এ নয়: টিকটা তোলার সাথে সাথেই
                            ঘরগুলো মিলিয়ে যায়, সংরক্ষণের অপেক্ষা ছাড়া।
                        --}}
                        <div class="hidden w-full border-t border-(--color-border) pt-2
                                    peer-has-[:checked]:block">
                            <p class="text-2xs text-(--color-ink-muted)">
                                {{ __('system_admin::message.scope_note') }}
                            </p>

                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                                @forelse ($branches[$company->id] ?? [] as $branch)
                                    <label class="flex items-center gap-2 text-xs">
                                        <input type="checkbox"
                                               name="branch_scope[{{ $company->id }}][]"
                                               value="{{ $branch->id }}" class="size-4"
                                               @checked(in_array((int) $branch->id,
                                                   collect(old("branch_scope.{$company->id}",
                                                       $scopes[$company->id] ?? []))
                                                       ->map(fn ($id) => (int) $id)->all(), true))>
                                        <span>{{ $branch->code }}</span>
                                        <span class="text-(--color-ink-muted)">{{ $branch->name() }}</span>
                                    </label>
                                @empty
                                    <span class="text-2xs text-(--color-ink-muted)">
                                        {{ __('system_admin::message.scope_no_branches') }}
                                    </span>
                                @endforelse
                            </div>
                        </div>

                        {{--
                            গুদামের সীমা — শাখার পাশে, আলাদা দেয়াল।

                            ── কেন শাখাই যথেষ্ট নয় ─────────────────────────────
                            শাখা বলে কোন অফিসের কাগজ; গুদাম বলে কোন তাকের মাল।
                            ময়মনসিংহের একজন স্টোরকিপার শাখার সব বিল দেখতে
                            পারেন, কিন্তু তাঁর কাজ একটাই গুদামে — বাকি গুদামের
                            মজুদ তিনি মেলাতেও পারবেন না।

                            ঘরগুলো কেবল তখনই, যখন কোম্পানিতে গুদাম আছে।
                        --}}
                        {{--
                            শাখা ছাড়া বাকি সীমাগুলো — মডিউলরা যা ঘোষণা করেছে।

                            ── কেন এখানে "গুদাম" শব্দটা লেখা নেই ─────────────────
                            লিখলে এই পর্দাটা মজুদ মডিউলের নাম জেনে ফেলত, আর
                            §১৯.৭ ভাঙত। মডিউল নিজে `data_scopes`-এ বলে সে কী
                            দিতে পারে; পর্দাটা কেবল তালিকাটা ঘুরে দেখে।

                            আজ কেবল গুদাম। কাল টেরিটরি এলে এই ফাইলে কিছুই
                            বদলাতে হবে না — ঘরগুলো নিজে থেকেই বসবে।
                        --}}
                        @foreach ($scopeKinds as $type => $kind)
                            @php
                                $choices = $scopeChoices[$company->id][$type] ?? collect();
                            @endphp

                            @if ($choices->isNotEmpty())
                                <div class="hidden w-full peer-has-[:checked]:block">
                                    <p class="text-2xs text-(--color-ink-muted)">
                                        {{ __('system_admin::message.scope_kind_note', [
                                            'kind' => __($kind['label']),
                                        ]) }}
                                    </p>

                                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                                        @foreach ($choices as $choice)
                                            <label class="flex items-center gap-2 text-xs">
                                                <input type="checkbox"
                                                       name="{{ $type }}_scope[{{ $company->id }}][]"
                                                       value="{{ $choice->id }}" class="size-4"
                                                       @checked(in_array((int) $choice->id,
                                                           collect(old("{$type}_scope.{$company->id}",
                                                               $houseScopes[$type][$company->id] ?? []))
                                                               ->map(fn ($id) => (int) $id)->all(), true))>
                                                <span>{{ $choice->code }}</span>
                                                <span class="text-(--color-ink-muted)">{{ $choice->name() }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>

        {{-- ⭐ আসল ক্ষমতা — মালিকের স্পেক §৮, ২৪ সেপ্টেম্বর ২০২৬।

             ── ⛔ কেন এই ঘরটা স্পেকে "সবচেয়ে দরকারি" ────────────────────
             ⓘ স্পেকের কথা: *"সাপোর্টে সবচেয়ে বেশি আসা প্রশ্নটাই এটা — সে
             কেন এই পাতাটা দেখতে পাচ্ছে না?"*

             ⚠️ এই পর্দায় রোলের নামগুলো আগেও ছিল, কিন্তু **কোন রোল কী
             দিচ্ছে** তা ছিল না। ⛔ উত্তর পেতে হলে রোলের পর্দায় গিয়ে একটা
             একটা করে রোল খুলে ছক মেলাতে হত, আর মাথায় যোগ করতে হত।

             ⓘ সংখ্যাগুলো মাপা — কারণসহ [[UserController::effectiveAccess()]]।
             ⚠️ সারিটা **শুধুমাত্র পড়ার**: বদল হয় উপরের রোলের ঘরে, আর
             এখানে তার ফলটা দেখা যায়। ⛔ দুই জায়গায় বদলানো গেলে কোনটা
             আসল তা বলার উপায় থাকত না। --}}
        @if ($effective !== [])
            <section data-boxed data-user-tab="power" role="tabpanel" id="user-panel-power" aria-labelledby="user-tab-power" x-show="tab === 'power'"
                     class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="text-base font-semibold">{{ __('system_admin::permission.effective_access') }}</h2>
                <p class="mt-1 text-xs text-(--color-ink-muted)">
                    {{ __('system_admin::permission.effective_access_note') }}
                </p>

                <div class="mt-3 grid gap-px bg-(--color-border) md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($effective as $row)
                        <div class="flex items-baseline justify-between gap-3 bg-(--color-surface-card) px-3 py-2">
                            <span class="min-w-0">
                                <span class="block truncate text-sm">{{ $row['label'] }}</span>

                                {{-- ⭐ "কোথা থেকে এল" — স্পেক এটা আলাদা করে দাগিয়ে বলে।
                                     ⛔ কেবল ✓/✕ দেখালে প্রশ্নটার উত্তর মেলে না। --}}
                                <span class="block truncate text-2xs text-(--color-ink-muted)">
                                    {{ $row['from'] === []
                                        ? __('system_admin::permission.from_nowhere')
                                        : __('system_admin::permission.from_roles', ['roles' => implode(' · ', $row['from'])]) }}
                                </span>
                            </span>

                            <span @class([
                                'num flex-none rounded-full px-2 py-0.5 text-xs tabular-nums',
                                'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)' => $row['held'] > 0,
                                'bg-(--color-surface-muted) text-(--color-ink-muted)' => $row['held'] === 0,
                            ])>{{ $row['held'] }} / {{ $row['all'] }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @unless ($isNew)
            <section data-boxed data-user-tab="history" role="tabpanel" id="user-panel-history" aria-labelledby="user-tab-history" x-show="tab === 'history'"
                     class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="text-base font-semibold">{{ __('system_admin::field.tab_history') }}</h2>
                @forelse ($changes as $trail)
                    <div data-user-history-row class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5 border-b border-(--color-border) py-2 text-sm last:border-b-0">
                        <span class="tabular text-xs text-(--color-ink-muted)">{{ \App\Core\Support\DateFormat::spoken($trail->created_at) }}</span>
                        <span class="font-medium">{{ \App\Models\AuditTrail::actionInWords($trail->action) }}</span>
                        @if ($trail->changes_count > 0)
                            <span class="text-xs text-(--color-ink-muted)">{{ __('system_admin::field.fields_changed', ['count' => $trail->changes_count]) }}</span>
                        @endif
                        <span class="ms-auto text-xs text-(--color-ink-muted)">{{ $trail->user?->name ?? __('system_admin::field.by_system') }}</span>
                    </div>
                @empty
                    <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('system_admin::field.no_history') }}</p>
                @endforelse
                @if ($changes->isNotEmpty() && \Illuminate\Support\Facades\Route::has('governance.audit.record') && auth()->user()?->can('governance.audit.view'))
                    <a data-change-history href="{{ route('governance.audit.record', $changes->first()->id) }}" class="mt-3 inline-block text-sm font-semibold text-(--color-link) hover:underline">
                        {{ __('core.audit.history') }} →
                    </a>
                @endif
            </section>
        @endunless

        {{-- ⭐ বাতিল · সংরক্ষণ নিচের স্থির পট্টিতে, ডানে ([[x-ui.form-actions]]) — রোল, কোম্পানি আর আসল ক্ষমতার অংশ মিলিয়ে
             ফর্মটা ১০৮০p-তে এক পর্দার চেয়ে লম্বা, আর সংরক্ষণ নিচে হারাত। --}}
        <x-ui.form-actions :cancel="route('system_admin.user.index')" />
    </form>

    {{-- ⓘ আমন্ত্রণের দুই ফর্ম — বোতাম উপরের বাক্সে (`form=`) --}}
    @unless ($isNew || auth()->user()?->is($user))
        <form id="user-invite-make" method="POST" action="{{ route('system_admin.user.invite.make', $user) }}" hidden>@csrf</form>
        <form id="user-invite-revoke" method="POST" data-confirm="{{ __('core.sure.stop') }}" action="{{ route('system_admin.user.invite.revoke', $user) }}" hidden>@csrf @method('DELETE')</form>
    @endunless
</x-layouts.app>
