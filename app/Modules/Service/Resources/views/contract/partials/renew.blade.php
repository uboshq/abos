{{-- ⭐ ফাঁক ১০৩ — "শিগগির শেষ" তালিকায় এক চাপে নবায়ন (sv24a: টোকেন আর দ্বৈত-জমার পাহারা একসাথে) --}}
<form method="POST" action="{{ route('service.contract.renew', ['contract' => $contract->id]) }}" data-contract-renew>
    @csrf
    <button type="submit" class="text-sm font-medium text-(--color-link) hover:underline">{{ __('service::field.contract_renew') }}</button>
</form>
