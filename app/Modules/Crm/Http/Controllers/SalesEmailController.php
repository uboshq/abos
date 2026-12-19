<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\EmailTemplate;
use App\Modules\Crm\Models\TrackedEmail;
use App\Modules\Crm\Services\SalesEmails;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৪ — রেকর্ড থেকে ১:১ মেইল (crm.email.send), পাঠানো মেইলের খাতা (নিজেরগুলো; crm.email_template.manage সবার),
 * তৈরি লেখা (নিজের বা — manage চাবিতে — সবার)।
 */
class SalesEmailController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly SalesEmails $emails,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.email.send'),
            new Middleware('can:crm.email_template.manage', only: ['closeTemplate']),
        ];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $base = TrackedEmail::query()->where('company_id', CompanyContext::id())
            ->when(! $user->can('crm.email_template.manage'), fn ($q) => $q->where('user_id', $user->id));

        $list = fn () => (clone $base)->when(trim((string) $request->query('q')) !== '', fn ($q) => $q->where('subject', 'like', '%'.addcslashes(trim((string) $request->query('q')), '%_\\').'%'));
        $filters = \App\Core\ListFilter\Columns::set([]);
        $query = $list()->with('sender');
        $filters->apply($query, $request);

        $sent = (clone $base)->count();
        $opened = (clone $base)->whereNotNull('opened_at')->count();
        $clicked = (clone $base)->whereNotNull('clicked_at')->count();

        return view('crm::email.index', [
            'menu' => $this->menu->forUser($user),
            // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (বিষয়), প্যানেল (গোনাসহ), সাজানো
            'filters' => \App\Core\ListFilter\Panel::of($filters, $list, $request),
            'emails' => \App\Core\ListFilter\ListSort::apply($query, $request, ['newest' => ['sent_at', 'desc'], 'oldest' => ['sent_at', 'asc']])
                ->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'totals' => [
                'sent' => $sent,
                'opened' => $opened,
                'clicked' => $clicked,
                'open_pct' => $sent > 0 ? (int) round($opened * 100 / $sent) : null,
                'click_pct' => $sent > 0 ? (int) round($clicked * 100 / $sent) : null,
            ],
        ]);
    }

    public function compose(Request $request): View
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(SalesEmails::RECORDS)],
            'id' => ['required', 'integer'],
            'template' => ['nullable', 'integer'],
        ]);
        $user = $request->user();

        try {
            $record = $this->emails->record($user, $data['type'], (int) $data['id']);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        $templates = $this->emails->templatesFor($user)->get();
        $template = isset($data['template']) ? $templates->firstWhere('id', (int) $data['template']) : null;

        return view('crm::email.compose', [
            'menu' => $this->menu->forUser($user),
            'record' => $record,
            'templates' => $templates,
            'template' => $template,
            'subject' => $template ? $this->emails->fill($template->subject, $record, $user) : '',
            'body' => $template ? $this->emails->fill($template->body, $record, $user) : '',
            'canSend' => $this->emails->canSend($user),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(SalesEmails::RECORDS)],
            'id' => ['required', 'integer'],
            'to' => ['required', 'email', 'max:200'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            'template_id' => ['nullable', 'integer'],
        ]);

        try {
            $row = $this->emails->send($request->user(), $data['type'], (int) $data['id'], $data['to'], $data['subject'], $data['body'],
                isset($data['template_id']) ? (int) $data['template_id'] : null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['to' => $e->getMessage()]);
        } catch (LogicException $e) {
            throw ValidationException::withMessages(['body' => $e->getMessage()]);
        }

        $back = $this->emails->record($request->user(), $data['type'], (int) $data['id'])['url'];

        return redirect()->to($back)->with('saved', __('crm::email.sent', ['to' => $row->to_email]));
    }

    public function templates(Request $request): View
    {
        $user = $request->user();
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (নাম, বিষয়), সাজানো, পাতা
        $list = fn () => $this->emails->templatesFor($user)->when(trim((string) $request->query('q')) !== '',
            fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes(trim((string) $request->query('q')), '%_\\').'%')->orWhere('subject', 'like', '%'.addcslashes(trim((string) $request->query('q')), '%_\\').'%')));
        $filters = \App\Core\ListFilter\Columns::set([]);
        $query = $list();
        $filters->apply($query, $request);

        return view('crm::email.templates', [
            'menu' => $this->menu->forUser($user),
            'filters' => \App\Core\ListFilter\Panel::of($filters, $list, $request),
            'templates' => \App\Core\ListFilter\ListSort::apply($query, $request, ['name_az' => ['name', 'asc'], 'name_za' => ['name', 'desc'], 'newest' => ['id', 'desc']])
                ->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'mayShare' => $user->can('crm.email_template.manage'),
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            'shared' => ['nullable', 'boolean'],
        ]);

        $this->emails->saveTemplate($data, $request->user(), $request->user()->can('crm.email_template.manage'));

        return redirect()->route('crm.email.templates')->with('saved', __('crm::email.template_saved'));
    }

    public function closeTemplate(Request $request, int $template): RedirectResponse
    {
        $row = EmailTemplate::query()->where('company_id', CompanyContext::id())->findOrFail($template);
        $row->update(['is_active' => false]);

        return redirect()->route('crm.email.templates')->with('saved', __('crm::email.template_closed'));
    }
}
