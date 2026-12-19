<?php

declare(strict_types=1);

namespace App\Modules\Pos\Demo;

/** ⓘ একটা বিলও বসেনি — [[RetailDemoSeeder]]-এর কাউন্টারের লেনদেন ফেরানোর সংকেত, বাইরে যায় না */
final class NoDemoBill extends \RuntimeException {}
