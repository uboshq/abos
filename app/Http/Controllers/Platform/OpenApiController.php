<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Platform\Models\CompanyWebhook;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * ⭐ কোম্পানির খোলা API, কেবল পড়া (১৬ ডিসেম্বর ২০২৬) — `/api/open/v1/*`, চাবি [[AuthenticatesCompanyKey]]।
 * ⓘ কোম্পানির প্রসঙ্গ চাবি থেকে বসে, তাই প্রতিটা মডেলের নিজের কোম্পানি-ছাঁকনি (BelongsToCompany) কাজ করে।
 * ⓘ পাতা ধরে (`?page=`, `?per_page=` ≤ ১০০), `?updated_since=ISO-8601`।
 */
final class OpenApiController extends Controller
{
    public function company(Request $request): JsonResponse
    {
        /** @var CompanyApiKey $key */
        $key = $request->attributes->get('company_api_key');
        $company = Company::query()->findOrFail($key->company_id);

        return response()->json(['data' => [
            'id' => $company->id,
            'name' => $company->name_en, 'name_bn' => $company->name_bn,
            'key' => ['name' => $key->name, 'scopes' => $key->scopes],
            'webhook_events' => CompanyWebhook::EVENTS,
        ]]);
    }

    public function customers(Request $request): JsonResponse
    {
        return $this->list($request, Customer::query(),
            ['id', 'code', 'name_en', 'name_bn', 'phone', 'email', 'customer_type', 'is_active', 'created_at', 'updated_at']);
    }

    public function products(Request $request): JsonResponse
    {
        return $this->list($request, Product::query(),
            ['id', 'code', 'name_en', 'name_bn', 'barcode', 'brand', 'category', 'created_at', 'updated_at']);
    }

    public function salesInvoices(Request $request): JsonResponse
    {
        return $this->list($request, SalesInvoice::query(),
            ['id', 'document_no', 'branch_id', 'customer_id', 'subtotal', 'total', 'status', 'created_at', 'updated_at']);
    }

    /**
     * @param  Builder<Model>  $query
     * @param  list<string>  $fields
     */
    private function list(Request $request, Builder $query, array $fields): JsonResponse
    {
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'updated_since' => ['nullable', 'date'],
        ]);

        // ⛔ দুই স্তরের দেয়াল — মডেলের নিজের ছাঁকনির ওপরেও চাবির কোম্পানি স্পষ্ট করে
        $query->where($query->getModel()->getTable().'.company_id', (int) $request->attributes->get('company_api_key')->company_id);

        if ($request->filled('updated_since')) {
            // ⛔ ঘরের মাপের পাহারা (২৪ ডিসেম্বর ২০২৬): `?updated_since=abc` বা অ্যারে আগে Carbon-এ ৫০০ — এখন ৪২২, কারণসহ
            $since = PhoneInput::moment($request->query('updated_since'));
            abort_if($since === null, 422, 'updated_since is not a date or time.');
            $query->where('updated_at', '>=', Carbon::parse($since));
        }

        $page = $query->orderBy('id')->paginate((int) $request->query('per_page', 50));

        return response()->json([
            'data' => collect($page->items())->map(fn ($row) => $row->only($fields))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }
}
