<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Attachment\AttachmentException;
use App\Core\Engines\Image\ImageEngine;
use App\Core\Platform\Billing\PlatformBilling;
use App\Core\Platform\Models\CompanyStorage;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\PlatformRole;
use App\Core\Platform\StorageUsage;
use App\Core\Services\CompanyProvisioner;
use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ স্টোরেজ — মালিক, ২০ ডিসেম্বর ২০২৬: প্রতিটা ছবি ছোট (১২০০px, WebP), কোম্পানি ধরে ব্যবহার, প্ল্যানের সীমা।
 *
 * ⛔ পাহারা: তোলা ছবি ১২০০-এর বেশি নয় আর WebP, EXIF ছাড়া; সীমা ভরলে নতুন ফাইল বাংলায় থামে আর ডিস্কে কিছু থাকে না;
 *   ৮০%-এ মালিকের কাছে খবর একবারই; ডিস্ক থেকে আবার গোনা কেবল নিজের কোম্পানির ফাইল; প্ল্যানের বেশি GB বিলে ওঠে;
 *   প্ল্যাটফর্ম বন্ধ হলে সীমা নেই; কোম্পানির পাতায় "ব্যবহার / সীমা"।
 */
final class APlanKeepsItsStorageTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['abos.platform.enabled' => true]);
        Storage::fake('local');

        $this->company = app(CompanyProvisioner::class)->create(['code' => 'SHOP', 'name_en' => 'Corner Shop'],
            ['code' => 'SHOPHQ', 'name_en' => 'Main', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $this->company->forceFill(['platform_status' => 'trial', 'platform_plan_id' => PlatformPlan::query()->where('code', 'start')->value('id')])->save();

        $this->owner = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($this->company, $this->owner);

        CompanyContext::set($this->company->id);
        app()->setLocale('bn');
    }

    public function test_a_plan_up_to_three_thousand_a_month_starts_with_one_gb(): void
    {
        $this->assertSame(1024, (int) PlatformPlan::query()->where('code', 'start')->value('storage_mb'), '⛔ ৳১,৫০০-এর প্ল্যান ১ GB নয়');
        $this->assertSame(5120, (int) PlatformPlan::query()->where('code', 'small')->value('storage_mb'), '⛔ বড় প্ল্যানের জায়গা বদলে গেছে');
        $this->assertSame(['used' => 0, 'max' => 1024 * StorageUsage::MB], StorageUsage::for($this->company->fresh()));
    }

    public function test_a_phone_photo_is_kept_as_a_small_webp_without_its_exif(): void
    {
        $file = $this->photo(4000, 3000);
        $before = (int) filesize((string) $file->getRealPath());

        $kept = app(AttachmentEngine::class)->store($file, 'inventory', 'product', 1);
        $bytes = Storage::disk('local')->get($kept->stored_path);
        [$w, $h] = getimagesizefromstring($bytes);

        $this->assertTrue(ImageEngine::isWebp($bytes), '⛔ জমা ছবি WebP নয়');
        $this->assertSame(['webp', 'image/webp'], [$kept->extension, $kept->mime_type]);
        $this->assertStringEndsWith('.webp', $kept->stored_path);
        $this->assertLessThanOrEqual(ImageEngine::STORED_EDGE, max($w, $h), '⛔ লম্বা বাহু ১২০০-এর বেশি');
        $this->assertLessThan($before, strlen($bytes), '⛔ ছবি ছোট হয়নি');
        $this->assertStringNotContainsString('Exif', $bytes, '⛔ জমা ছবিতে EXIF রয়ে গেছে');
        $this->assertSame(strlen($bytes), StorageUsage::used($this->company->id), '⛔ কোম্পানির চলতি মোটে ছবির মাপ ওঠেনি');
    }

    public function test_a_pdf_is_kept_as_it_came(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
        $path = tempnam(sys_get_temp_dir(), 'pdf').'.pdf';
        file_put_contents($path, $pdf);

        $kept = app(AttachmentEngine::class)->store(new UploadedFile($path, 'bill.pdf', 'application/pdf', null, true), 'accounts', 'Voucher', 1);

        $this->assertSame($pdf, Storage::disk('local')->get($kept->stored_path), '⛔ PDF-এ হাত পড়েছে');
    }

    public function test_a_full_plan_refuses_the_next_file_in_bengali_and_keeps_nothing(): void
    {
        $this->company->forceFill(['storage_mb' => 1])->save();
        CompanyStorage::query()->create(['company_id' => $this->company->id, 'used_bytes' => StorageUsage::MB]);

        try {
            app(AttachmentEngine::class)->store($this->photo(200, 200), 'inventory', 'product', 1);
            $this->fail('⛔ ভরা প্ল্যানে নতুন ছবি উঠে গেল');
        } catch (AttachmentException $e) {
            $this->assertStringContainsString('ভরে গেছে', $e->getMessage());
            $this->assertStringContainsString('বিক্রি', $e->getMessage(), '⛔ বার্তায় বলা নেই যে বিক্রি চলবে');
        }

        $this->assertSame(0, Attachment::query()->withoutGlobalScopes()->count(), '⛔ থামা ফাইলের সারি বসেছে');
        $this->assertSame([], Storage::disk('local')->allFiles('attachments'), '⛔ থামা ফাইল ডিস্কে রয়ে গেছে');
        $this->assertSame(StorageUsage::MB, StorageUsage::used($this->company->id));
    }

    public function test_the_eighty_percent_notice_goes_to_the_owner_once(): void
    {
        $this->company->forceFill(['storage_mb' => 1])->save();
        CompanyStorage::query()->create(['company_id' => $this->company->id, 'used_bytes' => intdiv(StorageUsage::MB * 81, 100)]);

        $engine = app(AttachmentEngine::class);
        $engine->store($this->photo(60, 60), 'inventory', 'product', 1);
        $engine->store($this->photo(60, 60), 'inventory', 'product', 2);

        $notices = Notification::query()->withoutGlobalScopes()->where('type', 'storage.near_full')->get();
        $this->assertCount(1, $notices, '⛔ ৮০%-এর খবর একবারের বেশি, বা একবারও নয়');
        $this->assertSame($this->owner->id, (int) $notices->first()->user_id);
        $this->assertSame(1, PlatformEvent::query()->where('company_id', $this->company->id)->where('action', 'storage')->count(), '⛔ প্ল্যাটফর্মের খাতায় নেই');
        $this->assertNotNull(CompanyStorage::query()->where('company_id', $this->company->id)->value('warned_at'));
    }

    public function test_the_recount_reads_the_disk_for_this_company_only(): void
    {
        $other = app(CompanyProvisioner::class)->create(['code' => 'OTHR', 'name_en' => 'Other'],
            ['code' => 'OTHRHQ', 'name_en' => 'Main', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $disk = Storage::disk('local');
        $disk->put('attachments/'.$this->company->id.'/sales/2026/12/a.pdf', str_repeat('a', 1000));
        $disk->put('attachments/'.$this->company->id.'/inventory/2026/11/b.webp', str_repeat('b', 2500));
        $disk->put('attachments/'.$other->id.'/sales/2026/12/c.pdf', str_repeat('c', 9000));
        CompanyStorage::query()->create(['company_id' => $this->company->id, 'used_bytes' => 77, 'warned_at' => now()]);

        $this->artisan('abos:storage-recount', ['--company' => 'SHOP'])->assertSuccessful();

        $row = CompanyStorage::query()->where('company_id', $this->company->id)->firstOrFail();
        $this->assertSame(3500, $row->used_bytes, '⛔ ডিস্কের মাপ বসেনি, বা অন্য কোম্পানির ফাইল গোনা হয়েছে');
        $this->assertNotNull($row->counted_at);
        $this->assertNull($row->warned_at, '⛔ ৮০%-এর নিচে নেমেও খবরের দাগ রয়ে গেছে');
    }

    public function test_storage_above_the_plan_is_billed_per_started_gb(): void
    {
        $plan = PlatformPlan::query()->where('code', 'start')->firstOrFail();
        $plan->forceFill(['extra_storage_gb_price' => '150.00'])->save();
        $this->company->forceFill(['platform_status' => 'active', 'storage_mb' => 4096])->save();
        CompanyStorage::query()->create(['company_id' => $this->company->id, 'used_bytes' => 2 * StorageUsage::GB + 1]);

        $bill = app(PlatformBilling::class)->preview($this->company->fresh(), Carbon::parse('2027-01-01'));
        $line = collect($bill['lines'])->firstWhere('label', __('platform.bill.extra_storage', ['n' => 2]));

        $this->assertNotNull($line, '⛔ বাড়তি স্টোরেজের সারি বিলে নেই');
        $this->assertSame([2, '150.00', '300.00'], [$line['qty'], $line['rate'], $line['amount']]);
    }

    public function test_with_the_platform_off_there_is_no_limit(): void
    {
        config(['abos.platform.enabled' => false]);
        $this->company->forceFill(['storage_mb' => 1])->save();
        CompanyStorage::query()->create(['company_id' => $this->company->id, 'used_bytes' => 5 * StorageUsage::MB]);

        $this->assertNull(StorageUsage::for($this->company->fresh())['max']);
        app(AttachmentEngine::class)->store($this->photo(100, 100), 'inventory', 'product', 1);
        $this->assertSame(1, Attachment::query()->withoutGlobalScopes()->count());
    }

    public function test_the_company_page_shows_used_over_limit_and_takes_its_own_limit(): void
    {
        $vendor = app(CompanyProvisioner::class)->create(['code' => 'MGO', 'name_en' => 'Managio'],
            ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $admin = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($vendor, $admin);
        $admin->forceFill(['current_company_id' => $vendor->id, 'platform_role' => PlatformRole::ADMIN])->save();
        $vendor->forceFill(['platform_status' => 'vendor'])->save();
        CompanyStorage::query()->create(['company_id' => $this->company->id, 'used_bytes' => 320 * StorageUsage::MB]);

        $this->actingAs($admin)->get(route('platform.company.show', $this->company))->assertOk()
            ->assertSee('data-platform-storage', false)->assertSee('320 MB / 1 GB');

        $this->actingAs($admin)->put(route('platform.company.limits', $this->company), ['max_users' => '', 'max_branches' => '', 'storage_mb' => 2048])
            ->assertSessionHasNoErrors();
        $this->assertSame(2048, (int) $this->company->fresh()->storage_mb);
        $this->assertSame(2 * StorageUsage::GB, StorageUsage::for($this->company->fresh())['max']);

        // ⓘ পুরনো ফর্ম স্টোরেজের ঘর পাঠায় না — তখন যেমন ছিল থাকে
        $this->actingAs($admin)->put(route('platform.company.limits', $this->company), ['max_users' => 6, 'max_branches' => ''])->assertSessionHasNoErrors();
        $this->assertSame(2048, (int) $this->company->fresh()->storage_mb);
    }

    public function test_the_size_reads_like_people_write_it(): void
    {
        $this->assertSame('320 MB', StorageUsage::human(320 * StorageUsage::MB));
        $this->assertSame('1 GB', StorageUsage::human(StorageUsage::GB));
        $this->assertSame('2.5 GB', StorageUsage::human(intdiv(5 * StorageUsage::GB, 2)));
    }

    private function photo(int $w, int $h): UploadedFile
    {
        $image = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y += 7) {
            imageline($image, 0, $y, $w, $h - $y, (int) imagecolorallocate($image, ($y * 3) % 255, ($y * 7) % 255, ($y * 11) % 255));
        }
        $path = tempnam(sys_get_temp_dir(), 'stor').'.jpg';
        imagejpeg($image, $path, 95);

        return new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);
    }
}
