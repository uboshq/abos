<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Attachment\AttachmentException;
use App\Core\Engines\Attachment\NotASlip;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Platform\StorageUsage;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentMetadata;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Support\DocumentCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ডকুমেন্টের সব লেখার কাজ — তোলা, নতুন ভার্সন, পুরনো ভার্সন ফেরানো, বিবরণ বদল,
 * আর্কাইভ, ফেরানো, মোছা, আর ফাইল খোলা (§৬, §৯; ৮ অক্টোবর ২০২৬)।
 *
 * ⓘ কন্ট্রোলার পাতলা: অনুমতি দেখে আর এখানে পাঠায়। ⭐ প্রতিটা কাজ অডিটে একটা নামসহ
 * সারি লেখে ([[IsAudited::auditAction()]]) — দেখা, প্রিভিউ, নামানো, ছাপা, নতুন
 * ভার্সন, আর্কাইভ, ফেরানো। ⛔ আলাদা কোনো অডিট টেবিল নেই; ABOS-এর একটাই খাতা।
 */
final class DocumentLibrary
{
    /** নম্বর সিরিজের ধরন — module.php-র `doc_types`-এ ঘোষিত */
    public const SERIES = 'DOC';

    /** সংযুক্তির খাতায় এই মডিউলের নাম */
    public const MODULE = 'documents';

    /**
     * সংযুক্তির খাতায় উৎসের ধরন।
     *
     * ⛔ ইচ্ছে করেই ড্রিলের কোনো নাম নয়: সাধারণ সংযুক্তির দরজা
     * (`/attachments/{id}`, [[AttachmentController::download()]]) উৎস চিনতে না পারলে ৪০৪
     * দেয়। ⚠️ চিনলে ঐ দরজা দিয়ে গোপনীয়তা আর অডিট দুইটাই পাশ কাটিয়ে ফাইল নামানো যেত।
     */
    public const ENTITY = 'dms_document';

    public function __construct(
        private readonly AttachmentEngine $attachments,
        private readonly NumberSeriesEngine $numbers,
        private readonly DocumentNotices $notices,
    ) {}

    /**
     * ফাইলগুলো তোলা — প্রতিটা ফাইল নিজের ডকুমেন্ট, প্রতিটার প্রথম ভার্সন v1.0।
     *
     * ⓘ একটা ফাইল: নাম ফাঁকা থাকলে ফাইলের নাম। ⓘ অনেক ফাইল: নাম দিলে "নাম — ফাইলের নাম",
     * না দিলে কেবল ফাইলের নাম — যাতে দশটা কাগজ একই নামে না বসে।
     *
     * ⚠️ সব এক লেনদেনে: একটা ফিরলে কোনোটাই বসে না।
     *
     * @param  list<UploadedFile>  $files
     * @param  array<string, mixed>  $details
     * @return list<Document>
     */
    public function upload(array $files, array $details): array
    {
        $many = count($files) > 1;

        $made = DB::transaction(function () use ($files, $details, $many) {
            $made = [];

            foreach ($files as $file) {
                $stem = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: $file->getClientOriginalName();
                $given = trim((string) ($details['name'] ?? ''));

                $name = match (true) {
                    $given === '' => $stem,
                    $many => $given.' — '.$stem,
                    default => $given,
                };

                $document = new Document([
                    ...$this->guarded($this->detailFields($details), null),
                    'name' => mb_substr($name, 0, 191),
                    'status' => DocumentCatalog::DRAFT,
                    'created_by' => Actor::userId(),
                    'updated_by' => Actor::userId(),
                ]);

                $document->document_no = $this->numbers->next(
                    self::SERIES,
                    $document->branch_id,
                    sourceType: Document::class,
                );

                $document->save();
                $this->saveMetadata($document, (array) ($details['meta'] ?? []));

                $this->addVersionRow($document, $this->store($file, $document), 1, 0, $details['comment'] ?? null);

                $made[] = $document;
            }

            return $made;
        });

        // ⓘ খবর লেনদেনের পরে — কাগজ সত্যিই বসার পরেই মালিক জানেন (§২৩ New Document)
        foreach ($made as $document) {
            $this->notices->created($document);
        }

        return $made;
    }

