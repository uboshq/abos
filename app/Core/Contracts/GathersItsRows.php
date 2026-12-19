<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ কিছু সারি একসাথে গুনে একবারে বসে — ইমপোর্টার import()-এ জমায়, শেষে [[finish()]] বসায় (MRG, ২১ ডিসেম্বর ২০২৬: এক ফোন এক সারি,
 *   একই পণ্য-গুদাম কয়েক সারিতে — খোলা মজুদ একবারই বসে, তাই আলাদা আলাদা বসাতে গেলে দ্বিতীয় সারি "আগেই বসানো" বলে থামত)।
 *
 * ⓘ [[ImportRunner::run()]] সব সারির পরে ডাকে — সব-বা-কিছুই-না হলে একই লেনদেনের ভেতরে।
 */
interface GathersItsRows extends Importer
{
    public function finish(): void;
}
