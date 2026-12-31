<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Tests\TestCase;

/**
 * ⭐ মালিক, ৩০ ডিসেম্বর ২০২৬: *"তালিকার পাশে ফিল্টার বার বসবে সব জায়গায়"*।
 *
 * ⓘ যে পাতা পাতায়-ভাগ তালিকা আঁকে (`x-ui.pager` বা `->links()`), তার ডান পাশের ছাঁকনির প্যানেল থাকবে — `x-ui.filter-layout`, বা হাতে
 *   আঁকা তালিকায় `x-ui.filtered-list`।
 */
final class EveryListPageHasTheFilterBarTest extends TestCase
{
    /** এক রেকর্ডের পাতা বা ফর্ম তালিকার পাতা নয় — ভেতরের ছোট তালিকা সেই রেকর্ডেরই (এক হিসাব, এক পণ্য, এক দোকান) */
    private const ONE_RECORD = ['show', 'form', 'record', 'package-form'];

    /**
     * মালিকের অনুমোদিত নকশার পাতা, ছাঁকনি পাতার নিজের আঁকা — নামটা থাকা মানে দাবি: এই ঘরটা পাতার GET ফর্মে **থাকতেই হবে**।
     *
     * @var array<string, string>
     */
    private const DRAWS_ITS_OWN = [
        'Crm/Resources/views/builder/index.blade.php' => 'name="from"',
        'Sales/Resources/views/price_change/index.blade.php' => 'name="state"',
        'SalesIntel/Resources/views/reconcile/index.blade.php' => 'name="from"',
        'SalesIntel/Resources/views/today/index.blade.php' => 'name="sr"',
    ];

    /**
     * পাতা ভাগ আছে, কিন্তু খুঁজে দেখার তালিকা নয় — ভরার ছক, সুইচ, সেটিং, গ্যালারি আর চলমান পর্দা।
     *
     * @var array<string, string>
     */
    private const NOT_A_LIST = [
        'Inventory/Resources/views/stock/lot-assign.blade.php' => 'an entry sheet',
        'Inventory/Resources/views/stock/opening-principal.blade.php' => 'an entry sheet',
        'Mail/Resources/views/templates/index.blade.php' => 'the approved template gallery: groups and looks on its left',
        'Notification/Resources/views/party/auto.blade.php' => 'switches',
        'Notification/Resources/views/party/roads.blade.php' => 'switches',
        'Notification/Resources/views/quiet/index.blade.php' => 'settings',
        'Production/Resources/views/floor/index.blade.php' => 'the live screen of the floor',
        'SalesIntel/Resources/views/connect/hub.blade.php' => 'connection cards',
    ];

    /**
     * পাতা-ভাগ নেই এমন ছক, ছাঁকার কিছু নেই — প্রতিটার কারণ সহ (৩১ ডিসেম্বর ২০২৬)। ⓘ যে পাতার মাথায় নিজের সময় বা শাখা বাছার GET ফর্ম
     *   আছে (নির্বাহী পর্দা, পূর্বাভাস, সেবার রিপোর্ট), তার নাম এখানে লাগে না — ওটাই তার ছাঁকনি।
     *
     * @var array<string, string>
     */
    private const TABLE_NOT_A_LIST = [
        'Accounts/Resources/views/damage-pass/create.blade.php' => 'an entry sheet or a form',
        'Accounts/Resources/views/voucher/bulk-review.blade.php' => 'an entry sheet or a form',
        'Accounts/Resources/views/voucher/journal-form.blade.php' => 'an entry sheet or a form',
        'Accounts/Resources/views/year-end/closing.blade.php' => 'an entry sheet or a form',
        'Approval/Resources/views/inbox/bulk-review.blade.php' => 'an entry sheet or a form',
        'Commerce/Resources/views/order/edit-lines.blade.php' => 'an entry sheet or a form',
        'Finance/Resources/views/insurance/claim.blade.php' => 'an entry sheet or a form',
        'Hr/Resources/views/employee/salary.blade.php' => 'an entry sheet or a form',
        'Inventory/Resources/views/catalog/preview.blade.php' => 'an entry sheet or a form',
        'Inventory/Resources/views/warehouse/places.blade.php' => 'an entry sheet or a form',
        'Purchase/Resources/views/company_link/index.blade.php' => 'an entry sheet or a form',
        'Purchase/Resources/views/company_link/products.blade.php' => 'an entry sheet or a form',
        'Purchase/Resources/views/counter/index.blade.php' => 'an entry sheet or a form',
        'Purchase/Resources/views/direct/index.blade.php' => 'an entry sheet or a form',
        'Purchase/Resources/views/payment-schedule/proposal.blade.php' => 'an entry sheet or a form',
        'Purchase/Resources/views/rfq/quote.blade.php' => 'an entry sheet or a form',
        'Sales/Resources/views/counter/close.blade.php' => 'an entry sheet or a form',
        'Sales/Resources/views/counter/open.blade.php' => 'an entry sheet or a form',
        'Sales/Resources/views/pos/counter.blade.php' => 'an entry sheet or a form',
        'Sales/Resources/views/price_change/create.blade.php' => 'an entry sheet or a form',
        'SalesIntel/Resources/views/connect/import/index.blade.php' => 'an entry sheet or a form',
        'SalesIntel/Resources/views/connect/import/sales.blade.php' => 'an entry sheet or a form',
        'Service/Resources/views/price/import.blade.php' => 'an entry sheet or a form',
        'SystemAdmin/Resources/views/module-board/preview.blade.php' => 'an entry sheet or a form',
        'Crm/Resources/views/contract/terms.blade.php' => 'settings: every row is a switch or a rule on the page',
        'Crm/Resources/views/deal_stage/rules.blade.php' => 'settings: every row is a switch or a rule on the page',
        'Crm/Resources/views/desk/setup.blade.php' => 'settings: every row is a switch or a rule on the page',
        'Documents/Resources/views/admin.blade.php' => 'settings: every row is a switch or a rule on the page',
        'Notification/Resources/views/channels/index.blade.php' => 'settings: every row is a switch or a rule on the page',
        'SystemAdmin/Resources/views/role/matrix.blade.php' => 'settings: every row is a switch or a rule on the page',
        'Accounts/Resources/views/control/jobs.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Accounts/Resources/views/control/numbers.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Accounts/Resources/views/integrity/index.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Accounts/Resources/views/year-end/index.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Assistant/Resources/views/chat.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'CreditControl/Resources/views/profile.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Documents/Resources/views/dashboard.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Executive/Resources/views/alerts.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Executive/Resources/views/daily-summary.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Finance/Resources/views/forecast/cash.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Notification/Resources/views/deliveries/health.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'SalesIntel/Resources/views/board/index.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'SalesIntel/Resources/views/connect/docs.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'SystemAdmin/Resources/views/notice/analytics.blade.php' => 'one figure per row, all of them on the screen: a check, a board or a page of advice',
        'Sales/Resources/views/price_book/history.blade.php' => 'the past of one record',
        'Sales/Resources/views/price_list/history.blade.php' => 'the past of one record',
    ];

