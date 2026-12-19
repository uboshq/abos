<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\CompanyBackups;
use App\Core\Services\MenuBuilder;
use App\Core\Services\Ownership;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * ⭐ সিস্টেম অ্যাডমিন › আমার ব্যাকআপ — কোম্পানির সুপার অ্যাডমিন নিজে ব্যাকআপ নেন, ঘণ্টায়/দিনে চালান, নামান, পেনড্রাইভে রাখেন
 *   (মালিক, ১৬ ডিসেম্বর ২০২৬)। ⛔ কেবল সুপার অ্যাডমিন, কেবল নিজের কোম্পানির ফাইল।
 */
final class CompanyBackupController extends Controller
{
    public function index(Request $request, MenuBuilder $menu, SettingsService $settings): View
    {
        $companyId = $this->guard($request);

        return view('platform.company-backup', [
            'menu' => $menu->forUser($request->user()),
            'files' => CompanyBackups::files($companyId),
            'plan' => [
                'hourly' => (bool) $settings->get('system.backup.company_hourly', false),
                'daily' => (bool) $settings->get('system.backup.company_daily', true),
                'keep_hours' => (int) $settings->get('system.backup.keep_hours', 24),
                'keep_days' => (int) $settings->get('system.backup.keep_days', 30),
            ],
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $companyId = $this->guard($request);
        $made = CompanyBackups::make(Company::query()->findOrFail($companyId));

        return back()->with('saved', __('platform.cbk.made', $made));
    }

    public function plan(Request $request, SettingsService $settings): RedirectResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'hourly' => ['nullable', 'boolean'],
            'daily' => ['nullable', 'boolean'],
            'keep_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'keep_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);
        $settings->set('system.backup.company_hourly', (bool) ($data['hourly'] ?? false));
        $settings->set('system.backup.company_daily', (bool) ($data['daily'] ?? false));
        $settings->set('system.backup.keep_hours', (int) $data['keep_hours']);
        $settings->set('system.backup.keep_days', (int) $data['keep_days']);

        return back()->with('saved', __('platform.cbk.plan_saved'));
    }

    public function download(Request $request, string $file): BinaryFileResponse
    {
        $companyId = $this->guard($request);
        $path = CompanyBackups::path($companyId, $file);
        abort_if($path === null, 404);

        return response()->download($path);
    }

    /** ⓘ পেনড্রাইভের জন্য — আজকের ব্যাকআপ না থাকলে এখনই বানিয়ে সবচেয়ে নতুনটা দেয় */
    public function latest(Request $request): BinaryFileResponse
    {
        $companyId = $this->guard($request);
        $files = CompanyBackups::files($companyId);
        if ($files === [] || ! $files[0]['at']->isToday()) {
            CompanyBackups::make(Company::query()->findOrFail($companyId));
            $files = CompanyBackups::files($companyId);
        }
        abort_if($files === [], 404);

        return response()->download((string) CompanyBackups::path($companyId, $files[0]['name']));
    }

    /**
     * Menu row: shown only to whoever the door below lets in (platform on, and the company's owner). The row asked only for
     * system_admin.settings.manage, so a manager with that key saw "My backup" and got a 403 (phone audit, 20 Dec 2026).
     */
    public static function shownInMenu(): bool
    {
        $user = auth()->user();
        $companyId = (int) CompanyContext::id();

        return \App\Core\Platform\PlatformRole::enabled() && $user !== null && $companyId > 0
            && app(Ownership::class)->isOwnerIn($user, $companyId);
    }

    private function guard(Request $request): int
    {
        $companyId = (int) CompanyContext::id();
        abort_unless($companyId > 0 && app(Ownership::class)->isOwnerIn($request->user(), $companyId), 403);

        return $companyId;
    }
}
