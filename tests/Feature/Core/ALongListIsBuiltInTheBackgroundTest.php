<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\ExportDesk;
use App\Core\Support\CompanyContext;
use App\Jobs\BuildExportFile;
use App\Models\Company;
use App\Models\ExportFile;
use App\Models\ExportLog;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ বড় তালিকার ফাইল পেছনে তৈরি হয় — ৩০ ডিসেম্বর ২০২৬ ([[ExportDesk]])।
 *
 * ⛔ আগে ব্রাউজারের অনুরোধের ভিতরেই গোটা ফাইল: মিনিট ধরে চাকা ঘুরত, আর ২০০ পাতার পরে কাটা।
 * ⓘ তালিকাটা বানানো (প্রতি পাতায় এক সারি), কিন্তু দরজা আসল: চাবি, কোম্পানি, শাখা, টেবিল — সব অ্যাপের নিজের পথে।
 */
final class ALongListIsBuiltInTheBackgroundTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    /** তালিকার মোট সারি — মাঝপথে বদলানো যায় */
    public static int $total = 45;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->owner->forceFill(['current_company_id' => $company->id, 'current_branch_id' => $company->defaultBranch()?->id])->save();
        $this->actingAs($this->owner);

        self::$total = 45;
        Storage::fake('local');
        Queue::fake([BuildExportFile::class]);
        // ⓘ পরীক্ষার কিউ `sync` — তখন পেছনে চালানোর কেউ নেই, আর ফাইল আগের পথেই
        config(['queue.default' => 'database']);

        View::addNamespace('longlist', base_path('tests/Fixtures/views'));
        Route::middleware(['web', 'auth'])->get('/long-list', function () {
            $page = max(1, (int) request()->query('page', '1'));

            return view('longlist::long-list', ['rows' => new LengthAwarePaginator(
                [['no' => 'row-'.$page.'-', 'amount' => '1,250.00', 'branch' => (string) CompanyContext::branchId()]], self::$total, 1, $page,
            )]);
        })->name('test.long_list');
    }

    public function test_the_screen_answers_at_once_and_the_whole_list_arrives_as_a_file(): void
    {
        $this->get('/long-list?export=csv')->assertRedirect(route('me.exports'))->assertSessionHas('saved');

        $file = ExportFile::query()->sole();
        Queue::assertPushed(BuildExportFile::class, 1);
        $this->assertSame(ExportFile::WAITING, $file->status);
        $this->assertSame(0, ExportLog::query()->count(), '⛔ ফাইল হওয়ার আগেই খাতায় উঠল।');

        $this->build($file);

        $file->refresh();
        $this->assertSame(ExportFile::READY, $file->status, (string) $file->reason);
        $this->assertSame(45, $file->row_count);

        $csv = Storage::disk('local')->get((string) $file->file_path);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        foreach ([1, 20, 45] as $n) {
            $this->assertSame(1, substr_count($csv, 'row-'.$n.'-'), "⛔ সারি {$n} ফাইলে ঠিক একবার নেই।");
        }
        $this->assertSame(45, (int) ExportLog::query()->sole()->row_count);

        $note = Notification::query()->where('user_id', $this->owner->id)->where('type', 'export.ready')->sole();
        $this->assertStringContainsString('/me/exports', (string) $note->url);

        $this->get(route('me.exports'))->assertOk()->assertSee(route('me.exports.download', $file->public_id), false);
        $this->get(route('me.exports.download', $file->public_id))->assertOk()->assertDownload((string) $file->file_name);
    }

    public function test_an_excel_file_opens_and_keeps_numbers_as_numbers(): void
    {
        $this->get('/long-list?export=xlsx')->assertRedirect(route('me.exports'));
        $file = ExportFile::query()->sole();
        $this->build($file);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path((string) $file->refresh()->file_path)) === true, '⛔ Excel ফাইলটা খোলে না।');
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertNotFalse(simplexml_load_string($sheet), '⛔ পাতার XML ভাঙা।');
        $this->assertSame(46, substr_count($sheet, '<row '), '⛔ শিরোনাম আর ৪৫ সারি নয়।');
        $this->assertStringContainsString('<v>1250.00</v>', $sheet);
    }

    public function test_a_short_list_still_downloads_at_once(): void
    {
        self::$total = 3;

        $response = $this->get('/long-list?export=csv')->assertOk();
        $this->assertStringContainsString('row-3-', (string) $response->getContent());
        $this->assertSame(0, ExportFile::query()->count());
    }

    public function test_asking_twice_builds_one_file(): void
    {
        $this->get('/long-list?export=csv');
        $this->get('/long-list?export=csv');

        $this->assertSame(1, ExportFile::query()->count());
        Queue::assertPushed(BuildExportFile::class, 1);
    }

    /** ⛔ চাওয়ার পরে মানুষ অন্য শাখায় গেলেও ফাইলে চাওয়ার মুহূর্তের শাখা, আর মানুষটার নিজের বাছাই নড়ে না */
    public function test_the_file_shows_the_branch_of_the_moment_it_was_asked_for(): void
    {
        $asked = (string) $this->owner->current_branch_id;
        $this->get('/long-list?export=csv');
        $this->owner->forceFill(['current_branch_id' => null])->save();

        $file = ExportFile::query()->sole();
        $this->build($file);

        $this->assertStringContainsString('row-1-,"1,250.00",'.$asked, str_replace('1250.00', '"1,250.00"', Storage::disk('local')->get((string) $file->refresh()->file_path)));
        $this->assertNull($this->owner->fresh()->current_branch_id, '⛔ ফাইল বানাতে গিয়ে মানুষের শাখা বদলে গেছে।');
    }

    public function test_a_person_shut_out_meanwhile_gets_no_file(): void
    {
        $this->get('/long-list?export=csv');
        $this->owner->forceFill(['is_active' => false])->save();

        $file = ExportFile::query()->sole();
        $this->build($file);

        $this->assertSame(ExportFile::FAILED, $file->refresh()->status);
        $this->assertSame('closed', $file->reason);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** ⚠️ মাঝপথে সারি বসলে পাতা সরে যায় — গোড়া থেকে আবার, কোনো সারি দুবার নয় */
    public function test_a_list_that_grows_midway_starts_again(): void
    {
        $this->get('/long-list?export=csv');
        $file = ExportFile::query()->sole();
        $file->forceFill(['pages_done' => 10, 'row_count' => 10, 'state' => ['page_name' => 'page', 'total' => 44, 'counted' => 10]])->saveQuietly();

        $this->build($file);

        $this->assertSame(ExportFile::READY, $file->refresh()->status);
        $this->assertSame(45, $file->row_count, '⛔ আগের টুকরোর সারি মিশে আছে।');
    }

    public function test_nobody_opens_another_persons_file(): void
    {
        $this->get('/long-list?export=csv');
        $file = ExportFile::query()->sole();
        $this->build($file);

        $other = User::query()->where('id', '!=', $this->owner->id)
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->firstOrFail();
        $other->forceFill(['current_company_id' => CompanyContext::id()])->save();

        // ⓘ তালিকা নামানোর চাবি আছে, তবু অন্যের ফাইল নেই — আর চাবি না থাকলে পাতাটাই নয়
        $this->actingAs($other)->get(route('me.exports'))->assertForbidden();
        $other->givePermissionTo('system_admin.list.export');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($other->fresh())->get(route('me.exports'))->assertOk()->assertDontSee($file->public_id);
        $this->actingAs($other->fresh())->get(route('me.exports.download', $file->public_id))->assertNotFound();
    }

    public function test_the_file_leaves_after_seven_days(): void
    {
        $this->get('/long-list?export=csv');
        $file = ExportFile::query()->sole();
        $this->build($file);
        $path = (string) $file->refresh()->file_path;

        $this->travel(ExportFile::KEPT_DAYS + 1)->days();
        $this->artisan('abos:exports-prune')->assertSuccessful();

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, ExportFile::query()->count());
        $this->assertSame(1, ExportLog::query()->count(), '⛔ কে নামিয়েছিলেন সেই খাতা মুছে গেছে।');
    }

    /** ⓘ আসল একটা তালিকাও একই পথে — গ্রাহকের তালিকার নিজের টেবিল, নিজের পাতা */
    public function test_a_real_list_can_be_built_the_same_way(): void
    {
        $file = ExportFile::query()->create([
            'company_id' => CompanyContext::id(), 'seen_branch_id' => $this->owner->current_branch_id, 'all_branches' => true,
            'user_id' => $this->owner->id, 'url' => route('customer.index', ['export' => 'csv']), 'route' => 'customer.index', 'title' => 'Customers',
            'format' => 'csv', 'status' => ExportFile::WAITING, 'state' => ['page_name' => 'page'], 'file_name' => 'customers.csv',
        ]);

        $this->build($file);

        $this->assertSame(ExportFile::READY, $file->refresh()->status, (string) $file->reason);
        $this->assertStringContainsString((string) Customer::query()->orderBy('id')->firstOrFail()->code, Storage::disk('local')->get((string) $file->file_path));
    }

    /** কিউয়ের মতো — বাকি থাকলে আবার, আর প্রতিবার নতুন করে গড়া কাজ */
    private function build(ExportFile $file): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->app->forgetScopedInstances();

            if (! $this->app->make(ExportDesk::class)->work((int) $file->getKey())) {
                return;
            }
        }

        $this->fail('⛔ ফাইলটা কখনো শেষ হলো না।');
    }
}
