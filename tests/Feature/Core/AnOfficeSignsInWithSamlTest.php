<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\SamlSignOn;
use App\Models\Company;
use App\Models\LoginAttempt;
use App\Models\SsoApp;
use App\Models\User;
use App\Models\UserSsoLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ অফিসের SSO, SAML 2.0-তে (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬; [[SamlSignOn]], [[SamlController]])।
 *
 * IdP-র জায়গায় পরীক্ষা নিজে: নিজের RSA চাবি আর সনদ বানায়, assertion লেখে আর php-saml-এর নিজের সই-যন্ত্রে (xmlseclibs) সই করে।
 * প্রতিটা নিয়ম: সই করা, জোড়া থাকা উত্তরে ঢোকা (দুই ধাপের পথ আর "স্বাগতম" আগের মতো) · সইহীন উত্তর · অন্য audience · মেয়াদ পেরোনো ·
 * একই উত্তর দুবার (replay) · অন্য কোম্পানির মানুষ · অন্য কোম্পানির ACS-এ পাঠানো উত্তর · মেটাডেটা · SAML বন্ধ থাকলে দরজা নেই।
 */
final class AnOfficeSignsInWithSamlTest extends TestCase
{
    use RefreshDatabase;
    use WorksInACompany;

    private const PASSWORD = 'Right-pass-2026';

    private const ENTITY = 'https://idp.univer.test/saml';

    private const SSO_URL = 'https://idp.univer.test/sso';

    private User $user;

    private Company $company;

    /** @var array{key: string, cert: string}|null */
    private static ?array $idp = null;

