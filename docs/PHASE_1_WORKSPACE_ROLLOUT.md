# Phase 1 — Workspace foundation rollout

Phase 1 converts the single-user prototype into a workspace-scoped application. Do not use this build with public or sensitive client data until the isolation and permission tests are complete.

## Migration 001 — before you run it

**Prerequisites**
- Phase 0 browser and database smoke tests have passed.
- MySQL is running.
- At least one administrator exists in `users`.
- You are in the local WSL environment.
- You have a fresh SQL backup stored outside the Git repository.

Create a backup:

```bash
mkdir -p ~/FreelanceOS-backups
chmod 700 ~/FreelanceOS-backups
sudo mysqldump --single-transaction --routines --triggers freelanceos > ~/FreelanceOS-backups/freelanceos-before-phase1-$(date +%F-%H%M%S).sql
ls -lh ~/FreelanceOS-backups/
```

Check the backup file is present and non-empty before proceeding.

## Apply migration 001

From the repository root:

```bash
cd /home/FreelanceOS
mysql -u freelanceos_user -p -h 127.0.0.1 freelanceos < database/migrations/001_workspace_foundation.sql
```

Enter the local database password at the prompt. Do not paste it into chat.

**Important:** This is a one-time migration. Do not run it a second time. It creates a default workspace owned by the existing administrator, adds memberships and an audit-log table, then assigns every existing lead, client, project, task, invoice, payment and expense to that workspace. It does not delete or rewrite the business fields in those records.

If the migration reports an error, stop. Do not rerun it or manually remove tables/columns. Share the exact error text (not credentials) so the migration state can be inspected. If a restore is needed, restore the pre-migration backup.

## Verify the migration

Run:

```bash
mysql -u freelanceos_user -p -h 127.0.0.1 freelanceos
```

Then:

```sql
SHOW TABLES;
SELECT id, name, owner_user_id FROM workspaces;
SELECT workspace_id, user_id, role, status FROM workspace_memberships;
SELECT 'leads' AS table_name, COUNT(*) AS total, COUNT(workspace_id) AS scoped FROM leads
UNION ALL SELECT 'clients', COUNT(*), COUNT(workspace_id) FROM clients
UNION ALL SELECT 'projects', COUNT(*), COUNT(workspace_id) FROM projects
UNION ALL SELECT 'tasks', COUNT(*), COUNT(workspace_id) FROM tasks
UNION ALL SELECT 'invoices', COUNT(*), COUNT(workspace_id) FROM invoices
UNION ALL SELECT 'payments', COUNT(*), COUNT(workspace_id) FROM payments
UNION ALL SELECT 'expenses', COUNT(*), COUNT(workspace_id) FROM expenses;
SELECT version, applied_at FROM schema_migrations;
EXIT;
```

For each table, `total` must equal `scoped`. Your existing user should have one active `owner` membership.

## Phase 1 implementation sequence

1. Database workspace and membership migration.
2. Active workspace and membership context in the shared bootstrap.
3. Central role/permission helpers and workspace-scoped queries.
4. Scope dashboard and all existing data modules.
5. Team management UI with safe member activation/deactivation and role changes.
6. Activity logging for important create/update/archive and membership actions.
7. Two-workspace isolation and role-permission acceptance tests.

Do not invite real team members until the isolation tests pass.

## Initial permission policy

| Role | Read business data | Create/update business data | Delete/archive | Manage team/workspace |
|---|---:|---:|---:|---:|
| Owner | Yes | Yes | Yes | Yes |
| Administrator | Yes | Yes | Yes | Yes |
| Manager | Yes | Yes | Limited | No |
| Team Member | Assigned/operational access | Limited operational access | No | No |
| Read-only | Yes | No | No | No |

The exact record-level assignment rules will be enforced as the relevant assignment features are introduced. Hiding a button is not authorization; every state-changing PHP request must perform a server-side permission check.

## Phase 1 exit criteria

- Existing data remains visible in the original workspace.
- A second workspace cannot read or change the first workspace's records.
- All module reads and writes enforce workspace membership and permissions.
- Team membership and role changes are auditable.
- Owner, administrator, manager, member and read-only access tests pass.