    /**
     * নতুন ভার্সন — ছোট বদলে v1.0 → v1.1, বড় বদলে v1.1 → v2.0 (§৯)।
     *
     * ⛔ আগের ফাইল ছোঁয়া হয় না; ⓘ অনুমোদিত কাগজেও চলে — বদলের পথ এটাই।
     */
    public function addVersion(Document $document, UploadedFile $file, bool $major, ?string $comment): DocumentVersion
    {
        $made = DB::transaction(function () use ($document, $file, $major, $comment) {
            $locked = $this->lock($document);
            $this->assertTakesAVersion($locked);
            [$nextMajor, $nextMinor] = $this->nextNumber($locked, $major);

            $version = $this->addVersionRow($locked, $this->store($file, $locked), $nextMajor, $nextMinor, $comment);

            $locked->auditAction('document_version_added', 'v'.$version->label());
            $this->backToDraftIfSigned($locked, $version);

            return $version;
        });

        $this->notices->updated($document, 'v'.$made->label());

        return $made;
    }

    /**
     * পুরনো ভার্সন ফেরানো — নতুন ভার্সন হিসেবে, পুরনো ফাইলটাই (§৯ "Restore")।
     *
     * ⓘ ইতিহাস কখনো পেছনে হাঁটে না: v1.0 ফেরালে চলতি হয় v1.2, যার ফাইল v1.0-র।
     * ⚠️ তাই v1.1-ও থেকে যায় — কেউ জানতে চাইলে দেখা যায় মাঝে কী ছিল।
     */
    public function restoreVersion(Document $document, DocumentVersion $from, ?string $comment): DocumentVersion
    {
        return DB::transaction(function () use ($document, $from, $comment) {
            $locked = $this->lock($document);
            $this->assertTakesAVersion($locked);
            [$nextMajor, $nextMinor] = $this->nextNumber($locked, false);

            $version = $this->addVersionRow(
                $locked,
                (int) $from->attachment_id,
                $nextMajor,
                $nextMinor,
                $comment,
                restoredFrom: (int) $from->id,
            );

            $locked->auditAction('doc_version_restored', 'v'.$from->label().' → v'.$version->label());
            $this->backToDraftIfSigned($locked, $version);

            return $version;
        });
    }

    /**
     * ⛔ অনুমোদিত বা প্রকাশিত কাগজে নতুন ফাইল এলে কাগজটা খসড়ায় ফেরে — নতুন বাইট কেউ অনুমোদন করেননি (১১ অক্টোবর ২০২৬,
     * documents রিভিউ ⛔২)।
     *
     * ⓘ নিয়মটা প্রথম দিন থেকে লেখা (§৯: "অনুমোদিত কাগজ নিজের জায়গায় বদলায় না, বদল মানে নতুন ভার্সন"), কিন্তু অবস্থা বদলাত না:
     * নতুন, অননুমোদিত ফাইলের মাথায় "অনুমোদিত/প্রকাশিত" বসে থাকত, আর [[DocumentWorkflow::canBeSubmitted()]] খসড়া ছাড়া কিছু নেয়
     * না বলে সেটা আর কোনোদিন অনুমোদনে পাঠানোও যেত না। ⭐ এখন খসড়া, অডিটে কোন ভার্সনের জন্য — আবার জমা দিলে সেই পথ।
     */
    private function backToDraftIfSigned(Document $locked, DocumentVersion $version): void
    {
        if (! in_array($locked->status, DocumentCatalog::SEALED, true)) {
            return;
        }

        $locked->forceFill(['status' => DocumentCatalog::DRAFT])->saveQuietly();
        $locked->auditAction('document_back_to_draft', 'v'.$version->label());
    }

