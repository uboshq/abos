<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\MailReceipt;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\Connect\Inbox\ImapSalesInbox;
use App\Modules\SalesIntel\Services\Connect\Inbox\InMail;
use App\Modules\SalesIntel\Services\Connect\Inbox\SalesInbox;
use App\Modules\SalesIntel\Services\Connect\MailedSales;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Mime\Email;
use Tests\TestCase;
use ZipArchive;

/**
 * ⭐ ইমেইলে ফাইল — পরিকল্পনার গ-৭, নমুনা v6 ("যে ডিপো রোজ রিপোর্ট ইমেইল করে … প্রতিটা ডিপোর নিজের ঠিকানা, যেমন
 *   madina@in.si-abos.com। অচেনা ঠিকানার মেইল ফেরে।"; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - নিজের ঠিকানায়, অনুমতির প্রেরক থেকে .csv বা .xlsx → আপলোডের একই পথে এন্ট্রি (অনুমোদনের অপেক্ষায়), টাকা সার্ভারের হিসাবে; উত্তর যায়।
 * - অচেনা ঠিকানা, অচেনা প্রেরক, ডিপোর "হ্যাঁ" নেই — কিছুই ঢোকে না, কারণসহ ফেরে; একই প্রেরককে ফেরত দিনে একবারই (নকল প্রেরক)।
 * - একই ফাইল দুবার এলে দ্বিতীয়বার কিছু নয়; একই মেইল দুবার পড়া হলেও একবারই।
 * - যন্ত্রের পাঠানো মেইলের উত্তর নয় (দুই যন্ত্রের লুপ)।
 * - কলাম চেনা না গেলে কিছুই নয় — কেন, তা উত্তরে।
 */
final class ADepotEmailsItsSalesFileTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $madina;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['mail.default' => 'array', 'abos.sales_intel_inbox.address' => '{name}@in.si-abos.test']);
        Cache::flush();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->madina = Distributor::query()->create(['code' => 'D-0301', 'name' => 'New Madina Store', 'territory_id' => $territory->id]);
        TeamMember::query()->create(['code' => 'SR-0142', 'name' => 'রফিকুল ইসলাম', 'position' => 'sr']);
        $this->product = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
    }

    private function key(array $extra = []): ApiKey
    {
        [$key] = ApiKey::issue($extra + ['name' => 'New Madina Store', 'kind' => 'api', 'scopes' => ['read', 'secondary'],
            'mail_senders' => ['report@madina.example']], $this->owner->id);
        $key->newMailName();

        return $key->refresh();
    }

    private function csv(int $qty = 5, string $date = ''): string
    {
        return "date,distributor,sr,product,qty\n".($date ?: now()->toDateString()).",D-0301,SR-0142,{$this->product->code},{$qty}\n";
    }

    private function mail(string $to, string $from = 'report@madina.example', array $files = [], bool $automatic = false, string $id = ''): InMail
    {
        return new InMail(id: (string) random_int(1, 1_000_000), messageId: $id ?: '<'.uniqid('m', true).'@madina.example>', from: $from,
            to: [$to], subject: 'Daily sales', automatic: $automatic, files: $files);
    }

    /** @param list<InMail> $mails */
    private function pull(array $mails): array
    {
        $inbox = new class($mails) implements SalesInbox
        {
            /** @var list<string> */
            public array $done = [];

            /** @param list<InMail> $mails */
            public function __construct(private array $mails) {}

            public function unread(int $limit): array
            {
                return array_slice($this->mails, 0, $limit);
            }

            public function done(InMail $mail): void
            {
                $this->done[] = $mail->id;
            }
        };
        $tally = app(MailedSales::class)->pull($inbox);
        $this->assertCount(count($mails), $inbox->done, '⛔ পড়া মেইলে "পড়া" চিহ্ন বসেনি — দুই মিনিট পরে আবার আসত');

        return $tally;
    }

    /** @return list<Email> */
    private function replies(): array
    {
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(\Illuminate\Mail\Transport\ArrayTransport::class, $transport, 'পরীক্ষায় মেইল array-তে জমে');

        return array_map(fn ($m) => $m->getOriginalMessage(), iterator_to_array($transport->messages()));
    }

    public function test_a_csv_from_an_allowed_sender_lands_and_gets_an_answer(): void
    {
        $key = $this->key();
        $this->assertSame($key->mail_name.'@in.si-abos.test', $key->mailAddress());

        $t = $this->pull([$this->mail($key->mailAddress(), files: [['name' => 'sales.csv', 'bytes' => $this->csv()]])]);

        $this->assertSame(1, $t['landed']);
        $entry = Entry::query()->sole();
        $this->assertNotSame('draft', $entry->status, '⛔ ইমেইলে আসা এন্ট্রি খসড়ায় পড়ে রইল — API-র মতো জমা (অনুমোদনের পথে) হওয়ার কথা');
        $this->assertSame(0, bccomp((string) $entry->net_amount, bcmul('5', (string) $this->product->sale_price, 2), 2), '⛔ টাকা সার্ভারের হিসাব (পরিমাণ × দর) নয়');
        $this->assertSame('landed', MailReceipt::query()->sole()->result);

        $reply = $this->replies();
        $this->assertCount(1, $reply);
        $this->assertSame('report@madina.example', $reply[0]->getTo()[0]->getAddress());
        $this->assertSame('auto-replied', $reply[0]->getHeaders()->get('Auto-Submitted')?->getBodyAsString(), '⛔ উত্তরে Auto-Submitted নেই — তাদের যন্ত্র উত্তর দিলে লুপ');
        $this->assertStringContainsString('1', (string) $reply[0]->getTextBody());
    }

    public function test_an_xlsx_lands_the_same_way(): void
    {
        $key = $this->key();
        $path = tempnam(sys_get_temp_dir(), 'xl');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<si><t>date</t></si><si><t>distributor</t></si><si><t>sr</t></si><si><t>product</t></si><si><t>qty</t></si>'
            .'<si><t>D-0301</t></si><si><t>SR-0142</t></si><si><t>'.e($this->product->code).'</t></si></sst>');
        $serial = (int) now()->startOfDay()->diffInDays(\Illuminate\Support\Carbon::create(1899, 12, 30), true);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c><c r="E1" t="s"><v>4</v></c></row>'
            .'<row r="2"><c r="A2"><v>'.$serial.'</v></c><c r="B2" t="s"><v>5</v></c><c r="C2" t="s"><v>6</v></c><c r="D2" t="s"><v>7</v></c><c r="E2"><v>7</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        $this->pull([$this->mail($key->mailAddress(), files: [['name' => 'Madina daily.xlsx', 'bytes' => (string) file_get_contents($path)]])]);
        @unlink($path);

        $entry = Entry::query()->sole();
        $this->assertSame(now()->toDateString(), $entry->entry_date->toDateString(), '⛔ Excel-এর দিনের সংখ্যা ভুল তারিখ হল');
        $this->assertSame(0, bccomp((string) $entry->net_amount, bcmul('7', (string) $this->product->sale_price, 2), 2));
    }

    public function test_an_unknown_address_is_returned_once_a_day_and_nothing_lands(): void
    {
        $this->key();

        $t = $this->pull([
            $this->mail('nobody-x1y2@in.si-abos.test', 'someone@else.example', [['name' => 's.csv', 'bytes' => $this->csv()]]),
            $this->mail('nobody-x1y2@in.si-abos.test', 'someone@else.example', [['name' => 's.csv', 'bytes' => $this->csv(6)]]),
        ]);

        $this->assertSame(2, $t['refused']);
        $this->assertSame(0, Entry::query()->count());
        $this->assertCount(1, $this->replies(), '⛔ একই প্রেরককে বারবার ফেরত — নকল প্রেরকের ঠিকানায় আমাদের মেইলের বন্যা');
    }

    public function test_a_sender_not_on_the_list_is_returned_and_nothing_lands(): void
    {
        $key = $this->key();

        $this->pull([$this->mail($key->mailAddress(), 'boss@madina.example', [['name' => 's.csv', 'bytes' => $this->csv()]])]);

        $this->assertSame(0, Entry::query()->count(), '⛔ অনুমতির বাইরের প্রেরকের ফাইল ঢুকল');
        $this->assertSame('refused', MailReceipt::query()->sole()->result);
        $this->assertCount(1, $this->replies());
    }

    public function test_a_depot_key_without_the_owners_yes_takes_nothing(): void
    {
        $key = $this->key(['distributor_id' => $this->madina->id]);
        $key->forceFill(['consent' => 'pending'])->save();

        $this->pull([$this->mail($key->mailAddress(), files: [['name' => 's.csv', 'bytes' => $this->csv()]])]);

        $this->assertSame(0, Entry::query()->count(), '⛔ ডিপোর "হ্যাঁ" ছাড়া তথ্য ঢুকল');
        $this->assertSame('refused', MailReceipt::query()->sole()->result);
    }

    public function test_the_same_file_twice_lands_once_and_the_same_mail_is_read_once(): void
    {
        $key = $this->key();
        $file = [['name' => 'sales.csv', 'bytes' => $this->csv()]];

        $this->pull([$this->mail($key->mailAddress(), files: $file, id: '<one@madina.example>')]);
        $this->pull([$this->mail($key->mailAddress(), files: $file, id: '<one@madina.example>')]);
        $this->pull([$this->mail($key->mailAddress(), files: $file, id: '<two@madina.example>')]);

        $this->assertSame(1, Entry::query()->count(), '⛔ একই ফাইল দুবার ঢুকল');
        $this->assertSame(['landed', 'already'], MailReceipt::query()->orderBy('id')->pluck('result')->all());
    }

    public function test_a_machine_mail_gets_no_answer(): void
    {
        $key = $this->key();

        $this->pull([$this->mail($key->mailAddress(), automatic: true), $this->mail('nobody-zz@in.si-abos.test', 'mailer-daemon@madina.example')]);

        $this->assertSame([], $this->replies(), '⛔ যন্ত্রের মেইলের উত্তর — দুই যন্ত্রের অনন্ত লুপ');
        $this->assertTrue(ImapSalesInbox::automatic("Auto-Submitted: auto-replied\r\n", 'a@b.c'));
        $this->assertFalse(ImapSalesInbox::automatic("Auto-Submitted: no\r\nSubject: x\r\n", 'report@madina.example'));
        $this->assertTrue(ImapSalesInbox::automatic("Return-Path: <>\r\n", 'a@b.c'));
    }

    public function test_columns_not_recognised_take_nothing_and_say_why(): void
    {
        $key = $this->key();

        $this->pull([$this->mail($key->mailAddress(), files: [['name' => 's.csv', 'bytes' => "when,who,what,how many\n2026-12-01,D-0301,P,5\n"]])]);

        $this->assertSame(0, Entry::query()->count());
        $this->assertSame(0, WaitingEntry::query()->count());
        $receipt = MailReceipt::query()->sole();
        $this->assertSame('stopped', $receipt->result);
        $this->assertStringContainsString(__('sales_intel::connect.mail.columns'), implode(' ', (array) $receipt->detail));
    }

    public function test_the_key_form_keeps_the_senders_and_makes_the_address(): void
    {
        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'Madina mail', 'kind' => 'api', 'scopes' => ['secondary'],
            'mail_senders' => "Report@Madina.example\nreport@madina.example, acc@madina.example"])->assertRedirect();

        $key = ApiKey::query()->latest('id')->firstOrFail();
        $this->assertSame(['report@madina.example', 'acc@madina.example'], $key->mail_senders);
        $this->assertMatchesRegularExpression('/^madina-mail-[a-z0-9]{4}$/', (string) $key->mail_name);

        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'Bad', 'kind' => 'api', 'scopes' => ['secondary'],
            'mail_senders' => 'not an address'])->assertSessionHasErrors('mail_senders');
    }

    public function test_the_page_shows_the_address_and_todays_mail(): void
    {
        $key = $this->key();
        $this->pull([$this->mail($key->mailAddress(), files: [['name' => 'sales.csv', 'bytes' => $this->csv()]])]);

        $this->get(route('sales_intel.connect.keys'))->assertOk()
            ->assertSee($key->mailAddress())
            ->assertSee(__('sales_intel::connect.mail.state.landed'))
            ->assertSee('report@madina.example');

        config(['abos.sales_intel_inbox.address' => '']);
        $this->get(route('sales_intel.connect.keys'))->assertOk()->assertSee(__('sales_intel::connect.mail.address_off'));
    }
}
