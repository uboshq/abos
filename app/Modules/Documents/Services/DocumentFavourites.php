<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentFavourite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;

/**
 * প্রিয় ডকুমেন্ট — তারকা দেওয়া আর তোলা, আর "কোনগুলো আমার প্রিয়" (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ তারকা দিতে পারেন কেবল যিনি কাগজটা দেখতে পান (রুটে `can:view,document`); তালিকা পড়াও দেখার দেয়ালের ভিতর দিয়ে
 *    ([[DocumentFinder::FAVOURITE]]) — অনুমতি চলে গেলে কাগজটা তালিকা থেকে নিজেই সরে যায়, সারি থেকে গেলেও।
 */
final class DocumentFavourites
{
    /** তারকা উল্টায় — এখন প্রিয় হলে true */
    public function toggle(User $user, Document $document): bool
    {
        $mine = DocumentFavourite::query()->where('user_id', $user->getKey())->where('document_id', $document->getKey());

        if ($mine->exists()) {
            $mine->delete();

            return false;
        }

        try {
            DocumentFavourite::query()->create(['user_id' => (int) $user->getKey(), 'document_id' => (int) $document->getKey()]);
        } catch (QueryException) {
            // ⓘ একই মুহূর্তে দুবার চাপ — unique সারিটা আগেই আছে, তাই এটা প্রিয়ই
        }

        return true;
    }

    /**
     * এই মানুষের প্রিয় কাগজের id → কবে তারকা দিলেন।
     *
     * @param  iterable<int>|null  $only  কেবল এই কাগজগুলো (তালিকার পাতা) — null হলে সব
     * @return array<int, \Illuminate\Support\Carbon|null>
     */
    public function of(User $user, ?iterable $only = null): array
    {
        return DocumentFavourite::query()->where('user_id', $user->getKey())
            ->when($only !== null, fn (Builder $q) => $q->whereIn('document_id', collect($only)->all()))
            ->get(['document_id', 'created_at'])
            ->mapWithKeys(fn (DocumentFavourite $f) => [(int) $f->document_id => $f->created_at])
            ->all();
    }

    /** তালিকার কোয়েরিকে কেবল প্রিয় কাগজে নামায় — শেষে তারকা দেওয়াটা আগে */
    public function only(Builder $query, User $user): Builder
    {
        $mine = fn () => DocumentFavourite::query()->where('dms_favourites.user_id', $user->getKey());

        return $query->whereIn('dms_documents.id', $mine()->select('dms_favourites.document_id'))
            ->orderByDesc($mine()->whereColumn('dms_favourites.document_id', 'dms_documents.id')->select('dms_favourites.created_at'));
    }
}
