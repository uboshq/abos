<?php

declare(strict_types=1);

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentFavourites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * ★ চাপলে প্রিয়তে যোগ বা বাদ — তালিকা, কাগজের পাতা আর ইনবক্স, তিন জায়গায় একই বোতাম (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ পাহারা রুটে: `can:view,document` — যে কাগজ দেখতে পান না, তাতে তারকাও দিতে পারেন না (ধাপ, শাখা, কোম্পানির দেয়াল)।
 */
final class DocumentFavouriteController extends Controller
{
    public function __invoke(Request $request, Document $document, DocumentFavourites $favourites): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $now = $favourites->toggle($user, $document);

        return back()->with('saved', __($now ? 'documents::message.favourite_added' : 'documents::message.favourite_removed', ['name' => $document->name]));
    }
}
