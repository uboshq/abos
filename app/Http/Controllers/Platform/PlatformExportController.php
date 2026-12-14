<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\CompanyExport;
use App\Core\Platform\Models\PlatformEvent;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** ⭐ বিদায় ও পূর্ণ রপ্তানি — বানানো, তালিকা, নামানো; প্রতিটা ধাপ কাজের খাতায় (বড় কাজ) */
final class PlatformExportController extends PlatformController
{
    public function store(Request $request, Company $company, CompanyExport $export): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        if (\App\Core\Platform\TwoPerson::on()) {
            \App\Core\Platform\TwoPerson::ask('export', $company, [], $data['reason'], $request->user());

            return redirect()->to(route('platform.company.show', $company).'#exit')->with('saved', __('platform.two.waiting'));
        }
        $made = $export->run($company);
        PlatformEvent::write($request->user(), $company->id, 'export', 'full', null, $made['file'].' · '.$made['tables'].' tables · '.$made['rows'].' rows', $data['reason']);

        return redirect()->to(route('platform.company.show', $company).'#exit')->with('saved', __('platform.exit.made', $made));
    }

    public function download(Request $request, Company $company, string $file): BinaryFileResponse
    {
        $this->authorizePlatform('lifecycle');
        $prefix = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $company->code).'-';
        abort_unless(preg_match('/^[A-Za-z0-9_-]+\.zip$/', $file) === 1 && str_starts_with($file, $prefix), 404);
        $path = CompanyExport::dir().'/'.$file;
        abort_unless(is_file($path), 404);
        PlatformEvent::write($request->user(), $company->id, 'export', 'download', null, $file);

        return response()->download($path);
    }
}
