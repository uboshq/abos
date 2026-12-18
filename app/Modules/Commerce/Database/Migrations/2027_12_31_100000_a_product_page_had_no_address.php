<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E1 (31 Dec 2026) — পণ্যের পাতার নিজের ঠিকানা (`/store/{shop}/p/{slug}`) ছিল না, slug লেখা হতো কিন্তু কোথাও খুলত না।
 *    ঠিকানা বদলালে পুরনোটা নতুনটায় 301 পাঠায় (সার্চে জমা ক্রম হারায় না) — [[ProductPages]]।
 * ⓘ slug কোম্পানিতে একটাই (commerce_product_pages-এর নিয়ম), তাই পুরনো ঠিকানাও কোম্পানি ধরে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_page_redirects')) {
            Schema::create('commerce_page_redirects', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmredir_co_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmredir_pr_fk')->cascadeOnDelete();
                $table->string('from_slug', 120);
                /* ⓘ কতবার পুরনো ঠিকানায় কেউ এল — শূন্য থাকলে মোছা নিরাপদ */
                $table->unsignedInteger('hits')->default(0);
                $table->timestamp('last_hit_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmredir_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'from_slug'], 'cmredir_from_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_page_redirects');
    }
};
