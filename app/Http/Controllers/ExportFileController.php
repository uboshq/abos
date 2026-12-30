<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Models\ExportFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ আমার নামানো ফাইল — পেছনে তৈরি তালিকাগুলো, কতদূর হলো, আর নামানো ([[ExportDesk]])।
 *
 * ⛔ কেবল নিজেরটা, এই কোম্পানিরটা। চাবি নামানোর মুহূর্তেও দেখা হয়: ফাইল তৈরির পরে কারও "তালিকা নামানো" তুলে নিলে পড়ে থাকা ফাইলও নয়।
 */
final class ExportFileController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        return view('exports.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => ExportFile::query()->where('user_id', $request->user()->getKey())
                ->latest('id')->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    public function download(Request $request, string $file): StreamedResponse
    {
        $row = ExportFile::query()->where('user_id', $request->user()->getKey())->wherePublicId($file)->firstOrFail();

        // ⓘ "তালিকা নামানো"-র চাবি দরজাতেই (routes/web.php); এখানে ওই তালিকার নিজেরটা
        abort_unless($row->permission === null || $request->user()->can($row->permission), 403);
        abort_unless($row->isReady() && Storage::disk('local')->exists((string) $row->file_path), 404);

        return Storage::disk('local')->download((string) $row->file_path, (string) $row->file_name, [
            'Content-Type' => $row->format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
