<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Consent\ConsentEngine;
use App\Core\Engines\Consent\ConsentRefused;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\Models\ConsentForm;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ বিউটি — সম্মতি ইঞ্জিন (নমুনা ট্যাব ৮; abos-64-এর ভাগ)।
 *
 * দাবি:
 * - প্রশ্ন বদলালে সংস্করণ বাড়ে, নাম বদলালে নয়; খোলা সম্মতি নিজের সংস্করণের প্রশ্ন রাখে; ফোন থাকলে SMS-এ লিংক।
 * - ফোনের পাতায় পূরণ: বাধ্যতামূলক উত্তর আর সই না থাকলে থামে; একবার সই হলে আর নয়।
 * - উত্তর আর সই ডেটাবেসে এনক্রিপ্ট করা (খোলা লেখা নেই); দেখা কেবল চাবিধারীর, আর প্রতিটা দেখা অডিটে।
 * - "শুরুর আগে ফর্ম বাধ্যতামূলক": সই না হওয়া ফর্মের id ফেরে।
 */
final class AConsentIsSignedBeforeTheServiceTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,';

    private int $branch;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function signature(): string
    {
        // ⓘ ২০০ বাইটের বেশি আসল PNG — এলোমেলো দাগ, যাতে চাপে ছোট না হয়
        $img = imagecreatetruecolor(200, 60);
        for ($i = 0; $i < 400; $i++) {
            imagesetpixel($img, random_int(0, 199), random_int(0, 59), imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        ob_start();
        imagepng($img);

        return self::PNG.base64_encode((string) ob_get_clean());
    }

    public function test_versions_rise_only_when_the_questions_change(): void
    {
        $engine = app(ConsentEngine::class);
        $id = $engine->saveForm(null, 'Hair colour', "Allergy to dye before? *\nPatch test in 48 hours? *\nPregnant?", true);
        $this->assertSame(1, ConsentForm::query()->findOrFail($id)->version);

        $engine->saveForm($id, 'Hair colour (new)', "Allergy to dye before? *\nPatch test in 48 hours? *\nPregnant?", true);
        $this->assertSame(1, ConsentForm::query()->findOrFail($id)->version, 'নাম বদলালে সংস্করণ একই');

        $engine->saveForm($id, 'Hair colour', "Allergy to dye before? *\nPatch test in 48 hours? *", true);
        $form = ConsentForm::query()->findOrFail($id);
        $this->assertSame(2, $form->version);
        $this->assertSame([true, true], array_column($form->questions, 'required'));
    }

    public function test_the_client_signs_on_the_phone_and_the_answers_stay_secret(): void
    {
        $engine = app(ConsentEngine::class);
        $form = $engine->saveForm(null, 'Hair colour', "Allergy to dye before? *\nPregnant?", true);
        $id = $engine->open($form, ['branch_id' => $this->branch, 'phone' => '01711-222333', 'signer_name' => 'Dipa']);
        $consent = Consent::query()->findOrFail($id);
        $this->assertDatabaseHas('sms_outbox', ['phone' => '01711222333', 'source' => 'beauty.consent', 'source_id' => $id]);

        $url = route('beauty.consent.fill', ['company' => strtolower($this->company->code), 'token' => $consent->token]);
        auth()->logout();
        $this->get($url)->assertOk()->assertSee('Allergy to dye before?');
        $this->post($url, ['signer_name' => 'Dipa', 'signature' => $this->signature()])->assertSessionHasErrors('answers.q1');
        $this->post($url, ['signer_name' => 'Dipa', 'answers' => ['q1' => 'no'], 'signature' => 'x'])->assertSessionHasErrors('signature');
        $this->post($url, ['signer_name' => 'Dipa', 'answers' => ['q1' => 'no', 'q2' => 'no'], 'signature' => $this->signature(), 'photo_consent' => 1])
            ->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('data-consent-done', false);
        $this->post($url, ['signer_name' => 'Dipa', 'answers' => ['q1' => 'yes'], 'signature' => $this->signature()])->assertSessionHasErrors('signature');

        $raw = DB::table('bw_consents')->where('id', $id)->first();
        $this->assertStringNotContainsString('"q1"', (string) $raw->answers, 'উত্তর খোলা লেখায় নেই');
        $this->assertSame(['q1' => 'no', 'q2' => 'no'], $consent->fresh()->answers);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('beauty.consent.show', $id))->assertOk()->assertSee('data-consent-answers', false);
        $this->assertDatabaseHas('audit_trails', ['auditable_id' => $id, 'action' => 'viewed']);
    }

    public function test_an_unsigned_required_form_blocks_the_start(): void
    {
        $engine = app(ConsentEngine::class);
        $a = $engine->saveForm(null, 'Colour', 'Allergy? *', false);
        $b = $engine->saveForm(null, 'Laser', 'On medication? *', false);
        $this->assertSame([], $engine->missingBeforeStart(99, []));
        $this->assertSame([$a, $b], $engine->missingBeforeStart(99, [$a, $b]));

        $this->expectException(ConsentRefused::class);
        $engine->open($engine->saveForm($b, 'Laser', 'On medication? *', false, false), ['branch_id' => $this->branch]);
    }
}
