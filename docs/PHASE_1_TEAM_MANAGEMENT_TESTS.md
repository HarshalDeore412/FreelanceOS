# Phase 1 — Team management test

## Pull the latest changes

```bash
cd /home/FreelanceOS
git pull origin main
find . -name '*.php' -not -path './.git/*' -print0 | xargs -0 -n1 php -l
```

All PHP files must pass lint before browser testing.

## Apply the password-security migration

The team feature creates new accounts with a random one-time temporary password. Migration 002 adds a flag that forces the new member to replace it on first sign-in.

First make a fresh database backup:

```bash
mysqldump -u freelanceos_user -p -h 127.0.0.1 freelanceos > ~/FreelanceOS-backups/freelanceos-before-phase1-migration002.sql
```

Then apply the migration once:

```bash
cd /home/FreelanceOS
mysql -u freelanceos_user -p -h 127.0.0.1 freelanceos < database/migrations/002_forced_password_change.sql
```

Do not run this migration a second time. Confirm it was recorded:

```sql
USE freelanceos;
SELECT version, applied_at FROM schema_migrations ORDER BY applied_at;
SHOW COLUMNS FROM users LIKE 'must_change_password';
```


## Test as the workspace owner

1. Sign in with the existing owner account.
2. Open **Team** from the sidebar.
3. Confirm the current owner is listed and cannot be edited or deactivated.
4. Add a test member using an email address you control but that is not already registered in this installation.
5. Choose the **Read-only** role for the first test.
6. After saving, copy the temporary password shown on screen. It is displayed only once; store it securely for this local test.
7. Confirm the new member appears as Active with the Read-only role.
8. Sign out and sign in using the new member account in a separate browser profile/private window. The new member must be redirected to Change your password before they can access the workspace.
9. Confirm the member can view the dashboard and existing workspace records but cannot see Add/Import controls.
10. Try opening `team.php` directly as the read-only member. Access must be denied.

Do not use a real client's data for testing. Do not publish the temporary password or expose the local server to the internet.

## Test role changes

1. Sign back in as the owner.
2. Change the test member from Read-only to Team member and save.
3. Sign in as that member and confirm create controls become available.
4. Change the member back to Read-only.
5. Deactivate the test member.
6. Confirm that the member cannot access the workspace after signing in again (an already-open session must also be denied on its next protected request).
7. Reactivate the member from the owner account.

## Administrator boundaries

If you create a separate Administrator test account:
- Administrator can add members and manage Manager, Team member and Read-only roles.
- Administrator cannot assign the Administrator role.
- Administrator cannot modify another Administrator or the Owner.
- Only the Owner can assign or modify Administrator access.
- The Owner role cannot be assigned from this screen or transferred here.

## Database verification

```sql
USE freelanceos;

SELECT wm.workspace_id, u.name, u.email, wm.role, wm.status, wm.joined_at
FROM workspace_memberships wm
JOIN users u ON u.id = wm.user_id
ORDER BY wm.workspace_id, wm.id;

SELECT workspace_id, actor_user_id, action, entity_type, entity_id, description, created_at
FROM activity_logs
WHERE entity_type = 'workspace_member'
ORDER BY id DESC
LIMIT 20;
```

The add, role-change and activation/deactivation actions should be recorded against the active workspace.

## Current limitations

- Team members are created directly, not emailed an invitation. For a new account, a random temporary password is shown once to the owner for secure manual handoff.
- A password-change screen is available, and newly created accounts must change their temporary password at first sign-in. Self-service password reset is not implemented yet.
- Workspace switching and workspace creation UI are not implemented yet.
- Team members currently share the existing workspace-level operational record permissions; project/task assignment restrictions and granular financial permissions are future work.
- Do not expose this application publicly or use it for sensitive client records until the remaining security and isolation tests pass.
