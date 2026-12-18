<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Module\ModuleDefinition;
use App\Core\Module\ModuleRegistry;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ⭐ একই কোড, দুই ব্র্যান্ড — মালিক, ১২ ডিসেম্বর ২০২৬।
 *
 * "আদি কর্পোরেশনে পজটাই থাকবে … ম্যানেজিওতে থাকবে রিটেল ম্যানেজমেন্ট, কারণ এটার ভিতরে কাস্টমার, সাপ্লায়ার, পারচেজ, সেলস সবটাই আছে।"
 * ⛔ আদির লাইভে নাম কখনো বদলাবে না — `ABOS_EDITION` না থাকলে, বা ভুল বানানে, সবসময় `abos`।
 */
class TheShopModuleIsNamedByItsBrandTest extends TestCase
{
    /** @return array<string, mixed> */
    private function shop(array $extra = []): array
    {
        return [
            'code' => 'shop',
            'name' => ['en' => 'POS counter', 'bn' => 'POS কাউন্টার'],
            'nav' => ['section' => 'business', 'order' => 10],
            'editions' => ['managio' => ['name' => ['en' => 'Retail Management', 'bn' => 'রিটেইল ম্যানেজমেন্ট']]],
            ...$extra,
        ];
    }

    private function load(array $raw): ModuleDefinition
    {
        return ModuleDefinition::fromArray($raw, 'test/module.php', 'App\\Modules\\Shop');
    }

    public function test_abos_and_adi_keep_the_name_pos(): void
    {
        config(['abos.edition' => 'abos']);

        $module = $this->load($this->shop());

        $this->assertSame('POS counter', $module->label('en'));
        $this->assertSame('POS কাউন্টার', $module->label('bn'));
    }

    public function test_managio_calls_the_same_module_retail_management(): void
    {
        config(['abos.edition' => 'managio']);

        $module = $this->load($this->shop());

        $this->assertSame('Retail Management', $module->label('en'));
        $this->assertSame('রিটেইল ম্যানেজমেন্ট', $module->label('bn'));
        // ⓘ ড্যাশবোর্ড, অনুমোদন, কোপাইলট সরাসরি `->name` পড়ে — সেখানেও একই নাম
        $this->assertSame('রিটেইল ম্যানেজমেন্ট', $module->name['bn']);
        // ⛔ কোড বদলায় না — অনুমতি, রুট, হিসাব সব `shop`/`pos`-এই
        $this->assertSame('shop', $module->code);
    }

    public function test_a_module_without_an_edition_name_keeps_its_own_in_managio(): void
    {
        config(['abos.edition' => 'managio']);

        $module = $this->load(['code' => 'accounts', 'name' => ['en' => 'Accounts', 'bn' => 'হিসাব'], 'nav' => ['section' => 'business', 'order' => 1]]);

        $this->assertSame('Accounts', $module->label('en'));
    }

    public function test_an_edition_name_in_one_language_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/editions\\.managio needs/");

        $this->load($this->shop(['editions' => ['managio' => ['name' => ['en' => 'Retail Management']]]]));
    }

    public function test_an_unknown_edition_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/editions\\.managoi needs a known edition/");

        $this->load($this->shop(['editions' => ['managoi' => ['name' => ['en' => 'X', 'bn' => 'X']]]]));
    }

    public function test_the_real_pos_module_is_pos_here_and_retail_management_in_managio(): void
    {
        config(['abos.edition' => 'abos']);
        // ⓘ মালিক, ১৬ ডিসেম্বর ২০২৬ (b570c646f): "রিটেইল ম্যানেজমেন্ট" সব জায়গায় — ABOS, আদি, Managio; আগে ABOS-এ "POS counter" (fc20)
        $this->assertSame('Retail Management', (new ModuleRegistry(app_path('Modules'), 'App\\Modules'))->get('pos')?->label('en'));

        config(['abos.edition' => 'managio']);
        $managio = new ModuleRegistry(app_path('Modules'), 'App\\Modules');
        $this->assertSame('রিটেইল ম্যানেজমেন্ট', $managio->get('pos')?->label('bn'));
    }

    public function test_a_misspelt_edition_in_the_env_falls_back_to_abos(): void
    {
        putenv('ABOS_EDITION=Managio');
        $_ENV['ABOS_EDITION'] = $_SERVER['ABOS_EDITION'] = 'Managio';

        try {
            $config = require base_path('config/abos.php');
            $this->assertSame('abos', $config['edition']);
        } finally {
            putenv('ABOS_EDITION');
            unset($_ENV['ABOS_EDITION'], $_SERVER['ABOS_EDITION']);
        }
    }
}