    /**
     * বিবরণ বদল — নাম, ধরন, ফোল্ডার, তারিখ, মেয়াদ, গোপনীয়তা, ট্যাগ।
     *
     * ⛔ ফাইল এখানে বদলায় না — সেটা নতুন ভার্সন। ⓘ অডিট নিজেই আগের ও পরের মান লেখে
     * ([[IsAudited]])। অনুমোদিত কাগজ এখানে আসেই না ([[DocumentPolicy::update()]])।
     *
     * @param  array<string, mixed>  $details
     */
    public function update(Document $document, array $details): Document
    {
        DB::transaction(function () use ($document, $details) {
            $document->fill([
                ...$this->guarded($this->detailFields($details), $document),
                'name' => mb_substr(trim((string) $details['name']), 0, 191),
                'updated_by' => Actor::userId(),
            ]);

            /*
             * ⭐ নবায়ন (§১২ Renewal) — মেয়াদোত্তীর্ণ কাগজে নতুন মেয়াদ বসলে কাগজ আবার খসড়া, আবার
             * অনুমোদনের পথে। ⓘ অবস্থার বদল অডিটে নিজের নামে; বাকি বদল অডিট নিজেই লেখে।
             */
            $renewed = $document->status === DocumentCatalog::EXPIRED
                && $document->expiry_date !== null && ! $document->isExpired();

            if ($renewed) {
                $document->status = DocumentCatalog::DRAFT;
            }

            $document->save();

            if ($renewed) {
                $document->auditAction('document_renewed', $document->expiry_date->toDateString());
            }

            $this->saveMetadata($document, (array) ($details['meta'] ?? []));
        });

        return $document;
    }

    /**
     * আর্কাইভ — সেন্টার থেকে সরে, মোছে না; ফাইল আর ভার্সন যেমন ছিল।
     *
     * ⓘ সারি নিঃশব্দে বাঁচে (`saveQuietly`), আর অডিটে একটাই নামসহ সারি — নাহলে একই
     * ঘটনা "বদল" আর "আর্কাইভ" দুই নামে দুইবার লেখা হত।
     */
    public function archive(Document $document, ?string $reason): void
    {
        DB::transaction(function () use ($document, $reason) {
            $dropped = $this->dropPendingRequests($document);

            $document->forceFill([
                'archived_from_status' => $dropped ? DocumentCatalog::DRAFT : $document->status,
                'status' => DocumentCatalog::ARCHIVED,
                'archived_at' => now(),
                'archived_by' => Actor::userId(),
                'updated_by' => Actor::userId(),
            ])->saveQuietly();

            $document->auditAction('document_archived', $reason);
        });
    }

    /**
     * ⛔ আর্কাইভ বা বিনে যাওয়া কাগজের চলমান অনুরোধ — অনুমোদন আর সই — বাতিল (১১ অক্টোবর ২০২৬, documents রিভিউ ⚠️১৪)।
     *
     * ⓘ আগে অনুরোধগুলো সইকারীদের ইনবক্সে চিরকাল বসে থাকত; কেউ সই করলে [[DocumentSignatures::decided()]] (নরম-মোছা না দেখে পড়ে)
     * বিনের কাগজেও সইয়ের সারি লিখত। অনুরোধকারী ছাড়া অন্য কেউ আর্কাইভ করতে পারেন, তাই ইঞ্জিনের "প্রত্যাহার"
     * ([[ApprovalEngine::cancel()]], কেবল অনুরোধকারী) নয় — তালা দিয়ে সরাসরি বাতিল, আর অডিটে লেখা।
     * ⭐ ফেরানোর অবস্থা তখন খসড়া — "জমা" অবস্থায় ফিরলে অনুমোদন ছাড়াই ঝুলে থাকত। ফেরত `true` হলে কিছু বাতিল হয়েছে।
     */
    private function dropPendingRequests(Document $document): bool
    {
        $pending = \App\Models\Approval::query()
            ->where('approvable_type', $document::class)
            ->where('approvable_id', $document->getKey())
            ->where('status', \App\Models\Approval::PENDING)
            ->lockForUpdate()
            ->get();

        foreach ($pending as $approval) {
            $approval->update(['status' => \App\Models\Approval::CANCELLED, 'decided_at' => now()]);
        }

        if ($pending->isNotEmpty()) {
            $document->auditAction('doc_requests_cancelled', (string) $pending->count());
        }

        return $pending->isNotEmpty();
    }

    /** আর্কাইভ থেকে ফেরানো — আগের অবস্থায়, সেন্টারে আবার দেখা যায় */
    public function unarchive(Document $document): void
    {
        DB::transaction(function () use ($document) {
            $document->forceFill([
                'status' => $document->archived_from_status ?: DocumentCatalog::DRAFT,
                'archived_from_status' => null,
                'archived_at' => null,
                'archived_by' => null,
                'updated_by' => Actor::userId(),
            ])->saveQuietly();

            $document->auditAction('document_unarchived');
        });
    }

