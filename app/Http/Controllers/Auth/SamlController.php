<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Security\SamlSignOn;
use App\Core\Security\SingleSignOn;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SsoApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ⭐ অফিসের SSO, SAML 2.0 — কোম্পানির দুই খোলা দরজা ([[SamlSignOn]]; সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬)।
 *
 *   login.saml.metadata  (GET)   SP মেটাডেটা — IdP-তে বসানোর জন্য; entity ID এই ঠিকানাই
 *   login.saml.acs       (POST)  IdP-র উত্তর — যাচাই করে ফেরার পাতায় (GET, ব্রাউজারের নিজের সেশনসহ)
 *
 * ⓘ `{company}` কোম্পানির public_id (UUID) — নাম নয় (Zero Trust, প্ল্যান ১৬.৩)। কোম্পানির অফিসের SSO SAML-এ চালু আর পূর্ণ না হলে ৪০৪।
 * ⛔ দুটোই `web`-এর বাইরে: IdP-র POST অন্য সাইট থেকে, তাতে সেশনের কুকি আসে না — `web` থাকলে নতুন সেশন বানিয়ে ব্রাউজারের আসল
 *   সেশনের কুকিই বদলে দিত, আর CSRF-এর চাবিও IdP-র কাছে নেই। এখানে কেউ ঢোকেন না; ঢোকা ফেরার পাতায়, সেশন মিলিয়ে।
 */
final class SamlController extends Controller
{
    public function __construct(private readonly SamlSignOn $saml, private readonly SingleSignOn $sso) {}

    public function metadata(string $company): Response
    {
        [$app, $publicId] = $this->appOf($company);
        $xml = $this->saml->metadata($app, $publicId);

        abort_if($xml === null, 404);

        return response($xml, 200, ['Content-Type' => 'application/samlmetadata+xml; charset=utf-8']);
    }

    public function acs(Request $request, string $company): RedirectResponse
    {
        [$app, $publicId] = $this->appOf($company);

        $state = $this->saml->acs($app, $publicId, PhoneInput::posted($request, 'SAMLResponse', ''), PhoneInput::posted($request, 'RelayState', ''));

        // ⓘ ৩০৩ — POST-এর পরে ফেরার পাতা GET-এ। state না চেনা গেলেও সেখানেই (state ছাড়া) — সেখানে "সময় পেরিয়েছে", সেশনের
        //   বার্তা সেশনওয়ালা পাতাতেই বসে (এখানে সেশন নেই)
        return redirect()->route('login.sso.back', $state === null ? [] : ['state' => $state], 303);
    }

    /** @return array{0: SsoApp, 1: string} */
    private function appOf(string $company): array
    {
        $id = Company::query()->where('public_id', $company)->value('id');
        $app = is_numeric($id) ? $this->sso->app((int) $id, SsoApp::OIDC) : null;

        abort_unless($app !== null && $app->speaksSaml(), 404);

        return [$app, $company];
    }
}
