{{--
    ⭐ অপেক্ষার সারির "অ্যাকশন ⋮" (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে সারির ভেতরে সময়ের ঘর আর দুই বোতাম ছিল।
    কাজ: প্রস্তাবিত (বা চাওয়া) সময়ে এক চাপে বুকিং; অন্য সময়ে — নতুন বুকিংয়ের পাতা সেবা/কর্মী/দিন বসিয়ে; বাদ (নিশ্চিত করে)।
    ⓘ অপেক্ষা শেষ হলে (বুকিং বা বাদ) কাজগুলো ধূসর, কারণসহ।
--}}
@php
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;

    $live = in_array($w->state, ['waiting', 'notified'], true);
    $why = $live ? null : __('beauty::list.why.waitlist_done');
    $work = [
        ['label' => __('beauty::list.action.book_at', ['at' => $at?->format('d/m H:i') ?? '—']), 'icon' => 'calendar', 'method' => 'post',
         'url' => route('beauty.waitlist.book', $w->public_id), 'fields' => array_filter(['starts_at' => $at?->format('Y-m-d H:i'), 'professional_id' => $pro]),
         'off' => $why ?? ($at === null ? __('beauty::list.why.no_time') : null)],
        ['label' => __('beauty::list.action.book_other'), 'icon' => 'clock',
         'url' => route('beauty.booking.create', array_filter(['service_id' => $w->service_id, 'professional_id' => $pro ?? $w->professional_id, 'date' => $at?->toDateString()])),
         'off' => $why],
        ['label' => __('beauty::foh.waitlist.remove'), 'icon' => 'cancel', 'tone' => 'danger', 'method' => 'post',
         'url' => route('beauty.waitlist.cancel', $w->public_id), 'confirm' => __('beauty::list.action.remove_confirm'), 'off' => $why],
    ];
    $items = BeautyRowMenus::build($name, __('beauty::foh.waitlist.state_is.'.$w->state), null, null, $work);
@endphp
<span class="contents" data-waitlist-actions="{{ $w->public_id }}"><x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" /></span>
