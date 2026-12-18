<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Services\WebForms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

/**
 * ⭐ CRM C5/C7 — ওয়েবসাইটের ফর্মের খোলা দরজা: `POST /api/v1/crm/forms/{token}` — লগইন নেই, টোকেনই ফর্ম।
 * ⓘ স্প্যাম, সীমা, একই লিড — সব [[WebForms]]-এ; এখানে শুধু উত্তর। বাইরে কখনো বলা হয় না জমাটা স্প্যাম ধরা পড়ল কি না
 *   (ফাঁদ ধরা পড়লে বট শিখে যায়) — সবাই একই "ধন্যবাদ" পায়।
 */
final class WebFormSubmitController extends Controller
{
    public function __invoke(Request $request, string $token, WebForms $forms): JsonResponse
    {
        try {
            $entry = $forms->submit($token, $request->only(['name', 'phone', 'email', 'company', 'message', 'consent', 'website']), $request->ip());
        } catch (LogicException) {
            return response()->json(['ok' => false, 'message' => 'This form is closed.'], 404);
        }

        if ($entry->status === 'invalid') {
            return response()->json(['ok' => false, 'message' => 'Please give your name and a phone number or an email.'], 422);
        }

        $thanks = WebForm::query()->withoutGlobalScopes()->whereKey($entry->form_id)->value('thank_you');

        return response()->json(['ok' => true, 'message' => $thanks ?? 'Thank you — we will be in touch.']);
    }
}
