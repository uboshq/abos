<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Owner, 19 Dec 2026: "the ABOS rules were not kept in Beauty" - and the same goes for Service (CO, 19 Dec). The lists are guarded by
 * [[EveryServiceListHasItsFilterBarAndActionMenuTest]]; this guard does the same for the forms and the ordinary pages,
 * measured against the Customer and Sales screens. It reads the Blade text under app/Modules/Service/Resources/views
 * only (no database, no app):
 *
 *   1. a raw text-like <input> is red - fields are drawn by x-ui.field (label, hint and the error beside the field);
 *      hidden, checkbox, radio, file and button inputs are fine, and so is the spam trap (name="website", tabindex -1);
 *   2. a raw <select> is red - x-ui.select;
 *   3. a raw <textarea> is red unless a <label for> names its id (the house has no textarea component; Sales does the same);
 *   4. a staff page (x-layouts.app) that is not a list must carry x-ui.page-header (title, the path above it);
 *   5. a staff form page (form / create / edit / sell / fill) that posts must end in x-ui.form-actions (cancel - save);
 *   6. a staff "show" page must give its header the "more" menu (x-ui.page-header :more - edit, print, history);
 *   7. no inline style="" and no #hex colour - the look comes from the theme tokens. Only the printed papers below are let off,
 *      each with its reason.
 */
final class EveryServiceFormAndPageFollowsTheHouseRulesTest extends TestCase
{
    /** view path => why it may set its own inline style */
    private const PAPERS = [
        'print/ber' => 'the printed beyond-economic-repair letter - paper colours and its own print sheet, no app layout',
        'print/estimate' => 'the printed estimate the customer signs - paper colours of its own',
        'print/history' => 'the printed service history of one machine - paper colours of its own',
        'print/quote' => 'the printed quote - paper colours of its own',
        'print/report' => 'the printed service report (job sheet) - paper colours and page sizes of its own',
        'print/slip' => 'the printed intake slip handed over the counter - receipt-width paper with its own sizes',
        'print/tag' => 'the printed tag tied to the machine - label-size paper with its own colours',
        'print/warranty' => 'the printed warranty card - paper colours and sizes of its own',
        'print/wipe' => 'the printed data-wipe certificate - paper colours of its own',
    ];

    private const QUIET_INPUTS = 'hidden|checkbox|radio|submit|file|button|reset|image|range|color';

    public function test_every_service_form_and_page_follows_the_house_rules(): void
    {
        $root = dirname(__DIR__, 3).'/app/Modules/Service/Resources/views';
        $this->assertDirectoryExists($root);

        $red = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = str_replace('\\', '/', (string) $file);

            if (! str_ends_with($path, '.blade.php')) {
                continue;
            }

            $name = substr($path, strlen($root) + 1, -strlen('.blade.php'));
            // Blade comments say nothing about the page
            $text = (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($path));
            $staff = str_contains($text, '<x-layouts.app');
            $list = str_contains($text, '<x-ui.table') || str_contains($text, '<x-ui.toolbar');

            foreach ($this->tags($text, 'input') as $tag) {
                if (preg_match('/\stype\s*=\s*"('.self::QUIET_INPUTS.')"/i', $tag) === 1
                    || (str_contains($tag, 'name="website"') && str_contains($tag, 'tabindex="-1"'))) {
                    continue;
                }

                $red[] = $name.': a raw <input> - use x-ui.field';
            }

            if ($this->tags($text, 'select') !== []) {
                $red[] = $name.': a raw <select> - use x-ui.select';
            }

            foreach ($this->tags($text, 'textarea') as $tag) {
                $id = preg_match('/\sid\s*=\s*"([^"]+)"/', $tag, $m) === 1 ? $m[1] : null;

                if ($id === null || ! str_contains($text, 'for="'.$id.'"')) {
                    $red[] = $name.': a <textarea> with no <label for> naming its id';
                }
            }

            if ($staff && ! $list && ! str_contains($text, '<x-ui.page-header')) {
                $red[] = $name.': a staff page without x-ui.page-header';
            }

            if ($staff && preg_match('/(^|\/|-)(form|create|edit|sell|fill)$/', $name) === 1
                && preg_match('/<form\b[^>]*method\s*=\s*"post"/i', $text) === 1 && ! str_contains($text, '<x-ui.form-actions')) {
                $red[] = $name.': a form page without the save bar (x-ui.form-actions: cancel - save)';
            }

            if ($staff && preg_match('/(^|\/)show$/', $name) === 1 && preg_match('/<x-ui\.page-header\b[^>]*\s:more\s*=/s', $text) !== 1) {
                $red[] = $name.': a show page whose header has no "more" menu (x-ui.page-header :more - edit, print, history)';
            }

            if (! array_key_exists($name, self::PAPERS)) {
                if (preg_match('/\sstyle\s*=\s*"/i', $text) === 1) {
                    $red[] = $name.': an inline style="" - use the theme classes';
                }

                if (preg_match('/(?<![&\w])#(?:[0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?![\w-])/', $text) === 1) {
                    $red[] = $name.': a #hex colour - use the theme tokens';
                }
            }
        }

        foreach (array_keys(self::PAPERS) as $name) {
            if (! is_file($root.'/'.$name.'.blade.php')) {
                $red[] = $name.': named as a paper but gone - take it off the PAPERS list';
            }
        }

        $red = array_values(array_unique($red));

        $this->assertSame([], $red, "Service forms and pages off the house rules:\n".implode("\n", $red));
    }

    /**
     * Every opening <$element ...> tag, whole: it ends at the first '>' outside a double-quoted value, so the '->' and '=>'
     * of Blade inside attribute values do not cut it short.
     *
     * @return list<string>
     */
    private function tags(string $text, string $element): array
    {
        $tags = [];
        $offset = 0;

        while (preg_match('/<'.$element.'\b/i', $text, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $m[0][1];
            $quoted = false;
            $end = strlen($text) - 1;

            for ($i = $start; $i < strlen($text); $i++) {
                if ($text[$i] === '"') {
                    $quoted = ! $quoted;
                } elseif ($text[$i] === '>' && ! $quoted) {
                    $end = $i;

                    break;
                }
            }

            $tags[] = substr($text, $start, $end - $start + 1);
            $offset = $end + 1;
        }

        return $tags;
    }
}
