{{--
    ⭐ ছকের ঘরের ভেতরের এক ঘর — x-ui.table-এর `render` থেকে (HtmlString-এ কাঁচা <input> লেখার বদলে; ফর্মের guard, CO 19 Dec)।
    ডাক: view('service::partials.cell-field', ['name' => …, 'label' => …, 'id' => …, 'type' => 'text', 'attrs' => [...]])
--}}
@php
    $attributes = new \Illuminate\View\ComponentAttributeBag($attrs ?? []);
@endphp
<x-ui.field cell :name="$name" :id="$id ?? null" :type="$type ?? 'text'" :label="$label" :value="$value ?? null" {{ $attributes }} />
