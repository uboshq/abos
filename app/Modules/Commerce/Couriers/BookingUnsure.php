<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

use Illuminate\Validation\ValidationException;

/**
 * ⛔ বুকিং পাঠানো হয়েছে, উত্তর আসেনি — পার্সেল কুরিয়ারের কাছে থাকতেও পারে, না-ও পারে (৩১ ডিসেম্বর ২০২৬)।
 *    তাই পরের বুকিং আগে মিলিয়ে নেয় ([[Shipments::settleUnsure()]]); চুপচাপ আবার পাঠালে একই মালের দুটো পার্সেল হত।
 */
final class BookingUnsure extends ValidationException {}
