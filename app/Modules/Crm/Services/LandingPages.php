<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use Illuminate\Support\Facades\DB;
use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Modules\Crm\Models\LandingPage;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Models\WebFormEntry;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * ল্যান্ডিং পেজ (CRM ফাঁক-তালিকা) — প্রচারণার নিজের পাতা; জমা যায় ওয়েব-ফর্মের একই দরজায় ([[WebForms::submit()]] —
 * লিড, একই লিড, স্প্যাম, সীমা, সম্মতি সব সেখানে)।
 *
 * ⛔ পাতা আর তার ফর্ম একই শাখার; বন্ধ ফর্মে পাতা বানানো যায় না।
 * ⓘ লেখা সাদা লেখা — HTML নয় (পাতায় e() করে দেখানো); ছবি এখনো নয়।
 */
final class LandingPages
{
    use ReadsTheRowUnderLock;

    /** @param array{title:string, web_form_id:int, intro?:?string, points?:?string, button_label?:?string} $data */
    public function create(int $companyId, int $branchId, array $data, ?int $by = null): LandingPage
    {
        $title = trim((string) ($data['title'] ?? ''));
        $this->mustBe($title !== '', 'A page needs a title.');
        $form = WebForm::query()->whereKey((int) ($data['web_form_id'] ?? 0))->where('company_id', $companyId)->first();
        $this->mustBe($form !== null && $form->is_active && (int) $form->branch_id === $branchId, 'Pick an open form of the same branch.');
        $points = array_values(array_filter(array_map(fn ($l) => Str::limit(trim($l), 200, ''), preg_split('/\R/u', (string) ($data['points'] ?? '')) ?: []),
            fn ($l) => $l !== ''));

        return LandingPage::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'web_form_id' => $form->id,
            'slug' => (Str::slug(Str::limit($title, 60, '')) ?: 'page').'-'.Str::lower(Str::random(6)),
            'title' => Str::limit($title, 150, ''),
            'intro' => ($data['intro'] ?? '') !== '' ? Str::limit((string) $data['intro'], 3000, '') : null,
            'points' => array_slice($points, 0, 6) ?: null,
            'button_label' => ($data['button_label'] ?? '') !== '' ? Str::limit((string) $data['button_label'], 60, '') : null,
            'is_active' => true,
            'created_by' => $by,
        ]);
    }

    public function close(LandingPage $page): void
    {
        DB::transaction(function () use ($page): void {
            $this->lockFresh($page);
            $page->is_active = false;
            $page->save();
        });
    }

    /** দেখা গোনা — সরাসরি সারিতে (audit-এর সারি নয়) */
    public function seen(LandingPage $page): void
    {
        LandingPage::query()->withoutGlobalScopes()->whereKey($page->id)->increment('views');
    }

    /** @return array{views:int, entries:int, leads:int, rate:?float, sources: array<string, int>} */
    public function stats(LandingPage $page): array
    {
        $entries = WebFormEntry::query()->where('landing_page_id', $page->id)->get(['status', 'utm']);
        $leads = $entries->whereIn('status', ['lead', 'duplicate'])->count();
        $sources = $entries->map(fn ($e) => (string) (($e->utm ?? [])['utm_source'] ?? '-'))->countBy()->sortDesc()->all();

        return ['views' => (int) $page->views, 'entries' => $entries->count(), 'leads' => $leads,
            'rate' => (int) $page->views === 0 ? null : round($leads * 100 / (int) $page->views, 1), 'sources' => $sources];
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