    /**
     * মোছা — নরম: সারি আর ফাইল থাকে, কাগজ রিসাইকেল বিনে যায় (§১৯)।
     *
     * ⓘ কে মুছলেন সারিতে লেখা (`deleted_by`), আগের অবস্থা মনে রাখা (`deleted_from_status`),
     * আর অডিট নিজেই "মোছা" লেখে।
     */
    public function delete(Document $document): void
    {
        DB::transaction(function () use ($document) {
            $dropped = $this->dropPendingRequests($document);

            $document->forceFill([
                'deleted_by' => Actor::userId(),
                'deleted_from_status' => $dropped ? DocumentCatalog::DRAFT : $document->status,
                'status' => DocumentCatalog::DELETED,
            ])->saveQuietly();
            $document->delete();
        });
    }

    /** রিসাইকেল বিন থেকে ফেরানো — আগের অবস্থায়, আগের জায়গায় */
    public function restoreFromBin(Document $document): void
    {
        DB::transaction(function () use ($document) {
            $document->forceFill([
                'status' => $document->deleted_from_status ?: DocumentCatalog::DRAFT,
                'deleted_from_status' => null,
                'deleted_by' => null,
                'deleted_at' => null,
                'updated_by' => Actor::userId(),
            ])->saveQuietly();

            $document->auditAction('document_restored');
        });
    }

    /**
     * ⛔ চিরতরে মোছা — কেবল বিন থেকে, নিজের চাবিতে ([[DocumentPolicy::forceDelete()]])।
     *
     * ⓘ ক্রম: আগে অডিটে "চিরতরে মোছা" (নাম আর নম্বরসহ, কারণ সারিটা আর থাকবে না), তারপর
     * ভার্সনের সারি, তারপর ফাইল, শেষে কাগজ। ⭐ অডিটের খাতা থেকে যায় — কেউ জানতে চাইলে দেখা
     * যায় কে, কবে, কোন কাগজ চিরতরে মুছলেন (§১৯ "audit kept")।
     *
     * ⚠️ ভার্সনের সারি মডেল দিয়ে মোছা যায় না ([[DocumentVersion]] থামায়) — এটাই একমাত্র পথ,
     * তাই এখানে সরাসরি টেবিলে, আর কেবল এই কাগজের সারিগুলো।
     */
    public function purge(Document $document): void
    {
        /*
         * ⛔ ডিস্কের ফাইল মোছা ট্রানজ্যাকশন শেষ হওয়ার পরে (১১ অক্টোবর ২০২৬, documents রিভিউ ⚠️১৬)। ⓘ আগে ভিতরেই মুছত, শেষ DELETE-এর
         * আগে — পরে কিছু ব্যর্থ হলে সারিগুলো ফিরে আসত, কিন্তু ফাইল চলে গেছে; ভার্সনগুলো তখন না-থাকা ফাইলের দিকে দেখাত।
         * ⭐ এখন আগে সারি, পাকা হলে তবে ফাইল; ফাইল মোছায় কিছু হলে বড়জোর একটা অনাথ ফাইল থাকে, ভাঙা কাগজ নয়।
         */
        $paths = [];
        $freed = [];

        DB::transaction(function () use ($document, &$paths, &$freed) {
            $document->auditAction('document_purged', $document->document_no.' · '.$document->name);

            $attachments = DB::table('dms_document_versions')
                ->where('company_id', $document->company_id)
                ->where('document_id', $document->getKey())
                ->pluck('attachment_id')
                ->unique()
                ->all();

            DB::table('dms_documents')
                ->where('company_id', $document->company_id)
                ->where('id', $document->getKey())
                ->update(['current_version_id' => null]);

            DB::table('dms_document_versions')
                ->where('company_id', $document->company_id)
                ->where('document_id', $document->getKey())
                ->update(['restored_from_id' => null]);

            DB::table('dms_document_versions')
                ->where('company_id', $document->company_id)
                ->where('document_id', $document->getKey())
                ->delete();

            foreach (Attachment::query()->withTrashed()->whereIn('id', $attachments)->get() as $file) {
                $paths[] = (string) $file->stored_path;
                $freed[(int) $file->company_id] = ($freed[(int) $file->company_id] ?? 0) + (int) $file->size_bytes;
                $file->forceDelete();
            }

            DB::table('dms_documents')
                ->where('company_id', $document->company_id)
                ->where('id', $document->getKey())
                ->delete();
        });

        foreach ($paths as $path) {
            Storage::disk('local')->delete($path);
        }
        foreach ($freed as $companyId => $bytes) {
            StorageUsage::freed($companyId, $bytes);
        }
    }

