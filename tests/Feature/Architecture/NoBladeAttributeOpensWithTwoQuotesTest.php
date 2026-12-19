<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * ⛔ An attribute that opens with two quotes - `:view-url=""fn ($p) => …"` - ends empty and leaves the rest of the tag as page text.
 * Blade then does not see a component at all: the page still answers 200, but the whole table comes out as its own source, and
 * no status check catches it (SalesIntel products list, 19 Dec 2026; found by the mgo walk of 20 Dec 2026).
 */
final class NoBladeAttributeOpensWithTwoQuotesTest extends TestCase
{
    private const PATTERN = '/\s:?[a-zA-Z][a-zA-Z0-9_.:-]*=""[^\s>\/"]/';

    public function test_no_attribute_opens_with_two_quotes_and_runs_on(): void
    {
        $found = [];

        foreach ((new Finder)->files()->in([base_path('app'), base_path('resources/views')])->name('*.blade.php') as $file) {
            foreach (preg_split('/\R/', $file->getContents()) ?: [] as $i => $line) {
                if (preg_match(self::PATTERN, $line) === 1) {
                    $found[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()).':'.($i + 1).'  '.trim($line);
                }
            }
        }

        $this->assertSame([], $found, "⛔ two quotes open an attribute and the text runs on - the tag breaks into page text:\n".implode("\n", $found));
    }

    public function test_the_check_sees_the_broken_shape(): void
    {
        $this->assertSame(1, preg_match(self::PATTERN, '            :view-url=""fn ($p) => route(\'x\', $p)"'));
        $this->assertSame(0, preg_match(self::PATTERN, '            :view-url="fn ($p) => route(\'x\', $p)"'));
        $this->assertSame(0, preg_match(self::PATTERN, '<input value="" name="q">'));
    }
}
