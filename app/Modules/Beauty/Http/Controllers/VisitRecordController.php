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
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Professional;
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

    public function show(Attachment $attachment, AttachmentEngine $files): Response
    {
        abort_unless($attachment->source_module === BeautyVisitRecordStore::MODULE
            && in_array($attachment->source_entity, array_map(fn ($s) => VisitRecordEngine::entity($s), VisitRecordEngine::SIDES), true)
            && AppointmentLine::query()->whereKey($attachment->source_entity_id)->exists(), 404);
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
        $own = $line->professional_id !== null && Professional::query()->whereKey($line->professional_id)->where('user_id', $user?->id)->exists();
        abort_unless($own || ($user?->can('beauty.appointment.update') ?? false), 403);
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
