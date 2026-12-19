<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Attachment\AttachmentException;
use App\Core\Engines\VisitRecord\VisitRecordEngine;
use App\Core\Engines\VisitRecord\VisitRecordRefused;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\User;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Support\BranchWall;
use App\Modules\Beauty\VisitRecord\BeautyVisitRecordStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটি — সেবার পরের নোট আর আগে/পরের ছবি (abos-64, B3): কাজ [[VisitRecordEngine]]-এ।
 *
 * ⓘ লিখতে পারেন রিসেপশন/ম্যানেজার (beauty.appointment.update) আর যে কর্মী লাইনটা করলেন (নিজের লগইন বাঁধা bw_professionals)।
 * ⓘ ছবি দেখা — সংযুক্তি বিউটির লাইনের হতে হবে; দেখার চাবি রুটে (beauty.appointment.view), private disk থেকে পাঠানো, ক্যাশ নয়।
 */
final class VisitRecordController extends Controller
{
    public function __construct(private readonly VisitRecordEngine $engine) {}

    public function note(Request $request, AppointmentLine $line): RedirectResponse
    {
        $this->mayWrite($request->user(), $line);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:'.VisitRecordEngine::NOTE_MAX]]);
        $this->refusals(fn () => $this->engine->note((int) $line->id, $data['note'] ?? null, $request->user()?->id));

        return back()->with('status', __('beauty::foh.visit.noted'));
    }

    public function photo(Request $request, AppointmentLine $line): RedirectResponse
    {
        $this->mayWrite($request->user(), $line);
        $data = $request->validate([
            'side' => ['required', Rule::in(VisitRecordEngine::SIDES)],
            'photo' => ['required', 'file', 'image', 'max:10240'],
        ]);
        $this->refusals(fn () => $this->engine->photo((int) $line->id, (string) $data['side'], $request->file('photo'), $request->user()?->id));

        return back()->with('status', __('beauty::foh.visit.photo_kept'));
    }

    /**
     * ⭐ মুখের চার্ট (সারি 97) — লাইনের নিজের কর্মী, নয়তো চার্টের চাবি (beauty.clinical.chart); কাজ [[VisitRecordEngine::chart()]]-এ।
     */
    public function chart(Request $request, AppointmentLine $line): RedirectResponse
    {
        BranchWall::guard($request->user(), Appointment::query()->whereKey($line->appointment_id)->value('branch_id'));
        abort_unless($this->ownLine($request->user(), $line) || ($request->user()?->can('beauty.clinical.chart') ?? false), 403);
        $data = $request->validate([
            'points' => ['nullable', 'array', 'max:'.(VisitRecordEngine::MAX_POINTS + 3)],
            'points.*.zone' => ['nullable', Rule::in(VisitRecordEngine::ZONES)],
            'points.*.product_id' => ['nullable', 'integer'],
            'points.*.batch_id' => ['nullable', 'integer'],
            'points.*.amount' => ['nullable', 'string', 'max:12'],
            'points.*.unit' => ['nullable', Rule::in(VisitRecordEngine::UNITS)],
            'points.*.note' => ['nullable', 'string', 'max:'.VisitRecordEngine::POINT_NOTE_MAX],
        ]);
        $n = $this->refusals(fn () => $this->engine->chart((int) $line->id, array_values($data['points'] ?? []), $request->user()?->id));

        return back()->with('status', __('beauty::foh.visit.chart_saved', ['n' => $n]));
    }

    public function show(Request $request, Attachment $attachment, AttachmentEngine $files): Response
    {
        abort_unless($attachment->source_module === BeautyVisitRecordStore::MODULE
            && in_array($attachment->source_entity, array_map(fn ($s) => VisitRecordEngine::entity($s), VisitRecordEngine::SIDES), true), 404);
        $line = AppointmentLine::query()->find($attachment->source_entity_id);
        abort_if($line === null, 404);
        // ⛔ নিজের দেখার শাখার বুকিং হলে তবেই; আর গ্রাহক ছবির সম্মতি তুলে নিলে পুরনো ছবিও আর নয় (Tab3-এর review)
        $booking = Appointment::query()->find($line->appointment_id, ['id', 'branch_id', 'customer_id']);
        abort_if($booking === null, 404);
        BranchWall::guard($request->user(), $booking->branch_id);
        $profiles = app(CustomerProfiles::class);
        abort_unless($booking->customer_id !== null && $profiles->may($profiles->current((int) $booking->customer_id), 'photo'), 404);
        abort_unless($files->exists($attachment), 404);

        return response($files->contents($attachment), 200, [
            'Content-Type' => AttachmentEngine::inlineType($attachment->mime_type) ?? 'application/octet-stream',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function mayWrite(?User $user, AppointmentLine $line): void
    {
        BranchWall::guard($user, Appointment::query()->whereKey($line->appointment_id)->value('branch_id'));
        abort_unless($this->ownLine($user, $line) || ($user?->can('beauty.appointment.update') ?? false), 403);
    }

    private function ownLine(?User $user, AppointmentLine $line): bool
    {
        return $user !== null && $line->professional_id !== null && Professional::query()->whereKey($line->professional_id)->where('user_id', $user->id)->exists();
    }

    private function refusals(\Closure $do): mixed
    {
        try {
            return $do();
        } catch (VisitRecordRefused $e) {
            throw ValidationException::withMessages([$e->field => __('beauty::foh.visit.refuse.'.$e->reason)]);
        } catch (AttachmentException $e) {
            throw ValidationException::withMessages(['photo' => __('beauty::foh.visit.refuse.bad_file')]);
        }
    }
}
