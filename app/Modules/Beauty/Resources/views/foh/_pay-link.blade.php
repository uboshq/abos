{{-- ⭐ বিউটি — "পে-লিংক পাঠাও" (abos-64): Commerce D3-এর [[PayLinkSendController]]-এ যায়; জমা বা বাকি টাকা গ্রাহকের ফোনে SMS। অঙ্ক খালি = যা বাকি। --}}
{{-- a web deposit came in but did not confirm the booking (hold ran out, or the flow refused) - the desk sees why --}}
@php($trouble = app(\App\Modules\Beauty\Services\Digital\PayLinks::class)->confirmTrouble((int) $appointment->id))
@if ($trouble !== null)
    <p class="mb-1 text-sm text-(--color-danger)" role="alert" data-deposit-not-confirmed="{{ $appointment->id }}">{{ __('beauty::pay.desk.confirm_failed', ['reason' => $trouble === \App\Modules\Beauty\Services\Digital\PayLinks::HOLD_LAPSED ? __('beauty::pay.desk.hold_lapsed') : $trouble]) }}</p>
@endif
@can('beauty.checkout')
    @if (\Illuminate\Support\Facades\Route::has('beauty.pay_link.send') && $appointment->customer_id !== null)
        <form method="POST" action="{{ route('beauty.pay_link.send', $appointment->id) }}" class="flex flex-wrap items-end gap-1" data-pay-link="{{ $appointment->id }}">
            @csrf
            <x-ui.select name="purpose" :id="'purpose-'.$appointment->id" :label="__('beauty::foh.pay_link.purpose')"
                :options="['deposit' => __('beauty::pay.purpose.deposit'), 'balance' => __('beauty::pay.purpose.balance')]" :selected="$purpose ?? 'balance'" />
            <x-ui.field name="amount" :id="'amount-'.$appointment->id" inputmode="decimal" :label="__('beauty::foh.pay_link.amount')" :hint="__('beauty::foh.pay_link.amount_hint')" />
            <x-ui.button type="submit" icon="sms" data-pay-link-send>{{ __('beauty::foh.pay_link.send') }}</x-ui.button>
        </form>
    @endif
@endcan
