<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Beauty\Models\Consent;
use App\Core\Engines\Consent\ConsentEngine;
use App\Modules\Beauty\Consent\ConsentErrors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ গ্রাহকের ফোনে সম্মতি পূরণ ও সই — লগইন ছাড়া, চাবির লিংকে (নমুনা ট্যাব ৮)। চাবি ভুল = ৪০৪; সই হয়ে গেলে কেবল "সই হয়েছে"।
 */
final class ConsentFillController extends Controller
{
    public function show(string $company, string $token): View
    {
        $consent = $this->find($company, $token);

        return view('beauty::foh.consent.fill', ['consent' => $consent, 'company' => $company, 'token' => $token]);
    }

    public function store(Request $request, string $company, string $token, ConsentEngine $desk): RedirectResponse
    {
        $consent = $this->find($company, $token);
        $data = $request->validate([
            'answers' => ['array'],
            'answers.*' => ['nullable', 'in:yes,no'],
            'signer_name' => ['required', 'string', 'max:80'],
            'signature' => ['required', 'string', 'max:400000'],
            'photo_consent' => ['nullable', 'boolean'],
        ]);
        ConsentErrors::wrap(fn () => $desk->sign((int) $consent->id, (array) ($data['answers'] ?? []), $data['signer_name'], $data['signature'], (bool) ($data['photo_consent'] ?? false)));

        return redirect()->route('beauty.consent.fill', ['company' => $company, 'token' => $token]);
    }

    private function find(string $company, string $token): Consent
    {
        abort_unless(preg_match('/^[a-z0-9_-]{2,30}$/', $company) === 1 && preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1, 404);
        $c = Company::query()->whereRaw('LOWER(code) = ?', [$company])->first();
        abort_if($c === null, 404);
        CompanyContext::set((int) $c->id, null);
        // ⛔ লেখায় কেবল sha256; সই না হওয়া লিংক মেয়াদ পেরোলে আর খোলে না (সই-করাটা "হয়ে গেছে" দেখাতে খোলে)
        $consent = Consent::query()->withoutGlobalScope('user-branch')->where('token_hash', ConsentEngine::hash($token))->first();
        abort_if($consent === null, 404);
        abort_if(! $consent->isSigned() && ($consent->expires_at === null || $consent->expires_at->isPast()), 404);
        CompanyContext::set((int) $c->id, (int) $consent->branch_id);

        return $consent->load('form');
    }
}
