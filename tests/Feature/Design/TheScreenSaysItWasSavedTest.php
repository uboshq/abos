<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * "সংরক্ষিত হয়েছে" এক জায়গায়, আর কোনো পাতা চুপ নয় (অডিট A-10, ৩০ ডিসেম্বর ২০২৬; [[ui.saved]])।
 */
final class TheScreenSaysItWasSavedTest extends TestCase
{
    /** ⓘ বাকিগুলোর নিজের চিহ্ন বা বাড়তি লেখা আছে — সংখ্যাটা কেবল কমে */
    private const HAND_WRITTEN = 32;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['request']->setLaravelSession($this->app['session.store']);
    }

    public function test_the_page_says_it_once(): void
    {
        session()->now('saved', 'বিল <b>১২</b> সংরক্ষিত হয়েছে');
        $html = Blade::render('<x-ui.saved /><x-ui.saved />');

        $this->assertSame(1, substr_count($html, 'role="status"'));
        $this->assertStringContainsString('বিল &lt;b&gt;১২&lt;/b&gt; সংরক্ষিত হয়েছে', $html);
    }

    public function test_the_shell_speaks_only_when_the_page_did_not(): void
    {
        session()->now('saved', 'সংরক্ষিত হয়েছে');

        $this->assertStringNotContainsString('role="status"', Blade::render('<x-ui.saved :shown="$page" />', ['page' => '<span> সংরক্ষিত হয়েছে </span>']));
        // ⓘ বড় লেখার অংশ হিসেবে থাকা মানে বলা নয়
        $this->assertStringContainsString('role="status"', Blade::render('<x-ui.saved :shown="$page" />', ['page' => '<p>আজ সংরক্ষিত হয়েছে ৩টা বিল</p>']));
    }

    public function test_a_signal_that_is_not_words_is_not_shown_and_silence_stays_silent(): void
    {
        session()->now('status', 'two-factor-enabled');
        session()->now('saved', ['id' => 5]);

        $this->assertSame('', trim(Blade::render('<x-ui.saved />')));
        $this->assertStringContainsString('two-factor-enabled', Blade::render('<x-ui.saved from="status" />'));
    }

    public function test_the_shell_carries_it_in_all_three_shapes(): void
    {
        $this->assertSame(3, substr_count(File::get(resource_path('views/components/layouts/app.blade.php')), '<x-ui.saved '));
    }

    public function test_hand_written_boxes_only_get_fewer(): void
    {
        $found = 0;

        foreach ([app_path('Modules'), resource_path('views')] as $dir) {
            foreach (File::allFiles($dir) as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php')) {
                    $found += preg_match_all("/@if \(session\('(saved|status)'\)\)/", $file->getContents());
                }
            }
        }

        $this->assertLessThanOrEqual(self::HAND_WRITTEN, $found, 'নতুন পাতায় <x-ui.saved /> বসান, হাতে লেখা বাক্স নয়।');
    }
}
