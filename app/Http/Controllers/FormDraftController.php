<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ "এই ফর্মটা জমা হয়েছিল কি?" — ব্রাউজারে রাখা খসড়ার প্রশ্ন ([[form-draft.js]]; গভীর অডিট, ২১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ মালিক: "এরর দেখানোর পরে আর এই পাতাটা খুঁজে পাওয়া যাচ্ছে না, বাট অনেক কিছু এন্ট্রি দেওয়া হয়ে গেছে।" ব্রাউজার টাইপ করা
 *   লেখা রাখে; জমার পর ৫০০/ডিপ্লয়/নেট গেলে ফিরে এসে "ফেরত আনুন"। কিন্তু জমা সত্যিই হয়ে গিয়ে থাকলে ফেরত আনা মানে একই কাগজ দুবার
 *   — তাই খসড়া জিজ্ঞেস করে, ফর্মের এককালীন চিহ্ন ([[FormIsNotSubmittedTwice]], `_once`) সার্ভারে কী অবস্থায়।
 *
 * ⓘ উত্তর: `done` (জমা হয়ে কোথাও গেছে — ঠিকানাসহ), `open` (সার্ভার ধরেছিল কিন্তু শেষ হয়নি — ভেঙেছিল), `none` (সার্ভারে
 *   পৌঁছায়ইনি — নেট/ডিপ্লয়)। ⛔ কেবল নিজের চিহ্ন — অন্যের হলে `none`, কিছু ফাঁস হয় না।
 */
final class FormDraftController
{
    public function state(Request $request, string $token): JsonResponse
    {
        $row = DB::table('submitted_forms')
            ->where('token', $token)
            ->where('user_id', $request->user()?->id)
            ->first(['result_url', 'completed_at']);

        if ($row === null) {
            return response()->json(['state' => 'none']);
        }

        if ($row->completed_at === null || $row->result_url === null) {
            return response()->json(['state' => 'open']);
        }

        return response()->json(['state' => 'done', 'path' => (string) parse_url((string) $row->result_url, PHP_URL_PATH)]);
    }
}
