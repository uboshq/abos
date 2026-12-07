<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * ⭐ "আছি" — পাতার ভিতরে লেখা/ক্লিক/স্ক্রল হলে ব্রাউজার মিনিটে বড়জোর একবার জানায় ([[idle-watch.js]])।
 *
 * ⓘ কাজটা এখানে নয় — [[LogsOutWhenIdle]] এই রুটকে মানুষের হাত ধরে ঘড়ি নতুন করে; সময় আগেই পেরিয়ে গেলে সে-ই ৪০১ দেয়।
 * উত্তর খালি (২০৪)।
 */
final class IdleAliveController extends Controller
{
    public function __invoke(): Response
    {
        return response()->noContent();
    }
}
