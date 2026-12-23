<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Crm\Models\SharedDoc;
use App\Modules\Crm\Services\DocViews;
use App\Modules\Crm\Support\ModulesOn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৭ — গ্রাহকের দিক: ভাগ করা PDF-এর পাতা (লগইন নেই, লিংকের চাবিই চাবি; বাতিল বা মেয়াদ গেলে ৪০৪), ফাইলটা,
 * আর "এখনো দেখছি"। প্রতিটি খোলা খাতায় ([[DocViews]])।
 */
final class DocPublicController extends Controller
{
    public function __construct(
        private readonly DocViews $docs,
        private readonly ModulesOn $modules,
    ) {}

    public function show(Request $request, string $token): View
    {
        $doc = $this->doc($token);
        $view = $this->docs->viewed($doc, $request->ip(), $request->userAgent());

        return view('crm::doc.public', [
            'doc' => $doc,
            'token' => $token,
            'view' => $view,
            'company' => Company::query()->find($doc->company_id),
        ]);
    }

    public function file(string $token): Response
    {
        $doc = $this->doc($token);
        $file = $this->docs->fileOf($doc);
        $engine = app(AttachmentEngine::class);
        abort_if($file === null || ! $engine->exists($file), 404);

        return response($engine->contents($file), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9._-]+/', '-', $doc->title).'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function beat(Request $request, string $token): JsonResponse
    {
        $doc = $this->doc($token);

        return response()->json(['ok' => $this->docs->beat($doc, PhoneInput::posted($request, 'view'))]);
    }

    private function doc(string $token): SharedDoc
    {
        $doc = $this->docs->findDoc($token);
        abort_if($doc === null, 404);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $doc;
    }
}
