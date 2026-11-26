# Accounts module (user accounts)

Staff login accounts for the admin panel. Code: `app/Modules/Accounts/`, screen **Settings → User accounts**.

## Data
- **users**: username (login, unique), full name, email (optional, unique), password (hashed), **is_active**, **last_login_at**. Audited (password, remember token and last sign-in are never written to the audit log).
- Roles come from spatie/laravel-permission (`model_has_roles`); one account can have several roles.
- **employees.user_id** links an account to its HR employee record (one account per employee).

## Rules (AccountService)
- An account needs **at least one role**; without one it can't sign in.
- Username: 3-50 letters, numbers, dashes or underscores. Password: at least 8 characters, typed twice.
- **Deactivate instead of delete**: deactivated accounts can't sign in, but stay so audit entries keep their names. Accounts can't be deleted.
- Only a **super admin** can give or remove the Super Admin role, or edit a super admin's account.
- You can't deactivate your own account or remove your own Super Admin role, and the **last active super admin** can't be deactivated or demoted.
- **Reset password**: an admin sets a new password and tells the user, who can change it on their profile. Logged as `password_reset` (without the password); "remember me" sessions are cleared.
- Role changes are logged (`sync` audit event with old and new roles).
- Sign-ins update "Last sign-in" (not logged).

## Permissions
`accounts.manage`: open User accounts, create/edit accounts, reset passwords, deactivate. No role has it by default; super admins always can. To let e.g. the HR officer manage accounts, give their account or role this permission.

## Screens
- **Settings → User accounts**: list (username, name, email, roles, employee no., active, last sign-in; filter by role and active; search), **New account**, Edit, Reset password, Deactivate / Activate.
- Account form: username, full name, email, HR employee record, active toggle (edit), password + confirm (create), roles with what each role can do.

## Also
- `php artisan pwc:create-user` still creates accounts from the command line (e.g. the first admin).
