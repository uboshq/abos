{{--
    ⭐ ছয়টা ঘর — মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ৭, ১১, ১২)।

    ⓘ দেখতে ছয়টা, আসলে একটা `<input>` — ঘরগুলোর উপরে স্বচ্ছ হয়ে বসা। ⛔ ছয়টা আলাদা ইনপুট হলে পেস্ট, ফোনের "কোড
    বসাও" (`one-time-code`) আর পর্দা-পাঠক তিনটাই ভাঙত; একটা ইনপুটে তিনটাই আপনা থেকে চলে। বাংলা অঙ্কও চলে।

    @param string $name   ইনপুটের নাম (`code`)
    @param string $id     ইনপুটের id
    @param bool   $errorShown  ভুলের বার্তা (`#sig-err`) পর্দায় আছে কি না — না থাকলে aria-describedby ফাঁকা id-তে যায় না
--}}
<div class="sig-dgs" x-data="signinDigits(6)">
    <input id="{{ $id }}" name="{{ $name }}" type="text" inputmode="numeric" autocomplete="one-time-code" spellcheck="false"
           maxlength="6" pattern="[0-9০-৯]*" required @if ($autofocus ?? true) autofocus @endif
           aria-label="{{ __('auth.card.code_label') }}"
           @if ($errors->has($name) && ($errorShown ?? true)) aria-invalid="true" aria-describedby="sig-err" @endif
           class="sig-dgs-input" @input="type" @focus="focus" @blur="blur">
    @foreach (range(0, 5) as $i)
        <span class="sig-dg" aria-hidden="true" :class="{ 'is-current': current({{ $i }}) }" x-text="digit({{ $i }})"></span>
    @endforeach
</div>
