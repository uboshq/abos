<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Crm\Models\Booking;
use App\Modules\Crm\Models\BookingPage;
use App\Modules\Crm\Services\Bookings;
use App\Modules\Crm\Support\ModulesOn;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * বুকিং লিংক — গ্রাহকের দিক ([[Bookings]]): খালি সময় দেখা, নেওয়া, নিজের চাবিতে বাতিল।
 *
 * ⛔ লগইন নেই — লিংকের ৪০ অক্ষরের টোকেনই চাবি; বাতিলের চাবি আলাদা (কেবল sha256-এ রাখা)। না মিললে, বা CRM বন্ধে ৪০৪।
 * ⓘ রুট-গোষ্ঠী `picks_its_company` — কোম্পানি লিংক থেকে। দেখায় কেবল লিংকের নাম, মালিকের নাম আর খালি সময়;
 *   অন্যের সাক্ষাৎ বা কাজ কিছুই নয়।
 */
final class BookingPublicController extends Controller
{
    public function __construct(
        private readonly Bookings $bookings,
        private readonly ModulesOn $modules,
    ) {}

    public function show(string $token): View
    {
        $page = $this->page($token);
        $slots = collect($this->bookings->freeSlots($page))->groupBy(fn (CarbonImmutable $s) => $s->format('Y-m-d'));

        return view('crm::booking.public', [
            'page' => $page,
            'token' => $token,
            'company' => Company::query()->find($page->company_id),
            'owner' => \App\Models\User::query()->whereKey($page->owner_user_id)->value('name'),
            'slots' => $slots,
        ]);
    }

    public function book(Request $request, string $token): RedirectResponse
    {
        $page = $this->page($token);
        $data = $request->validate([
            'slot' => ['required', 'string', 'max:25'],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:190'],
            'note' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'string', 'max:200'],
        ]);
        try {
            [, $cancel] = $this->bookings->book($page, $data, $request->ip());
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['slot' => __('crm::booking.slot_gone')]);
        } catch (LogicException) {
            throw ValidationException::withMessages(['slot' => __('crm::booking.not_taken')]);
        }

        return redirect()->route('crm.book.mine', $cancel)->with('saved', __('crm::booking.booked'));
    }

    public function mine(string $cancel): View
    {
        $booking = $this->booking($cancel);
        $page = BookingPage::query()->withoutGlobalScopes()->findOrFail($booking->page_id);

        return view('crm::booking.mine', [
            'booking' => $booking,
            'page' => $page,
            'cancel' => $cancel,
            'company' => Company::query()->find($booking->company_id),
            'canCancel' => $booking->status === Booking::BOOKED && $booking->starts_at->isFuture(),
        ]);
    }

    public function cancel(string $cancel): RedirectResponse
    {
        $booking = $this->booking($cancel);
        try {
            $this->bookings->cancel($booking, __('crm::booking.cancelled_by_customer'));
        } catch (LogicException) {
            throw ValidationException::withMessages(['cancel' => __('crm::booking.cannot_cancel')]);
        }

        return redirect()->route('crm.book.mine', $cancel)->with('saved', __('crm::booking.cancelled'));
    }

    private function page(string $token): BookingPage
    {
        $page = BookingPage::query()->withoutGlobalScopes()->where('token', $token)->first();
        abort_if($page === null || ! $page->is_active, 404);
        CompanyContext::set((int) $page->company_id, (int) $page->branch_id);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $page;
    }

    private function booking(string $cancel): Booking
    {
        $booking = $this->bookings->findByCancelToken($cancel);
        abort_if($booking === null, 404);
        CompanyContext::set((int) $booking->company_id, (int) $booking->branch_id);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $booking;
    }
}
