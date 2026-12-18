<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Crm\Models\Event;
use App\Modules\Crm\Models\EventRegistration;
use App\Modules\Crm\Services\Events;
use App\Modules\Crm\Support\ModulesOn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * ইভেন্টের খোলা পাতা ([[Events]]): নাম লেখানো, নিজের কোড, বাতিল।
 *
 * ⛔ লগইন নেই — ইভেন্টের ৪০ অক্ষরের চাবিই চাবি; বাতিলের চাবি আলাদা (কেবল sha256)। না মিললে বা CRM বন্ধে ৪০৪।
 * ⓘ অনলাইন লিংক দেখানো হয় কেবল নাম লেখানোর পরে, নিজের পাতায়।
 */
final class EventPublicController extends Controller
{
    public function __construct(
        private readonly Events $events,
        private readonly ModulesOn $modules,
    ) {}

    public function show(string $token): View
    {
        $event = $this->event($token);

        return view('crm::event.public', [
            'event' => $event,
            'token' => $token,
            'company' => Company::query()->find($event->company_id),
            'left' => $this->events->seatsLeft($event),
            'open' => $event->is_open && $event->ends_at->isFuture(),
        ]);
    }

    public function register(Request $request, string $token): RedirectResponse
    {
        $event = $this->event($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:190'],
            'website' => ['nullable', 'string', 'max:200'],
        ]);
        try {
            [, $cancel] = $this->events->register($event, $data);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['phone' => __('crm::event.already')]);
        } catch (LogicException) {
            throw ValidationException::withMessages(['name' => __('crm::event.closed_or_full')]);
        }

        return redirect()->route('crm.event.mine', $cancel)->with('saved', __('crm::event.registered'));
    }

    public function mine(string $cancel): View
    {
        $reg = $this->registration($cancel);
        $event = Event::query()->withoutGlobalScopes()->findOrFail($reg->event_id);

        return view('crm::event.mine', [
            'reg' => $reg,
            'event' => $event,
            'cancel' => $cancel,
            'company' => Company::query()->find($event->company_id),
            'canCancel' => $reg->status === 'registered' && $event->starts_at->isFuture(),
        ]);
    }

    public function cancel(string $cancel): RedirectResponse
    {
        $reg = $this->registration($cancel);
        try {
            $this->events->cancel($reg);
        } catch (LogicException) {
            throw ValidationException::withMessages(['cancel' => __('crm::event.cannot_cancel')]);
        }

        return redirect()->route('crm.event.mine', $cancel)->with('saved', __('crm::event.cancelled'));
    }

    private function event(string $token): Event
    {
        $event = Event::query()->withoutGlobalScopes()->where('token', $token)->first();
        abort_if($event === null, 404);
        CompanyContext::set((int) $event->company_id, (int) $event->branch_id);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $event;
    }

    private function registration(string $cancel): EventRegistration
    {
        $reg = $this->events->findByCancelToken($cancel);
        abort_if($reg === null, 404);
        CompanyContext::set((int) $reg->company_id);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $reg;
    }
}
