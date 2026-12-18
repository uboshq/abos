<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking;

use RuntimeException;

/**
 * ⛔ সময়টা আর খালি নেই — অন্য কেউ এক মুহূর্ত আগে নিয়েছেন, বা কর্মী/রুম কাজে নেই। পর্দা নতুন সময় দেখাবে।
 */
final class SlotTaken extends RuntimeException {}