    public function test_a_table_without_pages_also_has_a_filter_or_a_named_reason(): void
    {
        $bare = [];
        foreach ($this->appPages() as $page => $src) {
            if (preg_match('/<x-ui\.table[\s>]|<table[\s>]/', $src) === 1 && ! $this->isPaged($src) && ! $this->hasBar($src)
                && preg_match('/<form\b[^>]*method="GET"/', $src) !== 1) {
                $bare[] = $page;
            }
        }
        sort($bare);
        $named = array_keys(self::TABLE_NOT_A_LIST);
        sort($named);

        $this->assertSame([], array_values(array_diff($bare, $named)), '⛔ এই তালিকাগুলোয় ছাঁকনির বার নেই — <x-ui.filtered-list> বসান।');
        $this->assertSame([], array_values(array_diff($named, $bare)), 'ⓘ এগুলোয় বার বসেছে বা আর ছক নেই — নামটা নামান।');
    }

    public function test_every_paged_list_has_the_filter_bar(): void
    {
        $pages = $this->listPages();
        $this->assertGreaterThan(150, count($pages), '⛔ তালিকার পাতাই প্রায় পাওয়া যায়নি — খোঁজটা অন্ধ।');

        $bare = array_keys(array_filter($pages, fn (string $src): bool => ! $this->hasBar($src)));
        sort($bare);
        $named = array_keys(self::DRAWS_ITS_OWN + self::NOT_A_LIST);
        sort($named);

        $this->assertSame([], array_values(array_diff($bare, $named)), '⛔ এই তালিকাগুলোয় ছাঁকনির বার নেই — <x-ui.filter-layout> বা <x-ui.filtered-list> বসান।');
        $this->assertSame([], array_values(array_diff($named, $bare)), 'ⓘ এগুলোয় বার বসেছে বা আর তালিকা নেই — নামটা নামান।');
    }

    public function test_a_page_that_draws_its_own_filter_really_has_it(): void
    {
        $pages = $this->listPages();

        foreach (self::DRAWS_ITS_OWN as $page => $field) {
            preg_match_all('/<form\b[^>]*method="GET".*?<\/form>/s', $pages[$page] ?? '', $forms);
            $this->assertStringContainsString($field, implode("\n", $forms[0]), "⛔ {$page}: নিজের ছাঁকনির ঘর {$field} নেই।");
        }
    }

    public function test_the_net_sees_a_planted_page(): void
    {
        $this->assertFalse($this->hasBar('<x-ui.table /><x-ui.pager :rows="$rows" />'));
        $this->assertFalse($this->hasBar('{{-- <x-ui.filter-layout :filters="$f"> --}}<x-ui.pager :rows="$rows" />'), '⚠️ মন্তব্যে লেখা নাম বার নয়');
        $this->assertTrue($this->hasBar('<x-ui.filter-layout :filters="$f">'));
        $this->assertTrue($this->hasBar('<x-ui.filtered-list :filters="$f">'));
    }

    private function isPaged(string $src): bool
    {
        return str_contains($src, '<x-ui.pager') || str_contains($src, '->links(');
    }

    /** @return array<string, string> পাতায়-ভাগ তালিকা: মডিউলের পথ => উৎস */
    private function listPages(): array
    {
        return array_filter($this->appPages(), $this->isPaged(...));
    }

    /** @return array<string, string> সব পাতা (এক রেকর্ডের পাতা বাদে): মডিউলের পথ => উৎস */
    private function appPages(): array
    {
        $root = str_replace('\\', '/', app_path('Modules')).'/';
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Modules'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            if (in_array($file->getBasename('.blade.php'), self::ONE_RECORD, true)) {
                continue;
            }
            $src = $this->code((string) file_get_contents($file->getPathname()));
            if (str_contains($src, '<x-layouts.app')) {
                $found[substr(str_replace('\\', '/', $file->getPathname()), strlen($root))] = $src;
            }
        }

        return $found;
    }

    private function hasBar(string $src): bool
    {
        return preg_match('/<x-ui\.(filter-layout|filtered-list)[\s>]/', $this->code($src)) === 1;
    }

    private function code(string $src): string
    {
        return (string) preg_replace('/\{\{--.*?--\}\}/s', '', $src);
    }
}
