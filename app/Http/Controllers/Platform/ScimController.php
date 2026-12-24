<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\PlatformLimits;
use App\Core\Services\Ownership;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ SCIM 2.0 (RFC 7643/7644), কেবল Users — Entra ID / Okta / Google থেকে ইউজার যোগ-বন্ধ (১৬ ডিসেম্বর ২০২৬)।
 * ⓘ চাবি `scim` অধিকারের [[CompanyApiKey]]; কোম্পানি চাবি থেকে।
 * ⛔ "মুছে ফেলা" মানে কেবল **এই কোম্পানি থেকে বন্ধ** — মানুষটির অন্য কোম্পানি, তাঁর লেখা কাগজ, খাতা — কিছুই মোছে না।
 * ⛔ রোল এখানে বসে না — কোম্পানির অ্যাডমিন নিজে দেন (নতুন মানুষ শূন্য অধিকার নিয়ে ঢোকেন)।
 * ⛔ কোম্পানির সুপার অ্যাডমিনকে SCIM বন্ধ করতে পারে না।
 */
final class ScimController extends Controller
{
    private const USER = 'urn:ietf:params:scim:schemas:core:2.0:User';

    private const LIST = 'urn:ietf:params:scim:api:messages:2.0:ListResponse';

    private const PATCH = 'urn:ietf:params:scim:api:messages:2.0:PatchOp';

