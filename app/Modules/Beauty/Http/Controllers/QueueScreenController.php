<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Beauty\Models\QueueTicket;
use App\Core\Engines\Queue\QueueEngine;
use App\Modules\Beauty\Queue\QueueErrors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ লগইন ছাড়া তিন পাতা (বিউটি B0, নমুনা ট্যাব ২) — দোকানের টিভি, দরজার QR থেকে নিজে টোকেন, আর নিজের টোকেনের অবস্থা।
 *
 * ⛔ টিভিতে শুধু টোকেন নম্বর — নাম, ফোন, সেবা কখনো নয় (গোপনীয়তা, মালিকের পরিকল্পনা)।
 * ⓘ ঠিকানায় কোম্পানির কোড + শাখা + চাবি (`beauty.queue_token`); চাবি খালি বা ভুল = ৪০৪, সার্ভিসের টিভির মতো ([[\App\Modules\Service\Http\Controllers\QueueScreenController]])।
 */
final class QueueScreenController extends Controller
{
    public function tv(Request $request, string $company, int $branch, string $token): View
    {
        $this->forgetStaff($request);
        $this->open($company, $branch, $token);
        $waiting = QueueController::models(app(QueueEngine::class)->waiting($branch));

        return view('beauty::foh.queue.tv', [
            'calling' => $waiting->where('state', QueueTicket::CALLED)->values()->map(fn (QueueTicket $t) => ['token' => $t->token(), 'station' => (string) $t->station])->all(),
            'next' => $waiting->where('state', QueueTicket::WAITING)->take(8)->values()->map(fn (QueueTicket $t) => ['token' => $t->token(), 'eta' => $t->eta_min])->all(),
        ]);
    }

    public function joinForm(string $company, int $branch, string $token): View
    {
        $this->open($company, $branch, $token);

        return view('beauty::foh.queue.join', ['action' => route('beauty.queue.join.store', compact('company', 'branch', 'token'))]);
    }

    public function join(Request $request, string $company, int $branch, string $token): RedirectResponse
    {
        $this->open($company, $branch, $token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:20'],
            'services' => ['nullable', 'string', 'max:200'],
        ]);
        $data['services'] = array_values(array_filter(array_map('trim', explode('+', (string) ($data['services'] ?? '')))));
        $id = QueueErrors::wrap(fn () => app(QueueEngine::class)->issue($branch, $data, 'qr'));

        return redirect()->route('beauty.queue.mine', ['company' => $company, 'ticket' => QueueTicket::query()->withoutGlobalScope('user-branch')->findOrFail($id)->public_id]);
    }

    /** নিজের টোকেন — নম্বর, সামনে কতজন, আনুমানিক মিনিট; ঠিকানায় অনুমানযোগ্য নয় এমন public_id */
    public function mine(string $company, string $ticket): View
    {
        $c = $this->company($company);
        $row = QueueTicket::query()->withoutGlobalScope('user-branch')->where('company_id', $c->id)->where('public_id', $ticket)->firstOrFail();
        CompanyContext::set((int) $c->id, (int) $row->branch_id);
        $ahead = collect(app(QueueEngine::class)->waiting((int) $row->branch_id))->search(fn (array $t) => $t['id'] === (int) $row->id);

        return view('beauty::foh.queue.mine', ['ticket' => $row, 'ahead' => $ahead === false ? null : (int) $ahead]);
    }

    private function open(string $company, int $branch, string $token): void
    {
        $c = $this->company($company);
        $held = (string) app(SettingsService::class)->get('beauty.queue_token', '');
        abort_unless($held !== '' && hash_equals($held, $token), 404);
        abort_unless(Branch::query()->withoutGlobalScopes()->where('company_id', $c->id)->whereKey($branch)->exists(), 404);
        CompanyContext::set((int) $c->id, $branch);
    }

    private function company(string $code): Company
    {
        abort_unless(preg_match('/^[a-z0-9_-]{2,30}$/', $code) === 1, 404);
        $c = Company::query()->whereRaw('LOWER(code) = ?', [$code])->first();
        abort_if($c === null, 404);
        CompanyContext::set((int) $c->id, null);

        return $c;
    }

    /** ⛔ টিভিতে কর্মী লগইন করে খুললে সেশন থেকে যেত — পর্দায় ঢুকলেই লগআউট (সার্ভিসের রিভিউ ২-এর শিক্ষা) */
    private function forgetStaff(Request $request): void
    {
        if (auth()->check()) {
            auth()->guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
