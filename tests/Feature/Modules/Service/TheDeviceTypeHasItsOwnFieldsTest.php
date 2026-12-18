<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobFields;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৭ — যন্ত্রের ধরন ধরে জমার ফর্মের নিজস্ব ঘর, ABOS-এর এক ঘরের ইঞ্জিনে ('svc_job:{ধরন}'):
 *    ঘর বানানো সেটিংয়ে; জমায় কেবল বাছা ধরনের ঘর নেওয়া হয়; দরকারি ঘর খালি বা ভুল বাছাই হলে জমাই হয় না (জব-নম্বরও না);
 *    কাজের পাতা আর স্লিপে দেখায়; অবসরের ঘর নতুন জমায় নেই, পুরনো কাজের লেখা থাকে।
 */
final class TheDeviceTypeHasItsOwnFieldsTest extends TestCase
{
    use RefreshDatabase;

    private const JOB = ['customer_name' => 'Rahim', 'customer_phone' => '01711000967', 'brand' => 'Dell', 'model' => 'Latitude',
        'problem' => 'No power', 'terms_accepted' => '1', 'data_backup' => 'backed_up'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.sms.on_progress', false);
    }

    public function test_fields_are_made_per_device_type_on_the_settings_page(): void
    {
        $this->get(route('service.fields'))->assertOk();
        $this->addField('laptop', 'charger_watt', 'Charger watt', 'number', required: true);
        $this->addField('laptop', 'os', 'Operating system', 'select', options: 'Windows, Linux, macOS');
        $this->addField('phone', 'screen_lock', 'Screen lock', 'text');

        $this->assertSame(['charger_watt', 'os'], CustomField::query()->where('entity', 'svc_job:laptop')->orderBy('sort')->pluck('key')->all());
        $this->assertSame(1, CustomField::query()->where('entity', 'svc_job:phone')->count());

        // ⛔ একই ধরনে একই চাবি দুবার নয়; বাছাইয়ে অন্তত দুটো বিকল্প; অচেনা ধরন নয়
        $this->post(route('service.fields.store'), ['device_type' => 'laptop', 'key' => 'os', 'label_en' => 'Again', 'type' => 'text'])->assertSessionHasErrors('key');
        $this->post(route('service.fields.store'), ['device_type' => 'laptop', 'key' => 'ram', 'label_en' => 'RAM', 'type' => 'select', 'options' => 'Only one'])
            ->assertSessionHasErrors('options');
        $this->post(route('service.fields.store'), ['device_type' => 'drone', 'key' => 'x', 'label_en' => 'X', 'type' => 'text'])->assertSessionHasErrors('device_type');

        $this->get(route('service.fields'))->assertOk()->assertSee('Charger watt')->assertSee('Screen lock');
        $this->get(route('service.job.create'))->assertOk()->assertSee('data-job-custom-fields', false)->assertSee('custom[laptop][charger_watt]', false);
    }

    public function test_a_required_field_left_empty_stops_the_drop_off_and_a_filled_one_shows_on_the_job(): void
    {
        $this->addField('laptop', 'charger_watt', 'Charger watt', 'number', required: true);
        $this->addField('laptop', 'os', 'Operating system', 'select', options: 'Windows, Linux');
        $this->addField('laptop', 'bag', 'Came with a bag', 'boolean');
        $this->addField('phone', 'screen_lock', 'Screen lock', 'text', required: true);
        $before = JobCard::query()->count();

        // ⛔ দরকারি ঘর খালি — জমা হয় না, কাজের নম্বরও খরচ হয় না
        $this->post(route('service.job.store'), [...self::JOB, 'device_type' => 'laptop', 'custom' => ['laptop' => ['charger_watt' => '']]])
            ->assertSessionHasErrors('custom.laptop.charger_watt');
        // ⛔ বাছাইয়ের বাইরের লেখা, বা সংখ্যার ঘরে লেখা
        $this->post(route('service.job.store'), [...self::JOB, 'device_type' => 'laptop', 'custom' => ['laptop' => ['charger_watt' => '65', 'os' => 'DOS']]])
            ->assertSessionHasErrors('custom.laptop.os');
        $this->post(route('service.job.store'), [...self::JOB, 'device_type' => 'laptop', 'custom' => ['laptop' => ['charger_watt' => 'sixty']]])
            ->assertSessionHasErrors('custom.laptop.charger_watt');
        $this->assertSame($before, JobCard::query()->count());

        // ⓘ অন্য ধরনের দরকারি ঘর (ফোনের) ল্যাপটপের জমায় লাগে না — কেবল বাছা ধরনেরটা
        $this->post(route('service.job.store'), [...self::JOB, 'device_type' => 'laptop',
            'custom' => ['laptop' => ['charger_watt' => '65', 'os' => 'Linux', 'bag' => '1'], 'phone' => ['screen_lock' => '']]])->assertSessionHasNoErrors();
        $job = JobCard::query()->latest('id')->firstOrFail();
        $this->assertSame('svc_job:laptop', $job->customFieldEntity());
        $this->assertSame(3, CustomFieldValue::query()->where('entity', 'svc_job:laptop')->where('entity_id', $job->id)->count());
        $this->assertSame(0, CustomFieldValue::query()->where('entity', 'svc_job:phone')->count(), '⛔ না-বাছা ধরনের ঘর লেখা হলো।');

        $shown = app(JobFields::class)->shown($job);
        $this->assertSame(['Charger watt', 'Operating system', 'Came with a bag'], array_column($shown, 'label'));
        $this->assertSame('65', $shown[0]['value']);

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('Charger watt')->assertSee('Linux');
        $this->get(route('service.job.slip', ['job' => $job->id]))->assertOk();
    }

    public function test_a_retired_field_leaves_new_drop_offs_but_keeps_what_older_jobs_hold(): void
    {
        $this->addField('laptop', 'charger_watt', 'Charger watt', 'number', required: true);
        $this->post(route('service.job.store'), [...self::JOB, 'device_type' => 'laptop', 'custom' => ['laptop' => ['charger_watt' => '90']]])->assertSessionHasNoErrors();
        $old = JobCard::query()->latest('id')->firstOrFail();

        $field = CustomField::query()->where('entity', 'svc_job:laptop')->sole();
        $this->post(route('service.fields.toggle', ['type' => 'laptop', 'field' => $field->id]))->assertSessionHasNoErrors();
        $this->assertFalse($field->fresh()->is_active);

        // ⓘ অবসরের দরকারি ঘর আর আটকায় না; পুরনো কাজের লেখা থাকে
        $this->post(route('service.job.store'), [...self::JOB, 'customer_phone' => '01711000968', 'device_type' => 'laptop'])->assertSessionHasNoErrors();
        $this->assertSame([['label' => 'Charger watt', 'value' => '90']], app(JobFields::class)->shown($old));

        // ⛔ অন্য ধরনের ঠিকানায় এই ঘর পাওয়া যায় না
        $this->post(route('service.fields.toggle', ['type' => 'phone', 'field' => $field->id]))->assertNotFound();
    }

    private function addField(string $type, string $key, string $label, string $kind, bool $required = false, string $options = ''): void
    {
        $this->post(route('service.fields.store'), ['device_type' => $type, 'key' => $key, 'label_en' => $label, 'type' => $kind,
            'options' => $options, 'is_required' => $required ? '1' : '0'])->assertSessionHasNoErrors();
    }
}
