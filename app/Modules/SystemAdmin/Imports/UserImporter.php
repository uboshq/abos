<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Imports;

use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Contracts\SetsItsOwnRowLimit;
use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Core\Support\RoleLabel;
use App\Models\Branch;
use App\Modules\SystemAdmin\Http\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * ⭐ Many users from one file (platform and system admin plan of 15 Dec 2026, step B: "Excel-এ অনেক ব্যবহারকারী"; 30 Dec 2026).
 *
 * ⛔ Not one rule of its own about who may be given what: every row goes through the user screen's own checks
 *   ([[UserController::vet()]], [[UserController::add()]]) - roles within the giver's own power, branches within their own reach,
 *   one login for one mobile, the plan's number of people.
 * ⛔ No password in the file: a spreadsheet of passwords travels by mail and stays in a downloads folder. A new person gets a random
 *   one nobody has seen, and comes in by the invitation link on their page or by "forgot password".
 * ⛔ The owner's role is never given here - that is a hand-over, with its own page.
 */
final class UserImporter implements Importer, ImportNeedsKeys, SetsItsOwnRowLimit
{
    /** @var array<string, true> what earlier rows of the same file already took */
    private array $taken = [];

    public function __construct(private readonly UserController $users) {}

    public static function requiredPermissions(): array
    {
        return ['system_admin.user.manage'];
    }

    public static function maxRows(): int
    {
        return 300;
    }

    public static function label(): string
    {
        return 'system_admin::import.users';
    }

    /** @return array<string, array{label: string, required: bool}> */
    public static function columns(): array
    {
        return [
            'name' => ['label' => 'system_admin::import.col_name', 'required' => true],
            'email' => ['label' => 'system_admin::import.col_email', 'required' => true],
            'role' => ['label' => 'system_admin::import.col_role', 'required' => true],
            'mobile' => ['label' => 'system_admin::import.col_mobile', 'required' => false],
            'login_id' => ['label' => 'system_admin::import.col_login_id', 'required' => false],
            'branch' => ['label' => 'system_admin::import.col_branch', 'required' => false],
            'only_branch' => ['label' => 'system_admin::import.col_only_branch', 'required' => false],
            'language' => ['label' => 'system_admin::import.col_language', 'required' => false],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        [$input, $errors] = $this->read($row);

        foreach (['email', 'mobile', 'login_id'] as $own) {
            $value = mb_strtolower((string) ($input[$own] ?? ''));

            if ($value === '') {
                continue;
            }
            if (isset($this->taken[$own.':'.$value])) {
                $errors[] = __('system_admin::import.twice_in_file', ['value' => $value]);
            }
            $this->taken[$own.':'.$value] = true;
        }

        if ($errors !== []) {
            return $errors;
        }

        try {
            $this->users->vet($this->request($input));
        } catch (ValidationException $refused) {
            return array_values(array_unique(array_merge(...array_values($refused->errors()))));
        }

        return [];
    }

    /** @param  array<string, string>  $row */
    public function import(array $row): void
    {
        $this->users->add($this->request($this->read($row)[0]));
    }

    /**
     * @param  array<string, string>  $row
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function read(array $row): array
    {
        $cell = fn (string $key): string => trim((string) ($row[$key] ?? ''));
        $company = (int) CompanyContext::id();
        $errors = $roles = [];

        // a role by the name on the screen, in either language, or by its own name
        $known = [];
        foreach (Role::query()->where('company_id', $company)->pluck('name') as $name) {
            $known[mb_strtolower((string) $name)] = $known[mb_strtolower(RoleLabel::for((string) $name))] = (string) $name;
        }
        foreach (preg_split('/\s*[,;]\s*/u', $cell('role'), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $typed) {
            $name = $known[mb_strtolower($typed)] ?? null;

            if ($name === null) {
                $errors[] = __('system_admin::import.no_role', ['role' => $typed]);
            } elseif ($name === PermissionSyncer::SUPER_ADMIN_ROLE) {
                $errors[] = __('system_admin::import.not_the_owner');
            } else {
                $roles[] = $name;
            }
        }

        $branch = null;
        if ($cell('branch') !== '') {
            $branch = Branch::query()->where('company_id', $company)->where('code', $cell('branch'))->value('id');

            if ($branch === null) {
                $errors[] = __('system_admin::import.no_branch', ['code' => $cell('branch')]);
            }
        }

        $only = self::yes($cell('only_branch'));
        if ($only === null) {
            $errors[] = __('system_admin::import.yes_or_no', ['value' => $cell('only_branch')]);
        } elseif ($only && $cell('branch') === '') {
            $errors[] = __('system_admin::import.only_needs_branch');
        }

        $language = mb_strtolower($cell('language')) ?: 'bn';

        return [[
            'name' => $cell('name'),
            'email' => mb_strtolower($cell('email')),
            'login_id' => mb_strtolower($cell('login_id')) ?: null,
            'mobile' => $cell('mobile') ?: null,
            'locale' => match ($language) {
                'bangla', 'বাংলা' => 'bn',
                'english', 'ইংরেজি' => 'en',
                default => $language,
            },
            'is_active' => '1',
            'roles' => array_values(array_unique($roles)),
            'companies' => [$company],
            'default_branch' => $branch === null ? [] : [$company => (int) $branch],
            'branch_scope' => $branch === null || $only !== true ? [] : [$company => [(int) $branch]],
        ], $errors];
    }

    private static function yes(string $typed): ?bool
    {
        return match (mb_strtolower($typed)) {
            '', 'no', 'n', '0', 'না' => false,
            'yes', 'y', '1', 'হ্যাঁ' => true,
            default => null,
        };
    }

    /** @param  array<string, mixed>  $input */
    private function request(array $input): Request
    {
        $password = Str::password(40);
        $request = Request::create('/', 'POST', [...$input, 'password' => $password, 'password_confirmation' => $password]);
        $request->attributes->set(UserController::MADE_HERE, true);
        $request->setUserResolver(fn () => auth()->user());

        return $request;
    }
}
