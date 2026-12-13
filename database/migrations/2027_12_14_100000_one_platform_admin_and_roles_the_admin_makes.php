<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ মালিক, ১৪ ডিসেম্বর ২০২৬: *"প্ল্যাটফর্ম অ্যাডমিনও একজনই হবে… সহযোগী লাগে… তাদের জন্য আলাদা রুল ক্রিয়েট করতে পারবে"*; "Owner"
 *   নামে কোনো রোল থাকবে না ([[\App\Core\Platform\PlatformRole]])।
 *
 * ⓘ দুইটা কাজ:
 *   - `users.platform_role` = "owner" → "platform_admin"; একের বেশি থাকলে প্রথমজন (সবচেয়ে পুরনো) অ্যাডমিন, বাকিরা সাপোর্ট —
 *     কেউ নীরবে প্ল্যাটফর্ম থেকে বাদ পড়েন না।
 *   - `platform_roles` — অ্যাডমিনের বানানো ভূমিকা, টিক দেওয়া কাজসহ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'platform_role')) {
            $ids = DB::table('users')->where('platform_role', 'owner')->orderBy('id')->pluck('id')->all();
            $hasAdmin = DB::table('users')->where('platform_role', 'platform_admin')->exists();
            foreach ($ids as $i => $id) {
                DB::table('users')->where('id', $id)->update(['platform_role' => ($i === 0 && ! $hasAdmin) ? 'platform_admin' : 'support']);
            }
        }

        Schema::create('platform_roles', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->string('key', 16)->unique();
            $table->string('name', 80);
            $table->json('abilities');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_roles');

        if (Schema::hasColumn('users', 'platform_role')) {
            DB::table('users')->where('platform_role', 'platform_admin')->update(['platform_role' => 'owner']);
        }
    }
};
