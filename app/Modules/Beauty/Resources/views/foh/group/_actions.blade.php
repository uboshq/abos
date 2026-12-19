{{--
    ⭐ দলের বুকিংয়ের সারির "অ্যাকশন ⋮" (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে সারির ভেতরে বোতাম আর পে-লিংকের ফর্ম ছিল।
    দেখা: বুকিংয়ের যাত্রা-পাতা। কাজ: বিল (সেবা চলছে বা শেষ, বিল হয়নি), কোটেশন (চালু থাকলে খোলে, নইলে নতুন — সারি 52),
    জমার আর বাকি টাকার পে-লিংক (অঙ্ক খালি = যা বাকি; [[PayLinkSendController]])। যা এখন হয় না তা ধূসর, কারণসহ।
--}}
@php
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use Illuminate\Support\Facades\Route;

    $user = auth()->user();
    $noKey = __('core.row_menu.why_no_key');
    $early = in_array($a->state, ['requested', 'confirmed'], true);
    $open = in_array($a->state, ['requested', 'confirmed', 'arrived', 'in_service'], true);
    $billable = $a->state === 'in_service' || ($a->state === 'completed' && ! $a->sales_invoice_id);

    $work = [[
        'label' => __('beauty::foh.today.bill'), 'icon' => 'receipt', 'url' => route('beauty.checkout.booking', $a->public_id),
        'off' => ! $user?->can('beauty.checkout') ? $noKey : ($billable ? null : __($a->sales_invoice_id ? 'beauty::list.why.billed' : 'beauty::list.why.not_in_service')),
    ]];

    if (Route::has('beauty.quote.create')) {
        $liveQuote = \App\Modules\Beauty\Models\Quote::query()->where('appointment_id', $a->id)->where('state', '!=', 'replaced')->latest('id')->value('public_id');
        $canQuote = (bool) $user?->can('beauty.quote.manage');
        $work[] = $liveQuote
            ? ['label' => __('beauty::quote.open_link'), 'icon' => 'paper', 'url' => route('beauty.quote.show', $liveQuote), 'off' => $canQuote ? null : $noKey]
            : ['label' => __('beauty::quote.new'), 'icon' => 'paper', 'url' => route('beauty.quote.create', $a->public_id),
               'off' => ! $canQuote ? $noKey : (! $early ? __('beauty::list.why.quote_before') : (! $a->customer_id ? __('beauty::list.why.no_customer') : null))];
    }

    if (Route::has('beauty.pay_link.send')) {
        $canLink = (bool) $user?->can('beauty.checkout');
        foreach (['deposit', 'balance'] as $purpose) {
            $work[] = ['label' => __('beauty::list.action.pay_link_'.$purpose), 'icon' => 'sms', 'url' => route('beauty.pay_link.send', $a->id), 'method' => 'post',
                'fields' => ['purpose' => $purpose],
                'off' => ! $canLink ? $noKey : (! $a->customer_id ? __('beauty::list.why.no_customer') : ($open ? null : __('beauty::list.why.closed')))];
        }
    }

    $items = BeautyRowMenus::build((string) $a->group_name, __('beauty::foh.today.state_is.'.$a->state),
        $user?->can('beauty.appointment.view') && Route::has('beauty.journey.show') ? route('beauty.journey.show', $a->public_id) : null, null, $work);
@endphp
<span class="contents" data-group-actions="{{ $a->id }}"><x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" /></span>
