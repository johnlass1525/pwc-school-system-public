# Accounts module (user accounts)

Staff login accounts for the admin panel. Code: `app/Modules/Accounts/`, screen **Settings → User accounts**.

## Data
- **users**: username (login, unique), full name, email (optional, unique), password (hashed), **is_active**, **last_login_at**. Audited (password, remember token and last sign-in are never written to the audit log).
- Roles come from spatie/laravel-permission (`model_has_roles`); one account can have several roles.
- **employees.user_id** links an account to its HR employee record (one account per employee).

## Rules (AccountService)
- An account needs **a role or at least one page**; without either it can't sign in.
- Username: 3-50 letters, numbers, dashes or underscores. Password: at least 8 characters, typed twice.
- **Deactivate instead of delete**: deactivated accounts can't sign in, but stay so audit entries keep their names. Accounts can't be deleted.
- Only a **super admin** can give or remove the Super Admin role, or edit a super admin's account.
- You can't deactivate your own account or remove your own Super Admin role, and the **last active super admin** can't be deactivated or demoted.
- **Reset password**: an admin sets a new password and tells the user, who can change it on their profile. Logged as `password_reset` (without the password); "remember me" sessions are cleared.
- Role changes are logged (`sync` audit event with old and new roles).
- Sign-ins update "Last sign-in" (not logged).

## Page access (per user)
Every page in the panel needs its own permission `page.<key>` (list: `app/Modules/Accounts/Support/PageAccess.php`). The **Page access** section of the account form lists the pages grouped like the sidebar; tick the pages the user may open.
- A ticked page is **fully usable**: the user also gets the permissions that page needs (e.g. Enrollments gives registrar.view + registrar.enroll; Class programs and Sections give registrar.setup; Employees gives hr.manage, so pay and IDs too). Unticking a page removes them again. Leave requests has two entries: file own leave, and approve others.
- An account may have only pages (no role), only roles, or both. A **role** opens every page of its modules (RolesAndPermissionsSeeder::ROLE_PAGES) with the role's own abilities; pages given directly add to that, and the form shows "Also opened by role: …" for pages a role already opens.
- Caveat: abilities are per module, not per page. A user with a role that opens e.g. Curricula (view only) who is also given Class programs (which gives registrar.setup) can then edit curricula too. For strict page-only access, give pages without a role.
- **Super Admin ignores page access** (sees everything).
- Only a super admin can give the User accounts page. Account managers can't edit their own account.
- Changes are audited (`sync` on permissions).
- Sidebar items and URLs of pages the user doesn't have are hidden / return 403. The dashboard is open to everyone who can sign in.

## Permissions
`accounts.manage` (+ page `accounts.users`): open User accounts, create/edit accounts, reset passwords, deactivate. No role has it by default; super admins always can. To let e.g. the HR officer manage accounts, give their account or role this permission.

## Screens
- **Settings → User accounts**: list (username, name, email, roles, employee no., active, last sign-in; filter by role and active; search), **New account**, Edit, Reset password, Deactivate / Activate.
- Account form: username, full name, email, HR employee record, active toggle (edit), password + confirm (create), roles with what each role can do.

## Also
- `php artisan pwc:create-user` still creates accounts from the command line (e.g. the first admin).
