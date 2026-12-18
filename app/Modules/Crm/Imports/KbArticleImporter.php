<?php

declare(strict_types=1);

namespace App\Modules\Crm\Imports;

use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Support\CompanyContext;
use App\Modules\Crm\Models\KbArticle;
use App\Modules\Crm\Services\Knowledge;
use Illuminate\Support\Facades\Auth;

/**
 * ⭐ জ্ঞানভাণ্ডারের লেখা একসাথে CSV থেকে (CRM ইমপোর্ট, ১৮ ডিসেম্বর ২০২৬) — পুরনো হেল্পডেস্কের উত্তরগুলো।
 *
 * ⓘ বসায় [[Knowledge::write()]] — হাতে লেখার একই পথ। সব খসড়া হয়ে বসে: গ্রাহকের পোর্টালে যায় কেবল
 *   কেউ পড়ে "প্রকাশ" চাপলে। একই শিরোনামের লেখা থাকলে সারিটা ভুল দেখায় (দুবার বসত)।
 */
final class KbArticleImporter implements Importer, ImportNeedsKeys
{
    private const YES = ['1', 'yes', 'y', 'true', 'হ্যাঁ'];

    /** ⓘ এই ফাইলে আগে দেখা শিরোনাম — ইঞ্জিন প্রতিটা পাসে নতুন ইমপোর্টার বানায়, প্রতিটা সারি একবার দেখে ([[ImportRunner]]) */
    /** @var array<string, true> */
    private array $seen = [];

    public function __construct(private readonly Knowledge $knowledge) {}

    public static function requiredPermissions(): array
    {
        return ['crm.kb.manage'];
    }

    public static function label(): string
    {
        return 'crm::import.kb';
    }

    /** @return array<string, array{label: string, required: bool}> */
    public static function columns(): array
    {
        return [
            'title' => ['label' => 'crm::import.title', 'required' => true],
            'body' => ['label' => 'crm::import.body', 'required' => true],
            'category' => ['label' => 'crm::import.category', 'required' => false],
            'for_customers' => ['label' => 'crm::import.for_customers', 'required' => false],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];
        $title = trim((string) ($row['title'] ?? ''));

        if ($title === '' || mb_strlen($title) > 255) {
            $errors[] = 'title: required, at most 255 letters';
        }
        if (trim((string) ($row['body'] ?? '')) === '') {
            $errors[] = 'body: required';
        }
        if (mb_strlen(trim((string) ($row['category'] ?? ''))) > 80) {
            $errors[] = 'category: at most 80 letters';
        }
        if ($title !== '' && isset($this->seen[mb_strtolower($title)])) {
            $errors[] = 'title: the same title is twice in this file';
        }
        if ($title !== '') {
            $this->seen[mb_strtolower($title)] = true;
        }
        if ($title !== '' && KbArticle::query()->where('company_id', CompanyContext::id())->where('title', $title)->exists()) {
            $errors[] = 'title: an article with this title is already there';
        }

        return $errors;
    }

    /** @param array<string, string> $row */
    public function import(array $row): void
    {
        $this->knowledge->write((int) CompanyContext::id(), [
            'title' => trim((string) $row['title']),
            'body' => trim((string) $row['body']),
            'category' => trim((string) ($row['category'] ?? '')),
            'for_customers' => in_array(mb_strtolower(trim((string) ($row['for_customers'] ?? ''))), self::YES, true),
        ], Auth::id() !== null ? (int) Auth::id() : null);
    }
}