    /**
     * একটা ভার্সনের ফাইল খোলা — পাতার ভিতরে (প্রিভিউ, ছাপা) বা নামানো হিসেবে।
     *
     * ⛔ পাতার ভিতরে কেবল ছবি আর PDF ([[AttachmentEngine::inlineType()]]); বাকি সব
     * নামানো হিসেবে যায়, যা-ই চাওয়া হোক — একটা পুরনো সারির ভুল ধরনও এখানে আটকায়।
     * ⓘ কোন কাজে খোলা হলো, সেটা অডিটে আলাদা নামে।
     */
    public function stream(Document $document, DocumentVersion $version, string $how): StreamedResponse
    {
        $file = Attachment::query()->find($version->attachment_id);

        abort_if($file === null || ! $this->attachments->exists($file), 404);

        $inline = $how === 'download' ? null : AttachmentEngine::inlineType($file->mime_type);

        /*
         * ⛔ পাতার ভিতরে খোলা যায় না এমন ফাইল (docx, xlsx, txt…) প্রিভিউ বা ছাপার দরজায় নামানো হয়েই যায় — তাই সেখানে নামানোর
         * অনুমতিও লাগে (১১ অক্টোবর ২০২৬, documents রিভিউ ⛔১)। ⓘ আগে প্রিভিউ কেবল "দেখা" চাইত: "শুধু দেখা" শেয়ার বা নামানোর চাবি
         * ছাড়া মানুষ `/preview` খুলে পুরো ফাইলটা নামিয়ে নিতেন, আর নামানোর চাবি, অধিকার আর শেয়ারের টিক কিছুই আটকাত না।
         * ⭐ PDF আর ছবি পাতার ভিতরে দেখা — "দেখা" মানে ঠিক এটাই; সেখানে নামানোর চাবি চাওয়া হয় না।
         */
        abort_if($inline === null && $how !== 'download' && ! (auth()->user()?->can('download', $document) ?? false), 403);

        $document->auditAction(match ($how) {
            'preview' => 'document_previewed',
            'print' => 'document_printed',
            default => 'document_downloaded',
        }, 'v'.$version->label());

        return response()->streamDownload(
            fn () => print ($this->attachments->contents($file)),
            $file->original_name,
            [
                'Content-Type' => $inline ?? 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            $inline === null ? 'attachment' : 'inline',
        );
    }

    /** বিস্তারিত পাতা খোলা — অডিটে "দেখা" */
    public function viewed(Document $document): void
    {
        $document->auditAction('document_viewed');
    }

    /** পাতার ভিতরে খোলা যায় কি না — প্রিভিউ আর ছাপার বোতামের জন্য */
    public function opensInline(?DocumentVersion $version): bool
    {
        if ($version === null) {
            return false;
        }

        $file = Attachment::query()->find($version->attachment_id);

        return $file !== null && AttachmentEngine::inlineType($file->mime_type) !== null;
    }

    /**
     * ফর্ম থেকে আসা বিবরণের ঘরগুলো — কেবল যেগুলো মানুষ বদলাতে পারেন।
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    /**
     * ⛔ কাগজের মালিক, গোপনীয়তা, শাখা আর বিভাগ — কে বদলাতে পারেন (১১ অক্টোবর ২০২৬, documents রিভিউ ⛔৩, ⚠️৫)।
     *
     * ⓘ মালিক সবসময় নিজের কাগজ দেখেন ([[DocumentAccess::canSee()]]), তাই মালিক বসানো একটা শেয়ার — শেয়ারের চাবি আর খবর ছাড়াই।
     * - কাগজ-ধরে "বদল" অধিকার (কোম্পানির `documents.edit` চাবি ছাড়া) কেবল বিবরণ বদলায়: আগে ঐ অধিকারে মানুষ নিজেকে মালিক বানাতেন
     *   (তখন অধিকার তুলে নিলেও দেখতেন), বা "সংরক্ষিত" কাগজ "সবার" করে দিতেন — জীবন-বদলানো কাজ কাগজ-ধরে দেওয়া যায় না, পলিসির
     *   নিজের নিয়ম। এখন ঐ চার ঘর আগের মতোই থাকে।
     * - মালিক বসানো (নিজে ছাড়া অন্য কাউকে) কেবল অধিকার দেওয়ার চাবি (`documents.permissions`) যাঁর; নইলে নতুন কাগজে নিজে,
     *   পুরনোয় আগের মালিক। ⓘ আগে সম্পাদনায় ঘরটা ফাঁকা পাঠালে যিনি সংরক্ষণ করতেন তিনিই মালিক হয়ে যেতেন।
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function guarded(array $fields, ?Document $current): array
    {
        $user = auth()->user();
        $self = Actor::userId();

        if ($current !== null && ! ($user?->can('documents.edit') ?? false)) {
            foreach (['owner_id', 'confidentiality', 'branch_id', 'department_id'] as $field) {
                $fields[$field] = $current->{$field};
            }

            return $fields;
        }

        $mayAssign = $user?->can('documents.permissions') ?? false;
        $asked = $fields['owner_id'] === null ? null : (int) $fields['owner_id'];

        $fields['owner_id'] = match (true) {
            $asked !== null && ($mayAssign || $asked === $self) => $asked,
            $current !== null => $current->owner_id,
            default => $self,
        };

        return $fields;
    }

    private function detailFields(array $details): array
    {
        $tags = array_values(array_unique(array_filter(array_map(
            fn ($t) => mb_substr(trim((string) $t), 0, 40),
            explode(',', (string) ($details['tags'] ?? '')),
        ))));

        return [
            'doc_type' => $details['doc_type'],
            'folder' => $details['folder'],
            'branch_id' => $details['branch_id'] ?? null,
            'department_id' => $details['department_id'] ?? null,
            'owner_id' => $details['owner_id'] ?? null,
            'document_date' => filled($details['document_date'] ?? null) ? Carbon::parse($details['document_date']) : null,
            'expiry_date' => filled($details['expiry_date'] ?? null) ? Carbon::parse($details['expiry_date']) : null,
            'confidentiality' => $details['confidentiality'],
            'tags' => $tags === [] ? null : mb_substr(implode(', ', $tags), 0, 500),
            'description' => filled($details['description'] ?? null) ? trim((string) $details['description']) : null,
        ];
    }

    /**
     * বাড়তি ঘরের মান (§২০) — কেবল এই ধরনের কাগজে যে ঘরগুলো আসে; ফাঁকা মান মানে সারি নেই।
     *
     * ⓘ ঘরের id ফর্ম থেকে আসে, তাই কেবল এই কোম্পানির চালু ঘরগুলো ধরা হয় — অচেনা id চুপচাপ বাদ।
     *
     * @param  array<int|string, mixed>  $values
     */
    private function saveMetadata(Document $document, array $values): void
    {
        $fields = app(DocumentChoices::class)->metadataFields((string) $document->doc_type);

        foreach ($fields as $field) {
            $value = trim((string) ($values[$field->id] ?? ''));
            $row = DocumentMetadata::query()
                ->where('document_id', $document->getKey())
                ->where('field_id', $field->id)
                ->first();

            if ($value === '') {
                $row?->delete();

                continue;
            }

            if ($row === null) {
                DocumentMetadata::query()->create([
                    'company_id' => $document->company_id,
                    'document_id' => $document->getKey(),
                    'field_id' => $field->id,
                    'value' => mb_substr($value, 0, 500),
                ]);
            } elseif ($row->value !== $value) {
                $row->update(['value' => mb_substr($value, 0, 500)]);
            }
        }
    }

    /** ফাইলটা সংযুক্তির খাতায় — ফিরলে ফর্মের ভুল, ৫০০ নয় */
    private function store(UploadedFile $file, Document $document): int
    {
        try {
            return (int) $this->attachments->store(
                file: $file,
                module: self::MODULE,
                entity: self::ENTITY,
                entityId: (int) $document->getKey(),
                maxBytes: DocumentFiles::maxBytes(),
                only: DocumentFiles::allowed(),
            )->getKey();
        } catch (NotASlip $refused) {
            throw ValidationException::withMessages([
                'file' => __('documents::message.file_'.$refused->reason, ['max' => DocumentFiles::maxMb().' MB']),
            ]);
        } catch (AttachmentException) {
            throw ValidationException::withMessages([
                'file' => __('documents::message.file_wrong_kind', ['max' => DocumentFiles::maxMb().' MB']),
            ]);
        }
    }

    private function addVersionRow(
        Document $document,
        int $attachmentId,
        int $major,
        int $minor,
        ?string $comment,
        ?int $restoredFrom = null,
    ): DocumentVersion {
        $version = DocumentVersion::query()->create([
            'company_id' => $document->company_id ?? CompanyContext::id(),
            'branch_id' => $document->branch_id,
            'document_id' => $document->getKey(),
            'major' => $major,
            'minor' => $minor,
            'attachment_id' => $attachmentId,
            // ⭐ SHA-256 — ভার্সনের নিজের সারিতে, সংযুক্তির খাতা থেকে একবার পড়া (§২১ file_hash)
            'file_hash' => Attachment::query()->whereKey($attachmentId)->value('checksum'),
            'restored_from_id' => $restoredFrom,
            'comment' => filled($comment) ? mb_substr(trim((string) $comment), 0, 500) : null,
            'created_by' => Actor::userId(),
        ]);

        $document->forceFill([
            'current_version_id' => $version->getKey(),
            'updated_by' => Actor::userId(),
        ])->saveQuietly();

        return $version;
    }

    /**
     * পরের ভার্সনের নম্বর — সবচেয়ে বড়টার পরে (চলতিটার নয়: চলতি সবসময় সবচেয়ে বড়ই,
     * কিন্তু নম্বর বানানো সারিগুলো থেকে পড়লে নিয়মটা কারও মনে রাখার উপর দাঁড়ায় না)।
     *
     * @return array{0: int, 1: int}
     */
    private function nextNumber(Document $document, bool $major): array
    {
        $last = DocumentVersion::query()
            ->where('document_id', $document->getKey())
            ->orderByDesc('major')
            ->orderByDesc('minor')
            ->first();

        if ($last === null) {
            return [1, 0];
        }

        return $major ? [$last->major + 1, 0] : [$last->major, $last->minor + 1];
    }

    /**
     * ⛔ দুইজন একসাথে নতুন ভার্সন তুললে দুইজনই v1.1 পেতেন — কাগজের সারি তালায় পড়ে,
     * দ্বিতীয়জন প্রথমজনের পরে v1.2 পান। ⓘ টেবিলের অনন্য চাবি পেছনের পাহারা।
     */
    /**
     * ⛔ তালার ভিতরে আবার — নতুন ভার্সন কেবল খসড়ায় বা অনুমোদিত কাগজে, আর্কাইভে নয়, সই চলার মাঝে নয় (Documents লাইন-ধরে নিরীক্ষা,
     * ১৪ অক্টোবর ২০২৬; [[AVersionCannotSlipInAfterTheRequestTest]])।
     *
     * ⓘ পলিসি ([[DocumentPolicy::addVersion()]]) দেখে তালার আগে। ঠিক তখনই অন্য কেউ জমা দিলে বা সই চাইলে, তালা পেয়ে এই ভার্সন বসে যেত —
     * সইকারী আর অনুমোদনকারী যে বাইট দেখেননি তার মাথায় তাঁদের সিদ্ধান্ত।
     */
    private function assertTakesAVersion(Document $locked): void
    {
        $open = ! $locked->isArchived() && ($locked->isEditableInPlace() || $locked->isApproved())
            && app(DocumentSignatures::class)->state($locked) !== DocumentSignatures::PENDING;

        if (! $open) {
            throw ValidationException::withMessages(['file' => __('documents::message.version_closed')]);
        }
    }

    private function lock(Document $document): Document
    {
        return Document::acrossBranches()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();
    }
}
