<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\Csp;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\LiveChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;
use LogicException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৩ — দর্শকের দিক: চ্যাটের ছোট পাতা (iframe-এ, কেবল উইজেটের সাইটগুলোর ভিতরে) আর বার্তা আনা-পাঠানো
 * (API, লগইন নেই — টোকেন আর দর্শকের চাবিই দরজা; IP ধরে মিনিটের সীমা, উইজেটের ঘণ্টার সীমা [[LiveChat]]-এ)।
 */
final class ChatPublicController extends Controller
{
    public function __construct(private readonly LiveChat $chat) {}

    public function frame(Request $request, string $token): Response
    {
        try {
            $widget = $this->chat->widget($token);
        } catch (LogicException) {
            abort(404);
        }

        // ⛔ `?v[]=x` অ্যারে — চাবি নয়, 404 (অতিথির পাতার অডিট, ২৪ ডিসেম্বর ২০২৬; আগে ৫০০)
        $key = PhoneInput::text($request, 'v');
        abort_unless($this->chat->validKey($key), 404);

        $response = response()->view('crm::chat.frame', [
            'widget' => $widget,
            'key' => $key,
        ]);

        /*
         * ⛔ কেবল উইজেটের সাইটগুলো এই পাতা iframe-এ বসাতে পারে — বাকি সব জায়গায় ব্রাউজার আটকায় (ক্লিক চুরি নয়)।
         * ⓘ নিজের CSP বসালে মিডলওয়্যার আর ছোঁয় না ([[ContentSecurityPolicy]]); বাকি নিয়ম সাধারণ পাতার মতোই কড়া।
         */
        $nonce = Csp::nonce();
        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'nonce-{$nonce}'",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            'frame-ancestors '.implode(' ', $widget->originList()),
        ]));
        $response->headers->remove('X-Frame-Options');

        return $response;
    }

    public function messages(Request $request, string $token): JsonResponse
    {
        try {
            $widget = $this->chat->widget($token);

            return response()->json([
                'ok' => true,
                'messages' => $this->chat->messages($widget, PhoneInput::text($request, 'v'), (int) PhoneInput::text($request, 'after', '0')),
            ]);
        } catch (InvalidArgumentException) {
            // ⓘ আগে এটা — InvalidArgumentException নিজেও LogicException
            return response()->json(['ok' => false], 422);
        } catch (LogicException) {
            return response()->json(['ok' => false], 404);
        }
    }

    public function send(Request $request, string $token): JsonResponse
    {
        try {
            $widget = $this->chat->widget($token);
        } catch (LogicException) {
            return response()->json(['ok' => false, 'message' => __('crm::chat.closed_public')], 404);
        }

        try {
            $message = $this->chat->send($widget, PhoneInput::posted($request, 'v'), PhoneInput::posted($request, 'body'),
                is_string($request->input('name')) ? $request->input('name') : null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (LogicException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 429);
        }

        return response()->json(['ok' => true, 'id' => (int) $message->id]);
    }
}
