<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Events\AuditCustom;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff login accounts: create, edit, roles, password reset, deactivate.
 * Role changes and password resets are written to the audit log.
 */
class AccountService
{
    /** @var array<string, array<string, array<int, string>>> rolePages() per set of roles, for this instance */
    private array $rolePagesCache = [];

    /** @var array<string, string> role => what it can do (shown on the account form) */
    public const ROLE_DESCRIPTIONS = [
        'super_admin' => 'Everything, including user accounts',
        'school_head' => 'View students, registrar and HR; approve leave',
        'registrar' => 'Students, enrollment, grades, curricula, class programs, documents',
        'teacher' => 'Sign in to the Faculty Portal. Link an employee record to work with assigned classes. In Administration: own leave, payslips and supply requests only.',
        'employee' => 'Staff self-service in Administration: own leave, payslips and supply requests (same as a teacher there). Link an employee record.',
        'cashier' => 'View students and enrollments',
        'accountant' => 'View students and enrollments',
        'hr_officer' => 'Employee records, contracts, leave, and attendance',
        'payroll_officer' => 'View employees; import attendance',
        'warehouse_custodian' => 'Maintain warehouse stock, approve and issue department requests, request replenishment, and receive purchase order deliveries',
        'procurement_officer' => 'Review purchase requests, compare supplier quotations, and create purchase orders',
    ];

    /** @return array<string, string> role name => label for the role checkboxes the actor may assign */
    public function assignableRoles(User $actor): array
    {
        return Role::query()->orderBy('id')->pluck('name')
            ->reject(fn (string $name) => $name === 'super_admin' && ! $actor->hasRole('super_admin'))
            ->mapWithKeys(fn (string $name) => [$name => self::roleLabel($name)])
            ->all();
    }

    /** "hr_officer" => "HR Officer" */
    public static function roleLabel(string $name): string
    {
        return str($name)->replace('_', ' ')->title()->replaceMatches('/^Hr\b/', 'HR')->value();
    }

    /**
     * @param  array{username: string, name?: string, email?: ?string, password: string, is_active?: bool}  $data
     * @param  array<int, string>  $roles
     * @param  array<int, string>  $pages  page keys given directly, besides the roles' pages
     * @param  array<int, string>  $excluded  role pages left out for this user
     */
    public function create(User $actor, array $data, array $roles, ?int $employeeId = null, array $pages = [], array $excluded = []): User
    {
        $this->checkRoles($actor, $roles, null, $pages);
        $this->checkPages($actor, $pages, null);

        return DB::transaction(function () use ($data, $roles, $employeeId, $pages, $excluded) {
            $user = User::query()->create([
                'username' => trim($data['username']),
                'name' => $employeeId === null
                    ? ($data['name'] ?? trim($data['username']))
                    : Employee::query()->lockForUpdate()->findOrFail($employeeId)->full_name,
                'email' => ($data['email'] ?? null) ?: null,
                'password' => $data['password'],
                'is_active' => $data['is_active'] ?? true,
            ]);

            $user->auditSync('roles', Role::query()->whereIn('name', $roles)->pluck('id')->all());
            $this->syncPages($user, $pages);
            $this->syncExcluded($user, $roles, $excluded);
            $this->linkEmployee($user, $employeeId);

            return $user;
        });
    }

    /**
     * @param  array{username: string, name?: string, email?: ?string, is_active?: bool}  $data
     * @param  array<int, string>  $roles
     * @param  array<int, string>|null  $pages  page keys given to this user directly; null = unchanged
     * @param  array<int, string>|null  $excluded  role pages left out for this user; null = unchanged
     */
    public function update(User $actor, User $user, array $data, array $roles, ?int $employeeId = null, ?array $pages = null, ?array $excluded = null): User
    {
        $pages ??= $this->pagesOf($user);
        $this->checkRoles($actor, $roles, $user, $pages);
        $this->checkPages($actor, $pages, $user);
        if (array_key_exists('is_active', $data) && ! $data['is_active']) {
            $this->checkCanDeactivate($actor, $user, 'is_active');
        }

        return DB::transaction(function () use ($user, $data, $roles, $employeeId, $pages, $excluded) {
            $user->fill([
                'username' => trim($data['username']),
                ...(array_key_exists('name', $data) ? ['name' => $data['name']] : []),
                'email' => ($data['email'] ?? null) ?: null,
                ...(array_key_exists('is_active', $data) ? ['is_active' => (bool) $data['is_active']] : []),
            ])->save();

            $ids = Role::query()->whereIn('name', $roles)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $current = $user->roles()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($ids !== $current) {
                $user->auditSync('roles', $ids);
                $user->unsetRelation('roles');
            }

            $this->syncPages($user, $pages);
            $this->syncExcluded($user, $roles, $excluded ?? $user->excluded_pages ?? []);
            $this->linkEmployee($user, $employeeId);

            return $user->refresh();
        });
    }

