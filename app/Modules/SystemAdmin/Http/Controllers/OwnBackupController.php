<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\SystemAdmin\Services\OwnBackup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ "আমার ব্যাকআপ" — গ্রাহক কোম্পানি নিজের ডেটা নিজের কাছে রাখে (মালিক, ২১ ডিসেম্বর ২০২৬)।
 *
 * <p>দুই পথ: (ক) এখনই নামানো — পেন ড্রাইভে রাখার জন্য; (খ) কম্পিউটারে ঘণ্টায় ঘণ্টায় — একবার একটা ফাইল চালালে Windows নিজে প্রতি ঘণ্টায়
 *   একটা সই-করা লিংক থেকে নামিয়ে রাখে ([[pull()]])। লিংক বাতিল করলেই পুরনো লিংক অকেজো (`v` বদলায়)।
 * ⛔ কেবল নিজের কোম্পানি ([[OwnBackup]]); পাতা কেবল যিনি কোম্পানির সেটিং বদলাতে পারেন (রুটের `can:`)।
 */
final class OwnBackupController extends Controller
{
    public function __construct(
        private readonly OwnBackup $backup,
        private readonly SettingsService $settings,
        private readonly MenuBuilder $menu,
    ) {}

    public function index(Request $request): View
    {
        $agent = $this->agentRow();

        return view('system_admin::own-backup.index', [
            'menu' => $this->menu->forUser($request->user()),
            'last' => $this->backup->lastTaken(),
            'agentOn' => $agent !== null,
            'agentSince' => $agent['created_at'] ?? null,
        ]);
    }

    /** (ক) এখনই — নিজের কোম্পানির ZIP */
    public function download(): BinaryFileResponse
    {
        $companyId = (int) CompanyContext::id();
        $path = $this->backup->zip($companyId);
        $this->backup->markTaken($companyId, 'download');

        return response()->download($path, $this->fileName($companyId), ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** (খ) কম্পিউটারের ঘণ্টার ব্যাকআপ — নতুন লিংক বানিয়ে একবার-চালানোর ফাইল দেয়; আগের লিংক অকেজো */
    public function agent(): Response
    {
        $companyId = (int) CompanyContext::id();
        $company = Company::query()->whereKey($companyId)->firstOrFail();
        $v = bin2hex(random_bytes(16));
        $this->settings->set(OwnBackup::AGENT, ['v' => $v, 'created_at' => now()->toIso8601String()]);

        // ⓘ সই কেবল পথের উপর (`signed:relative`) — সার্ভারের সামনে https, ভেতরে অন্য ঠিকানা; পুরো ঠিকানায় সই মিলত না (ডেমোতে ৪০৩)
        $url = url(URL::signedRoute('system_admin.own_backup.pull', ['company' => $company->public_id, 'v' => $v], null, false));
        $ps1 = implode("\r\n", [
            '$u = \''.$url.'\'',
            '$d = Join-Path $env:USERPROFILE \'ManagioBackup\'',
            'New-Item -ItemType Directory -Force -Path $d | Out-Null',
            '$f = Join-Path $d (\'backup-\' + (Get-Date -Format \'yyyyMMdd-HHmm\') + \'.zip\')',
            'try { Invoke-WebRequest -Uri $u -OutFile $f -UseBasicParsing -TimeoutSec 900 } catch { }',
            'Get-ChildItem $d -Filter \'backup-*.zip\' | Sort-Object LastWriteTime -Descending | Select-Object -Skip 48 | Remove-Item -Force',
        ]);
        $b64 = base64_encode($ps1);
        $bat = implode("\r\n", [
            '@echo off',
            'rem Hourly backup of your own company data to this computer (folder: %USERPROFILE%\\ManagioBackup).',
            'set "DIR=%USERPROFILE%\\ManagioBackup"',
            'mkdir "%DIR%" 2>nul',
            'powershell -NoProfile -Command "[IO.File]::WriteAllText($env:USERPROFILE + \'\\ManagioBackup\\pull.ps1\', [Text.Encoding]::UTF8.GetString([Convert]::FromBase64String(\''.$b64.'\')))"',
            'schtasks /Create /SC HOURLY /TN "Managio Backup" /TR "powershell -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File \\"%DIR%\\pull.ps1\\"" /F',
            'powershell -NoProfile -ExecutionPolicy Bypass -File "%DIR%\\pull.ps1"',
            'echo Done. A backup is saved every hour in %DIR%',
            'pause',
            '',
        ]);

        return response($bat, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="managio-hourly-backup.bat"',
        ]);
    }

    /** লিংক বাতিল — কম্পিউটারের নামানো সাথে সাথে বন্ধ */
    public function revoke(): RedirectResponse
    {
        $this->settings->set(OwnBackup::AGENT, null);

        return redirect()->route('system_admin.own_backup.index')->with('saved', __('system_admin::own_backup.revoked'));
    }

    /** কম্পিউটারের নামানো — সই-করা লিংক (`signed`), আর লিংকের `v` কোম্পানির এখনকারটার সাথে মিলতে হয় */
    public function pull(Request $request, string $company): BinaryFileResponse
    {
        $row = Company::query()->where('public_id', $company)->where('is_active', true)->firstOrFail();
        $companyId = (int) $row->id;

        $current = CompanyContext::forCompany($companyId, fn () => $this->agentRow());
        abort_if($current === null || ! hash_equals((string) $current['v'], PhoneInput::text($request, 'v')), 404);

        $path = CompanyContext::forCompany($companyId, fn () => $this->backup->zip($companyId));
        $this->backup->markTaken($companyId, 'computer');

        return response()->download($path, $this->fileName($companyId), ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** @return array{v: string, created_at: string}|null */
    private function agentRow(): ?array
    {
        $v = $this->settings->get(OwnBackup::AGENT);
        $v = is_string($v) ? json_decode($v, true) : $v;

        return is_array($v) && ! empty($v['v']) ? $v : null;
    }

    private function fileName(int $companyId): string
    {
        $code = (string) (Company::query()->whereKey($companyId)->value('code') ?? 'company');

        return 'backup-'.$code.'-'.now()->format('Ymd-Hi').'.zip';
    }
}