    public function config(): JsonResponse
    {
        return $this->scim([
            'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:ServiceProviderConfig'],
            'patch' => ['supported' => true],
            'bulk' => ['supported' => false, 'maxOperations' => 0, 'maxPayloadSize' => 0],
            'filter' => ['supported' => true, 'maxResults' => 200],
            'changePassword' => ['supported' => false],
            'sort' => ['supported' => false],
            'etag' => ['supported' => false],
            'authenticationSchemes' => [['type' => 'oauthbearertoken', 'name' => 'Bearer token', 'description' => 'Managio company API key with the scim scope']],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $companyId = $this->company($request);
        $query = $this->members($companyId);

        if (preg_match('/^\s*userName\s+eq\s+"([^"]+)"\s*$/i', PhoneInput::text($request, 'filter', ''), $m) === 1) {
            $query->where('users.email', mb_strtolower($m[1]));
        }

        $start = max(1, (int) $request->query('startIndex', 1));
        $count = min(200, max(0, (int) $request->query('count', 100)));
        $total = (clone $query)->count();
        $rows = $query->orderBy('users.id')->offset($start - 1)->limit($count)->get();

        return $this->scim([
            'schemas' => [self::LIST],
            'totalResults' => $total,
            'startIndex' => $start,
            'itemsPerPage' => $rows->count(),
            'Resources' => $rows->map(fn ($r) => $this->resource($r))->values(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $row = $this->members($this->company($request))->where('users.id', $id)->first();

        return $row === null ? $this->error(404, 'User not found.') : $this->scim($this->resource($row));
    }

    public function store(Request $request): JsonResponse
    {
        $companyId = $this->company($request);
        $email = mb_strtolower(trim((string) ($request->input('userName') ?? $request->input('emails.0.value', ''))));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->error(400, 'userName must be an email address.', 'invalidValue');
        }

        if ($this->members($companyId)->where('users.email', $email)->where('cu.is_active', true)->exists()) {
            return $this->error(409, 'User already exists in this company.', 'uniqueness');
        }

        $name = trim((string) ($request->input('displayName') ?? $request->input('name.formatted')
            ?? trim(PhoneInput::posted($request, 'name.givenName', '').' '.PhoneInput::posted($request, 'name.familyName', '')))) ?: $email;

        // ⛔ প্যাকেজের মানুষের সীমা — SCIM দিয়েও (block-এ থামে, charge-এ চলে; [[PlatformLimits]])
        $company = Company::query()->with('platformPlan')->find($companyId);
        if ($company !== null) {
            try {
                app(PlatformLimits::class)->assertRoom($company, 'users', 'userName', 1, null);
            } catch (ValidationException $e) {
                return $this->error(403, (string) collect($e->errors())->flatten()->first(), 'tooMany');
            }
        }

        $user = DB::transaction(function () use ($email, $name, $companyId, $request): User {
            $user = User::query()->where('email', $email)->first()
                ?? User::query()->create(['name' => mb_substr($name, 0, 120), 'email' => $email, 'password' => Str::random(48), 'is_active' => true]);

            DB::table('company_user')->updateOrInsert(
                ['company_id' => $companyId, 'user_id' => $user->id],
                ['is_active' => $request->boolean('active', true), 'updated_at' => now(), 'created_at' => now()],
            );

            return $user;
        });

        PlatformEvent::write(null, $companyId, 'scim', 'create', null, $email, 'SCIM key '.$this->key($request)->prefix);
        if ($company !== null) {
            app(PlatformLimits::class)->noticeIfNear($company);
        }

        return $this->scim($this->resource($this->members($companyId)->where('users.id', $user->id)->firstOrFail()), 201);
    }

    public function replace(Request $request, int $id): JsonResponse
    {
        return $this->change($request, $id, $request->has('active') ? $request->boolean('active') : null, $request->input('displayName') ?? $request->input('name.formatted'));
    }

    public function patch(Request $request, int $id): JsonResponse
    {
        if (! in_array(self::PATCH, (array) $request->input('schemas', []), true)) {
            return $this->error(400, 'PatchOp schema required.', 'invalidSyntax');
        }

        $active = null;
        $name = null;

        foreach ((array) $request->input('Operations', []) as $op) {
            $path = strtolower((string) ($op['path'] ?? ''));
            $value = $op['value'] ?? null;

            if (strtolower((string) ($op['op'] ?? '')) !== 'replace' && strtolower((string) ($op['op'] ?? '')) !== 'add') {
                continue;
            }

            if ($path === 'active') {
                $active = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            } elseif ($path === 'displayname' || $path === 'name.formatted') {
                $name = (string) $value;
            } elseif ($path === '' && is_array($value)) {
                $active = array_key_exists('active', $value) ? filter_var($value['active'], FILTER_VALIDATE_BOOLEAN) : $active;
                $name = $value['displayName'] ?? ($value['name']['formatted'] ?? $name);
            }
        }

        return $this->change($request, $id, $active, $name);
    }

    public function destroy(Request $request, int $id): Response|JsonResponse
    {
        $result = $this->change($request, $id, false, null);

        return $result->getStatusCode() === 200 ? response()->noContent() : $result;
    }

    private function change(Request $request, int $id, ?bool $active, ?string $name): JsonResponse
    {
        $companyId = $this->company($request);
        $row = $this->members($companyId)->where('users.id', $id)->first();

        if ($row === null) {
            return $this->error(404, 'User not found.');
        }

        if ($active === false && app(Ownership::class)->isOwnerIn(User::query()->findOrFail($id), $companyId)) {
            return $this->error(400, 'The company super admin cannot be deactivated through SCIM.', 'mutability');
        }

        if ($active !== null && (bool) $row->cu_active !== $active) {
            DB::table('company_user')->where('company_id', $companyId)->where('user_id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
            PlatformEvent::write(null, $companyId, 'scim', $active ? 'activate' : 'deactivate', null, $row->email, 'SCIM key '.$this->key($request)->prefix);
        }

        // ⓘ নাম কেবল তখনই, যখন মানুষটি আর কোনো কোম্পানিতে নেই — অন্য কোম্পানির দেখা নাম এক কোম্পানির IdP বদলায় না
        if ($name !== null && trim($name) !== '' && DB::table('company_user')->where('user_id', $id)->where('company_id', '!=', $companyId)->doesntExist()) {
            User::query()->whereKey($id)->update(['name' => mb_substr(trim($name), 0, 120)]);
        }

        return $this->scim($this->resource($this->members($companyId)->where('users.id', $id)->firstOrFail()));
    }

    private function members(int $companyId): Builder
    {
        return DB::table('users')->join('company_user as cu', 'cu.user_id', '=', 'users.id')
            ->where('cu.company_id', $companyId)
            ->select(['users.id', 'users.name', 'users.email', 'users.is_active', 'users.created_at', 'users.updated_at', 'cu.is_active as cu_active']);
    }

    /** @return array<string, mixed> */
    private function resource(object $r): array
    {
        return [
            'schemas' => [self::USER],
            'id' => (string) $r->id,
            'userName' => $r->email,
            'displayName' => $r->name,
            'name' => ['formatted' => $r->name],
            'emails' => [['value' => $r->email, 'primary' => true, 'type' => 'work']],
            'active' => (bool) $r->is_active && (bool) $r->cu_active,
            'meta' => [
                'resourceType' => 'User',
                'created' => $r->created_at ? Carbon::parse($r->created_at)->toIso8601String() : null,
                'lastModified' => $r->updated_at ? Carbon::parse($r->updated_at)->toIso8601String() : null,
                'location' => url('/api/scim/v2/Users/'.$r->id),
            ],
        ];
    }

    private function key(Request $request): CompanyApiKey
    {
        return $request->attributes->get('company_api_key');
    }

    private function company(Request $request): int
    {
        return (int) $this->key($request)->company_id;
    }

    /** @param array<string, mixed> $body */
    private function scim(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Content-Type' => 'application/scim+json']);
    }

    private function error(int $status, string $detail, ?string $type = null): JsonResponse
    {
        return $this->scim(array_filter([
            'schemas' => ['urn:ietf:params:scim:api:messages:2.0:Error'],
            'status' => (string) $status,
            'scimType' => $type,
            'detail' => $detail,
        ]), $status);
    }
}