    /** @var array{key: string, cert: string}|null */
    private static ?array $stranger = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'email' => 'alamin@univer.test', 'login_id' => 'alamin', 'password' => self::PASSWORD, 'is_active' => true,
        ]);
        $this->company = $this->putInACompany($this->user);
        $this->samlApp($this->company, self::idp()['cert']);

        auth()->logout();
    }

    // ── IdP ──────────────────────────────────────────────────────────

    /** @return array{key: string, cert: string} */
    private static function idp(): array
    {
        return self::$idp ??= self::keyPair('ABOS test IdP');
    }

    /** @return array{key: string, cert: string} */
    private static function strangerIdp(): array
    {
        return self::$stranger ??= self::keyPair('Someone else');
    }

    /** @return array{key: string, cert: string} */
    private static function keyPair(string $name): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => $name], $key, ['digest_alg' => 'sha256']);
        $x509 = openssl_csr_sign($csr, null, $key, 2, ['digest_alg' => 'sha256']);
        openssl_x509_export($x509, $cert);
        openssl_pkey_export($key, $pem);

        return ['key' => (string) $pem, 'cert' => (string) $cert];
    }

    private function samlApp(Company $company, string $cert): SsoApp
    {
        return SsoApp::query()->create([
            'company_id' => $company->id, 'provider' => SsoApp::OIDC, 'protocol' => SsoApp::PROTOCOL_SAML,
            'client_id' => null, 'client_secret' => null, 'issuer' => self::ENTITY, 'saml_sso_url' => self::SSO_URL,
            'saml_cert' => $cert, 'saml_email_attr' => 'email', 'domain' => 'univer.test', 'enabled' => true,
        ]);
    }

    /** @return array{state: string, request: string} */
    private function trip(): array
    {
        $response = $this->post(route('login.sso'), ['provider' => SsoApp::OIDC, 'identifier' => 'alamin@univer.test']);
        $url = (string) $response->headers->get('Location');

        $this->assertStringStartsWith(self::SSO_URL.'?', $url, 'বোতাম IdP-র SSO ঠিকানায় পাঠায় (HTTP-Redirect)');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{48}$/', (string) ($q['RelayState'] ?? ''), 'RelayState = state');

        $xml = (string) gzinflate((string) base64_decode((string) $q['SAMLRequest'], true));
        $this->assertSame(1, preg_match('/ID="([^"]+)"/', $xml, $id), 'AuthnRequest-এর ID');
        $this->assertStringContainsString('AssertionConsumerServiceURL="'.route('login.saml.acs', $this->company->public_id).'"', $xml);

        return ['state' => (string) $q['RelayState'], 'request' => $id[1]];
    }

    /**
     * IdP-র উত্তর — `$o` দিয়ে যেকোনো অংশ বদলানো যায়: subject, audience, not_before, not_on_or_after, assertion_id, sign, key, cert, company, sha1 (পুরনো SHA-1 সই), destination (false = ঘরটাই নেই).
     *
     * @param  array<string, mixed>  $o
     */
    private function answer(string $inResponseTo, array $o = []): string
    {
        $company = $o['company'] ?? $this->company;
        $acs = route('login.saml.acs', $company->public_id);
        $audience = $o['audience'] ?? SamlSignOn::entityId($company->public_id);
        $at = fn (int $t): string => gmdate('Y-m-d\TH:i:s\Z', $t);
        $now = time();
        $issued = $at($o['issued'] ?? $now);
        $notBefore = $at($o['not_before'] ?? $now - 60);
        $until = $at($o['not_on_or_after'] ?? $now + 300);
        $aid = (string) ($o['assertion_id'] ?? '_a'.bin2hex(random_bytes(16)));
        $subject = htmlspecialchars((string) ($o['subject'] ?? 'alamin-777'), ENT_XML1);

        $assertion = '<saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" xmlns:xs="http://www.w3.org/2001/XMLSchema" '
            .'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" ID="'.$aid.'" Version="2.0" IssueInstant="'.$issued.'">'
            .'<saml:Issuer>'.self::ENTITY.'</saml:Issuer>'
            .'<saml:Subject><saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent">'.$subject.'</saml:NameID>'
            .'<saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer">'
            .'<saml:SubjectConfirmationData NotOnOrAfter="'.$until.'" Recipient="'.$acs.'" InResponseTo="'.$inResponseTo.'"/>'
            .'</saml:SubjectConfirmation></saml:Subject>'
            .'<saml:Conditions NotBefore="'.$notBefore.'" NotOnOrAfter="'.$until.'"><saml:AudienceRestriction><saml:Audience>'.$audience.'</saml:Audience>'
            .'</saml:AudienceRestriction></saml:Conditions>'
            .'<saml:AuthnStatement AuthnInstant="'.$issued.'" SessionIndex="_s1"><saml:AuthnContext>'
            .'<saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:Password</saml:AuthnContextClassRef></saml:AuthnContext></saml:AuthnStatement>'
            .'<saml:AttributeStatement><saml:Attribute Name="email" NameFormat="urn:oasis:names:tc:SAML:2.0:attrname-format:basic">'
            .'<saml:AttributeValue xsi:type="xs:string">alamin@univer.test</saml:AttributeValue></saml:Attribute></saml:AttributeStatement>'
            .'</saml:Assertion>';

        if (($o['sign'] ?? true) === true) {
            $pair = $o['pair'] ?? self::idp();
            // ⓘ Utils::addSign সই বসায় প্রথম ঘরের আগে (Issuer-এর আগে) — Assertion-এ XSD চায় Issuer, তারপর Signature
            //   (Mac, ১০ ডিসেম্বর ২০২৬: "Not match the saml-schema-protocol-2.0.xsd")। তাই আসল IdP-র মতো সই হাতে, Issuer-এর পরে।
            $dom = new \DOMDocument();
            $dom->loadXML($assertion);
            $root = $dom->documentElement;
            $dsig = new XMLSecurityDSig();
            $dsig->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
            $old = ($o['sha1'] ?? false) === true;
            $dsig->addReferenceList([$root], $old ? XMLSecurityDSig::SHA1 : XMLSecurityDSig::SHA256,
                ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', XMLSecurityDSig::EXC_C14N], ['id_name' => 'ID', 'overwrite' => false]);
            $key = new XMLSecurityKey($old ? XMLSecurityKey::RSA_SHA1 : XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
            $key->loadKey($pair['key'], false);
            $dsig->sign($key);
            $dsig->add509Cert($pair['cert'], true);
            $issuer = $root->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'Issuer')->item(0);
            $dsig->insertSignature($root, $issuer?->nextSibling);
            $assertion = (string) $dom->saveXML($root);
        }

        $response = '<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" '
            .'ID="_r'.bin2hex(random_bytes(16)).'" Version="2.0" IssueInstant="'.$issued.'"'
            .(($o['destination'] ?? true) === false ? '' : ' Destination="'.$acs.'"').' InResponseTo="'.$inResponseTo.'">'
            .'<saml:Issuer>'.self::ENTITY.'</saml:Issuer>'
            .'<samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>'
            .$assertion.'</samlp:Response>';

        return base64_encode($response);
    }

    /** IdP ব্রাউজারকে ACS-এ POST করায়, তারপর ব্রাউজার নিজের সেশনসহ ফেরার পাতায় (GET) */
    private function acs(string $saml, string $state, ?Company $company = null): TestResponse
    {
        $posted = $this->post(route('login.saml.acs', ($company ?? $this->company)->public_id), ['SAMLResponse' => $saml, 'RelayState' => $state]);
        $posted->assertStatus(303);
        $back = (string) $posted->headers->get('Location');
        $this->assertStringStartsWith(route('login.sso.back'), $back);

        return $this->get($back);
    }

    private function linkAs(User $user, Company $company, string $subject = 'alamin-777'): UserSsoLink
    {
        return UserSsoLink::query()->create([
            'company_id' => $company->id, 'user_id' => $user->id, 'provider' => SsoApp::OIDC, 'issuer' => self::ENTITY, 'subject' => $subject,
        ]);
    }

    private function refusedWith(TestResponse $response, string $key, string $name = 'oidc'): void
    {
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['sso' => __('auth.sso.'.$key, ['provider' => __('auth.sso.name.'.$name)])]);
        $this->assertGuest();
    }

    // ── ঢোকা ─────────────────────────────────────────────────────────

    public function test_a_signed_answer_for_a_linked_person_lets_them_in_once(): void
    {
        $this->linkAs($this->user, $this->company);
        $trip = $this->trip();

        $this->acs($this->answer($trip['request']), $trip['state'])->assertOk()
            ->assertSee(__('auth.card.welcome', ['name' => $this->user->name]))
            ->assertSee('alamin@univer.test');
        $this->assertAuthenticatedAs($this->user);

        // ⓘ state মিলেই মোছা, টিকিট একবারই, খাতায় অফিসের SSO-র নামে; assertion-এর ID মনে রাখা
        $this->assertSame(0, DB::table('sso_states')->where('company_id', $this->company->id)->count());
        $this->assertSame(1, DB::table('sso_tickets')->where('company_id', $this->company->id)->whereNotNull('used_at')->count());
        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'identifier' => 'oidc:alamin', 'succeeded' => true]);
        $this->assertSame(1, DB::table('saml_assertions')->where('company_id', $this->company->id)->count());
    }

    public function test_the_metadata_names_this_companys_own_entity_and_acs(): void
    {
        $xml = (string) $this->get(route('login.saml.metadata', $this->company->public_id))
            ->assertOk()->assertHeader('Content-Type', 'application/samlmetadata+xml; charset=utf-8')->getContent();

        $this->assertStringContainsString('entityID="'.SamlSignOn::entityId($this->company->public_id).'"', $xml);
        $this->assertStringContainsString('Location="'.route('login.saml.acs', $this->company->public_id).'"', $xml);
        $this->assertStringContainsString('WantAssertionsSigned="true"', $xml);
    }

    // ── ⛔ যা ফেরে ───────────────────────────────────────────────────

    public function test_an_unsigned_answer_is_refused(): void
    {
        $this->linkAs($this->user, $this->company);
        $trip = $this->trip();

        $this->refusedWith($this->acs($this->answer($trip['request'], ['sign' => false]), $trip['state']), 'refused');
        $this->assertDatabaseHas('login_history', ['user_id' => null, 'succeeded' => false, 'reason' => LoginAttempt::SSO_REFUSED]);
        $this->assertSame(0, DB::table('sso_tickets')->count());
    }

    public function test_an_answer_signed_by_another_key_is_refused(): void
    {
        $this->linkAs($this->user, $this->company);
        $trip = $this->trip();

        $this->refusedWith($this->acs($this->answer($trip['request'], ['pair' => self::strangerIdp()]), $trip['state']), 'refused');
    }

    /**
     * ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬: php-saml SHA-1 সই এখনো মেনে নেয় (বন্ধের কোনো সুইচ নেই) — SHA-1 ভাঙা হ্যাশ
     *    (NIST ২০৩০-এর আগে বাদ, SAML-এর নিরাপত্তা নির্দেশিকাও SHA-256 চায়); তাই সই বা ডাইজেস্ট SHA-1 হলে আমরাই ফেরাই।
     */
    public function test_an_answer_signed_with_old_sha1_is_refused(): void
    {
        $this->linkAs($this->user, $this->company);
        $trip = $this->trip();

        $this->refusedWith($this->acs($this->answer($trip['request'], ['sha1' => true]), $trip['state']), 'refused');
        $this->assertSame(0, DB::table('sso_tickets')->count());
    }

    /** ⛔ একই নিরীক্ষা — Destination ছাড়া উত্তর কোন ঠিকানার জন্য তা বলে না; লাইব্রেরি নিজে থেকে তা মানত (requireDestination বন্ধ ছিল) */
    public function test_an_answer_without_a_destination_is_refused(): void
    {
        $this->linkAs($this->user, $this->company);
        $trip = $this->trip();

        $this->refusedWith($this->acs($this->answer($trip['request'], ['destination' => false]), $trip['state']), 'refused');
    }

    public function test_an_answer_for_another_audience_is_refused(): void
    {
        $this->linkAs($this->user, $this->company);
        $trip = $this->trip();

        $this->refusedWith($this->acs($this->answer($trip['request'], ['audience' => 'https://another-app.example/sp']), $trip['state']), 'refused');
    }

    public function test_an_expired_answer_is_refused(): void
    {
        $this->linkAs($this->user, $this->company);
        $trip = $this->trip();
        $past = time() - 3600;

        $this->refusedWith($this->acs($this->answer($trip['request'], [
            'issued' => $past - 60, 'not_before' => $past - 60, 'not_on_or_after' => $past,
        ]), $trip['state']), 'refused');
    }

    public function test_an_answer_to_a_request_we_never_sent_is_refused(): void
    {
        $this->linkAs($this->user, $this->company);
        $trip = $this->trip();

        $this->refusedWith($this->acs($this->answer('_not-our-request'), $trip['state']), 'refused');
    }

    public function test_the_same_answer_twice_is_refused_the_second_time(): void
    {
        $this->linkAs($this->user, $this->company);
        $trip = $this->trip();
        $saml = $this->answer($trip['request'], ['assertion_id' => '_assertion-once']);

        $this->acs($saml, $trip['state'])->assertOk();
        $this->assertAuthenticatedAs($this->user);

        // ⛔ একই উত্তর, একই RelayState — যাত্রা শেষ (এই ব্রাউজারের যাত্রাও শেষ, তাই বার্তায় সাধারণ "SSO")
        auth()->logout();
        $this->refusedWith($this->acs($saml, $trip['state']), 'expired', 'any');

        // ⛔ আর assertion-এর ID নিজেই একবারের — একই অনুরোধের নামে দ্বিতীয়বার যাচাইও মানা হয় না
        $app = SsoApp::query()->where('company_id', $this->company->id)->firstOrFail();
        $verify = app(SamlSignOn::class);
        $again = $this->answer('_request-x', ['assertion_id' => '_assertion-twice']);
        $this->assertNotNull($verify->verify($app, $this->company->public_id, $again, '_request-x'));
        $this->assertNull($verify->verify($app, $this->company->public_id, $again, '_request-x'), '⛔ replay — একই assertion দ্বিতীয়বার');
    }

    public function test_a_person_linked_only_in_another_company_does_not_get_in(): void
    {
        // ⓘ একই IdP-র একই NameID — কিন্তু জোড়াটা অন্য কোম্পানিতে, অন্য মানুষের
        $other = User::factory()->create(['email' => 'rahim@other.test', 'login_id' => 'rahim', 'password' => self::PASSWORD, 'is_active' => true]);
        $otherCompany = $this->putInACompany($other, 'LGN2');
        auth()->logout();
        $this->linkAs($other, $otherCompany);

        $trip = $this->trip();

        $this->refusedWith($this->acs($this->answer($trip['request']), $trip['state']), 'not_linked');
        $this->assertDatabaseHas('login_history', ['user_id' => null, 'succeeded' => false, 'reason' => LoginAttempt::SSO_NOT_LINKED]);
    }

    public function test_an_answer_sent_to_another_companys_acs_is_refused(): void
    {
        $other = User::factory()->create(['email' => 'rahim@other.test', 'login_id' => 'rahim', 'password' => self::PASSWORD, 'is_active' => true]);
        $otherCompany = $this->putInACompany($other, 'LGN2');
        $this->samlApp($otherCompany, self::strangerIdp()['cert']);
        auth()->logout();
        $this->linkAs($this->user, $this->company);

        $trip = $this->trip();

        // ⛔ উত্তরটা এই কোম্পানির জন্য সই করা — অন্য কোম্পানির ACS-এ সেটা নিজের state পায় না, সনদও তার নয়
        $this->refusedWith($this->acs($this->answer($trip['request']), $trip['state'], $otherCompany), 'refused');
        $this->assertGuest();
    }

    public function test_the_administrator_gets_a_message_not_an_error_page_for_a_wrong_certificate(): void
    {
        SsoApp::query()->delete();
        $this->actingAs($this->user);
        $this->user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('system_admin.settings.manage'));
        $form = ['protocol' => SsoApp::PROTOCOL_SAML, 'saml_entity' => self::ENTITY, 'saml_sso_url' => self::SSO_URL, 'saml_email_attr' => 'email'];

        // ⛔ ভুল সনদে openssl সতর্ক করে — ঘরের পাশে বার্তা, পাতা 500 নয় (Mac-এর ছবি তোলা, ১০ ডিসেম্বর ২০২৬)
        $this->from(route('system_admin.login-ways'))
            ->put(route('system_admin.login-ways.sso', SsoApp::OIDC), [SsoApp::OIDC => $form + ['saml_cert' => 'not a certificate']])
            ->assertRedirect(route('system_admin.login-ways'))->assertSessionHasErrors(SsoApp::OIDC.'.saml_cert');
        $this->assertSame(0, SsoApp::query()->count(), 'ভুল সনদে কিছু বসে না');

        $this->put(route('system_admin.login-ways.sso', SsoApp::OIDC), [SsoApp::OIDC => $form + ['saml_cert' => self::idp()['cert']]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, SsoApp::query()->where('protocol', SsoApp::PROTOCOL_SAML)->count(), 'ঠিক সনদে বসে');
    }

    public function test_the_doors_are_shut_when_the_company_has_no_saml(): void
    {
        SsoApp::query()->where('company_id', $this->company->id)->update(['protocol' => SsoApp::PROTOCOL_OIDC]);

        $this->get(route('login.saml.metadata', $this->company->public_id))->assertNotFound();
        $this->post(route('login.saml.acs', $this->company->public_id), ['SAMLResponse' => 'x', 'RelayState' => str_repeat('a', 48)])->assertNotFound();
    }
}