    /** Set a new password (the user can change it later on their profile). Logged without the password. */
    public function resetPassword(User $user, string $password): void
    {
        $user->auditEvent = 'password_reset';
        $user->isCustomEvent = true;
        $user->auditCustomOld = [];
        $user->auditCustomNew = ['password' => 'changed'];

        $user->forceFill(['password' => $password, 'remember_token' => null])->saveQuietly();
        event(new AuditCustom($user));

        $user->isCustomEvent = false;
        $user->auditEvent = null;
    }

    public function setActive(User $actor, User $user, bool $active): void
    {
        if (! $active) {
            $this->checkCanDeactivate($actor, $user, 'user');
        }

        $user->forceFill(['is_active' => $active, ...($active ? [] : ['remember_token' => null])])->save();
    }

    public function setValidity(User $actor, User $user, array $data): void
    {
        $dates = Validator::validate($data, [
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', ...(! empty($data['valid_from']) ? ['after_or_equal:valid_from'] : [])],
        ]);

        DB::transaction(function () use ($actor, $user, $dates): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if ($account->is($actor) || $account->hasRole('super_admin')) {
                throw ValidationException::withMessages(['account_id' => 'Select another staff account. Super admins use the account activation setting.']);
            }

            $account->forceFill(['valid_from' => $dates['valid_from'] ?? null, 'valid_until' => $dates['valid_until'] ?? null])->save();
        });
    }

    /** Record the last sign-in time without an audit entry. */
    public function recordLogin(User $user): void
    {
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    /** @return array<string, string> page key => label, for the pages the actor may give */
    public function assignablePages(User $actor): array
    {
        return collect(PageAccess::pages())
            ->reject(fn (array $page, string $key) => $key === 'accounts.users' && ! $actor->hasRole('super_admin'))
            ->map(fn (array $page) => $page[0])
            ->all();
    }

    /** @return array<int, string> page keys given to the user directly (not through a role) */
    public function pagesOf(User $user): array
    {
        $direct = $user->getDirectPermissions()->pluck('name');

        return collect(array_keys(PageAccess::pages()))
            ->filter(fn (string $key) => $direct->contains(PageAccess::permission($key)))
            ->values()
            ->all();
    }

    /**
     * Pages the given roles open (super admin opens everything without page permissions, so none).
     *
     * @param  array<int, string>  $roles
     * @return array<string, array<int, string>> page key => labels of the roles that open it
     */
    public function rolePages(array $roles): array
    {
        sort($roles);
        $cacheKey = implode(',', $roles);
        if (isset($this->rolePagesCache[$cacheKey])) {
            return $this->rolePagesCache[$cacheKey];
        }
        $out = [];
        $pageKeys = array_keys(PageAccess::pages());
        foreach (Role::query()->whereIn('name', $roles)->with('permissions')->orderBy('id')->get() as $role) {
            $names = $role->permissions->pluck('name')->flip();
            foreach ($pageKeys as $key) {
                if ($names->has(PageAccess::permission($key))) {
                    $out[$key][] = self::roleLabel($role->name);
                }
            }
        }

        return $this->rolePagesCache[$cacheKey] = $out;
    }

    /**
     * Pages ticked for the user on the account form: their roles' pages not left out, and the pages given directly.
     *
     * @return array<int, string>
     */
    public function tickedPages(User $user): array
    {
        $fromRoles = array_diff(array_keys($this->rolePages($user->roles()->pluck('name')->all())), $user->excluded_pages ?? []);

        return array_values(array_unique([...$fromRoles, ...$this->pagesOf($user)]));
    }

    /**
     * Splits the pages ticked on the form into the pages to give directly and the role pages to leave out.
     *
     * @param  array<int, string>  $roles
     * @param  array<int, string>  $ticked
     * @return array{pages: array<int, string>, excluded: array<int, string>}
     */
    public function splitTickedPages(array $roles, array $ticked): array
    {
        $fromRoles = array_keys($this->rolePages($roles));

        return ['pages' => array_values(array_diff($ticked, $fromRoles)), 'excluded' => array_values(array_diff($fromRoles, $ticked))];
    }

    /** @return array<string, array<int, string>> page key => names of the user's roles that already open it */
    public function pagesFromRoles(User $user): array
    {
        $out = [];
        $pageKeys = array_keys(PageAccess::pages());
        foreach ($user->roles()->with('permissions')->get() as $role) {
            foreach ($pageKeys as $key) {
                if ($role->permissions->contains('name', PageAccess::permission($key))) {
                    $out[$key][] = self::roleLabel($role->name);
                }
            }
        }

        return $out;
    }

    /**
     * The user's direct permissions become exactly: each chosen page + the permissions that page needs.
     *
     * @param  array<int, string>  $pages
     */
    private function syncPages(User $user, array $pages): void
    {
        $catalog = PageAccess::pages();
        $names = collect($pages)
            ->flatMap(fn (string $key) => [PageAccess::permission($key), ...$catalog[$key][3]])
            ->unique()
            ->values();

        $ids = Permission::query()->whereIn('name', $names)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $current = $user->permissions()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        if ($ids !== $current) {
            $user->auditSync('permissions', $ids);
            $user->unsetRelation('permissions');
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /**
     * Keeps only role pages of the user's roles in the left-out list (audited with the user).
     *
     * @param  array<int, string>  $roles
     * @param  array<int, string>  $excluded
     */
    private function syncExcluded(User $user, array $roles, array $excluded): void
    {
        $keep = array_values(array_intersect(array_keys($this->rolePages($roles)), $excluded));
        sort($keep);
        if ($keep !== ($user->excluded_pages ?? [])) {
            $user->forceFill(['excluded_pages' => $keep === [] ? null : $keep])->save();
        }
    }

    /** @param  array<int, string>  $pages */
    private function checkPages(User $actor, array $pages, ?User $user): void
    {
        $unknown = array_diff($pages, array_keys(PageAccess::pages()));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['pages' => 'Unknown page: '.implode(', ', $unknown).'.']);
        }

        $had = $user ? in_array('accounts.users', $this->pagesOf($user), true) : false;
        if ($had !== in_array('accounts.users', $pages, true) && ! $actor->hasRole('super_admin')) {
            throw ValidationException::withMessages(['pages' => 'Only a super admin can give or remove the User accounts page.']);
        }
    }

    /**
     * @param  array<int, string>  $roles
     * @param  array<int, string>  $pages
     */
    private function checkRoles(User $actor, array $roles, ?User $user, array $pages = []): void
    {
        if ($roles === [] && $pages === []) {
            throw ValidationException::withMessages(['roles' => 'Choose a role or at least one page; an account without either cannot sign in.']);
        }

        $unknown = array_diff($roles, Role::query()->pluck('name')->all());
        if ($unknown !== []) {
            throw ValidationException::withMessages(['roles' => 'Unknown role: '.implode(', ', $unknown).'.']);
        }

        $hadSuper = $user?->hasRole('super_admin') ?? false;
        $wantsSuper = in_array('super_admin', $roles, true);
        if ($hadSuper !== $wantsSuper && ! $actor->hasRole('super_admin')) {
            throw ValidationException::withMessages(['roles' => 'Only a super admin can give or remove the Super Admin role.']);
        }

        if ($user && $hadSuper && ! $wantsSuper) {
            if ($user->is($actor)) {
                throw ValidationException::withMessages(['roles' => 'You cannot remove your own Super Admin role.']);
            }
            $this->checkNotLastSuperAdmin($user, 'roles');
        }
    }

    private function checkCanDeactivate(User $actor, User $user, string $field): void
    {
        if ($user->is($actor)) {
            throw ValidationException::withMessages([$field => 'You cannot deactivate your own account.']);
        }
        if ($user->hasRole('super_admin')) {
            $this->checkNotLastSuperAdmin($user, $field);
        }
    }

    private function checkNotLastSuperAdmin(User $user, string $field): void
    {
        $others = User::role('super_admin')->where('users.id', '!=', $user->id)->where('is_active', true)->exists();
        if (! $others) {
            throw ValidationException::withMessages([$field => 'This is the only active super admin account.']);
        }
    }

    /** Link the account to an HR employee record (one account per employee). */
    private function linkEmployee(User $user, ?int $employeeId): void
    {
        $current = $user->employee()->first();
        if ($current?->id === $employeeId) {
            return;
        }

        if ($employeeId) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employeeId);
            if ($employee->user_id && $employee->user_id !== $user->id) {
                throw ValidationException::withMessages(['employee_id' => "{$employee->full_name} already has a login account."]);
            }
        }

        $current?->forceFill(['user_id' => null])->save();
        if (isset($employee)) {
            $employee->forceFill(['user_id' => $user->id])->save();
        }
        $user->unsetRelation('employee');
    }
}
