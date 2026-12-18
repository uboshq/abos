<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentException;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\SharedDoc;
use App\Modules\Crm\Services\DocViews;
use App\Modules\Crm\Services\SalesEmails;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৭ — রেকর্ড থেকে PDF ভাগ (crm.doc.share): লিংক একবারই দেখানো; বাতিল কেবল যিনি ভাগ করেছেন বা ম্যানেজার।
 */
class DocShareController extends Controller implements HasMiddleware
{
    public function __construct(private readonly DocViews $docs) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.doc.share')];
    }

    public function share(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(SalesEmails::RECORDS)],
            'id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:160'],
            'file' => ['required', 'file', 'max:'.(DocViews::MAX_BYTES / 1024)],
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        try {
            [, $token] = $this->docs->share($request->user(), $data['type'], (int) $data['id'], $data['title'], $request->file('file'), (int) ($data['days'] ?? 30));
        } catch (InvalidArgumentException|AttachmentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return back()->with('doc_link', route('crm.doc.public', $token))->with('saved', __('crm::doc.shared'));
    }

    public function revoke(Request $request, int $doc): RedirectResponse
    {
        $row = SharedDoc::query()->where('company_id', CompanyContext::id())->findOrFail($doc);
        abort_unless((int) $row->created_by === (int) $request->user()->id || $request->user()->can('crm.email_template.manage'), 403);
        $this->docs->revoke($row);

        return back()->with('saved', __('crm::doc.revoked'));
    }
}
