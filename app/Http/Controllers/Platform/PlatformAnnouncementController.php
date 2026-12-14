<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformAnnouncement;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Support\PerPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** ⭐ ঘোষণা ও রিলিজ নোট — সব কোম্পানিকে খবর, রক্ষণাবেক্ষণের আগাম জানান, নতুন সংস্করণে কী এল (পরিকল্পনা ধাপ D) */
final class PlatformAnnouncementController extends PlatformController
{
    public function index(): View
    {
        $this->authorizePlatform('view');

        return $this->page('announcements', [
            'items' => PlatformAnnouncement::query()->latest('starts_at')->paginate(PerPage::of()),
            'plans' => PlatformPlan::query()->orderBy('sort')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');
        $data = $request->validate([
            'kind' => ['required', Rule::in(PlatformAnnouncement::KINDS)],
            'level' => ['required', Rule::in(PlatformAnnouncement::LEVELS)],
            'title' => ['required', 'string', 'max:191'],
            'body' => ['nullable', 'string', 'max:5000'],
            'version' => ['nullable', 'string', 'max:24'],
            'platform_plan_id' => ['nullable', 'integer', 'exists:platform_plans,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);
        $a = PlatformAnnouncement::query()->create($data + ['created_by' => $request->user()->id]);
        PlatformEvent::write($request->user(), null, 'announcement', $a->kind, null, $a->title);

        return back()->with('saved', __('platform.ann.saved'));
    }

    public function withdraw(Request $request, PlatformAnnouncement $announcement): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');
        $announcement->forceFill(['withdrawn_at' => now()])->save();
        PlatformEvent::write($request->user(), null, 'announcement', 'withdrawn', $announcement->title, null);

        return back()->with('saved', __('platform.ann.withdrawn'));
    }
}
