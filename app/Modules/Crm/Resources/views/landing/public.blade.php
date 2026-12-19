{{-- ⭐ ল্যান্ডিং পেজ — বাইরের মানুষের দিক ([[LandingPublicController]]); লেখা সাদা লেখা, e() করা --}}
<x-auth.plain :title="$page->title" :lead="$company?->name() ?? ''">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @else
        @if ($page->intro)
            <div class="mb-3 space-y-2 text-sm">
                @foreach (preg_split('/\R{2,}/u', $page->intro) as $para)
                    <p>{!! nl2br(e($para)) !!}</p>
                @endforeach
            </div>
        @endif
        @if (! empty($page->points))
            <ul class="mb-4 list-disc space-y-1 pl-5 text-sm">
                @foreach ($page->points as $point)
                    <li>{{ $point }}</li>
                @endforeach
            </ul>
        @endif

        <x-ui.errors />

        <form method="POST" action="{{ route('crm.landing.submit', $page->slug) }}" class="grid gap-3">
            @csrf
            @foreach ($utm as $k => $v)
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endforeach
            <x-ui.field name="name" :label="__('crm::landing.your_name')" :value="old('name')" required />
            <x-ui.field name="phone" type="tel" :label="__('crm::landing.phone')" :value="old('phone')" />
            <x-ui.field name="email" type="email" :label="__('crm::landing.email')" :value="old('email')" />
            <x-ui.field name="company" :label="__('crm::landing.company')" :value="old('company')" />
            <div class="block">
                <label for="crm-landing-public-message" class="mb-1 block text-sm font-medium">{{ __('crm::landing.message') }}</label>
                <textarea id="crm-landing-public-message" name="message" rows="3" maxlength="1000"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('message') }}</textarea>
            </div>
            @if ($form->consent_text)
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="consent" value="1" @checked(old('consent'))>
                    <span>{{ $form->consent_text }}</span>
                </label>
            @endif
            <div class="hidden" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <x-ui.button type="submit" tone="primary">{{ $page->button_label ?: __('crm::landing.send') }}</x-ui.button>
        </form>
    @endif
</x-auth.plain>
