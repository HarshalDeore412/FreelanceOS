# Phase 1 — Workspace authorization and isolation test

The initial workspace migration is already applied to the local database. This guide tests the next application-code layer.

## Pull the application changes

```bash
cd /home/FreelanceOS
git pull origin main
find . -name '*.php' -not -path './.git/*' -print0 | xargs -0 -n1 php -l
```

All PHP files must report `No syntax errors detected`. If any file fails lint, stop and share the exact output.

## Start and verify the app

```bash
sudo service mysql start
php -S 127.0.0.1:8000
```

Open `http://localhost:8000`, sign in, and confirm:
- Dashboard loads and displays the workspace name.
- Existing lead and client records are still visible.
- Projects and tasks pages load.
- Add Lead and CSV Import still work.
- Add Client still works.
- Add Project only offers clients from this workspace.
- Add Task only offers projects from this workspace.
- New records appear in the expected list.

## Verify workspace scope in SQL

In a second terminal:

```bash
mysql -u freelanceos_user -p -h 127.0.0.1 freelanceos
```

Run:

```sql
SELECT id, name, owner_user_id FROM workspaces;
SELECT workspace_id, user_id, role, status FROM workspace_memberships;

SELECT workspace_id, COUNT(*) AS lead_count FROM leads GROUP BY workspace_id;
SELECT workspace_id, COUNT(*) AS client_count FROM clients GROUP BY workspace_id;
SELECT workspace_id, COUNT(*) AS project_count FROM projects GROUP BY workspace_id;
SELECT workspace_id, COUNT(*) AS task_count FROM tasks GROUP BY workspace_id;

SELECT workspace_id, actor_user_id, action, entity_type, description, created_at
FROM activity_logs
ORDER BY id DESC
LIMIT 20;
EXIT;
```

The records you create should have `workspace_id = 1`, and create/import actions should appear in `activity_logs`.

## Permission behaviour currently implemented

- Owner and Administrator: view, create, update, delete, team administration and workspace administration permissions.
- Manager: view, create and update.
- Team Member: view, create and update (record assignment restrictions will be added with assignment workflows).
- Read-only: view only.

The current prototype has create/list workflows only for leads, clients, projects and tasks. Create controls are hidden for read-only users, and server-side permission checks reject their create/import POST requests. Do not treat the not-yet-built edit/delete/team screens as implemented just because their permission names exist.

## Important security limitation

The dashboard and current CRUD module reads/writes are now workspace-scoped. The app is still in development: full role testing, team administration, cross-workspace adversarial tests, billing module screens, and production security review remain outstanding. Do not expose this application to the public internet or use it for sensitive client records yet.

## Report back

Send:
1. The PHP lint output.
2. Whether the dashboard and all four modules load.
3. Whether you can see your existing lead/client.
4. Whether adding a test lead/client works.
5. The SQL output for the workspace membership and activity log queries.

Never send passwords, database configuration files or real client data.


## Team management follow-up

Team administration is now available at `team.php` for Owner and Administrator roles. Follow [PHASE_1_TEAM_MANAGEMENT_TESTS.md](PHASE_1_TEAM_MANAGEMENT_TESTS.md) to test adding members, role changes, activation/deactivation and administrator boundaries.

Team members are created directly; no invitation email is sent. New accounts receive a randomly generated temporary password shown once to the workspace administrator. Password change/reset and workspace switching are not implemented yet.


The team-account security flow also requires one-time migration `002_forced_password_change.sql`. Follow the backup and migration instructions in [PHASE_1_TEAM_MANAGEMENT_TESTS.md](PHASE_1_TEAM_MANAGEMENT_TESTS.md) before testing newly created team accounts.
