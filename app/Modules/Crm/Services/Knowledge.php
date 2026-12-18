<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\KbArticle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;

/**
 * জ্ঞানভাণ্ডার (CRM ধাপ C3+; NEXUS crm_kb_articles) — ডেস্কের মানুষের জন্য উত্তর, আর গ্রাহকের নিজের জন্য সাহায্য।
 *
 * ⭐ খসড়া → প্রকাশিত → অবসর। খোঁজায় আসে শুধু প্রকাশিত; গ্রাহক দেখেন শুধু "গ্রাহকের জন্য" চিহ্নওয়ালা লেখা।
 * ⭐ কাজে লাগল কি না — হ্যাঁ/না গোনা, আর কতবার পড়া হল।
 */
final class Knowledge
{
    /** @param  array{title:string, body:string, category?:string, for_customers?:bool}  $data */
    public function write(int $companyId, array $data, ?int $byUserId = null): KbArticle
    {
        $title = trim((string) ($data['title'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));
        if ($title === '' || $body === '') {
            throw new InvalidArgumentException('An article needs a title and a body.');
        }

        return KbArticle::query()->create([
            'company_id' => $companyId,
            'title' => $title,
            'body' => $body,
            'category' => isset($data['category']) && trim((string) $data['category']) !== '' ? trim((string) $data['category']) : null,
            'for_customers' => (bool) ($data['for_customers'] ?? false),
            'status' => 'draft',
            'created_by' => $byUserId,
        ]);
    }

    /**
     * লেখা বদল — খসড়া বা প্রকাশিত; অবসরেরটা বদলায় না (আগে নতুন করে লিখুন)।
     *
     * @param  array{title:string, body:string, category?:string|null, for_customers?:bool}  $data
     */
    public function rewrite(KbArticle $article, array $data): KbArticle
    {
        if ($article->status === 'retired') {
            throw new LogicException('A retired article is not changed — write a new one.');
        }
        $title = trim((string) ($data['title'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));
        if ($title === '' || $body === '') {
            throw new InvalidArgumentException('An article needs a title and a body.');
        }
        $article->forceFill([
            'title' => $title, 'body' => $body,
            'category' => isset($data['category']) && trim((string) $data['category']) !== '' ? trim((string) $data['category']) : null,
            'for_customers' => (bool) ($data['for_customers'] ?? false),
        ])->save();

        return $article;
    }

    public function publish(KbArticle $article): KbArticle
    {
        if ($article->status === 'published') {
            return $article;
        }
        $article->forceFill(['status' => 'published', 'published_at' => CarbonImmutable::now()])->save();

        return $article;
    }

    public function retire(KbArticle $article): KbArticle
    {
        if ($article->status !== 'published') {
            throw new LogicException('Only a published article is retired.');
        }
        $article->forceFill(['status' => 'retired'])->save();

        return $article;
    }

    /** @return Collection<int, KbArticle> */
    public function search(int $companyId, string $words, bool $forCustomers = false, int $limit = 20): Collection
    {
        $query = KbArticle::query()->where('company_id', $companyId)->where('status', 'published');
        if ($forCustomers) {
            $query->where('for_customers', true);
        }
        foreach (array_filter(preg_split('/\s+/u', trim($words)) ?: []) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('body', 'like', $like)->orWhere('category', 'like', $like));
        }

        return $query->orderByDesc('helpful')->orderByDesc('views')->orderBy('title')->limit($limit)->get();
    }

    public function read(KbArticle $article): KbArticle
    {
        $article->increment('views');

        return $article;
    }

    public function vote(KbArticle $article, bool $helpful): KbArticle
    {
        if ($article->status !== 'published') {
            throw new LogicException('Only a published article is rated.');
        }
        $article->increment($helpful ? 'helpful' : 'not_helpful');

        return $article;
    }
}
