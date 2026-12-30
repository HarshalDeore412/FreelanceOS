# CRUD and lead-to-client conversion

## Included
- Create, view, edit and delete actions for leads, clients, projects and tasks.
- Add/edit forms remain in popup modals; the register stays visible when opening a module.
- All updates and deletes are scoped to the active workspace and checked server-side against the user's role.
- Activity log entries are written for create, update, delete, import and lead conversion.
- Client records cannot be deleted while projects or invoices reference them.
- Project records cannot be deleted while tasks, invoices or expenses reference them.
- Lead conversion creates a client using the lead's contact/business details, keeps the lead record, marks it Won, and records the linked client ID and conversion time.
- Conversion is protected against duplicate attempts and checks for an existing client with the same email in the workspace.
- Conversion does not create a project or invoice automatically.

## Migration 009

Migration 009 adds nullable conversion tracking columns to leads. Existing leads are not converted or modified.

Before running, take a backup and confirm the file is non-empty:

```bash
cd /home/FreelanceOS
mkdir -p ~/FreelanceOS-backups
sudo mysqldump --single-transaction --no-tablespaces freelanceos > ~/FreelanceOS-backups/freelanceos-before-migration009.sql
ls -lh ~/FreelanceOS-backups/freelanceos-before-migration009.sql
```

Only after confirming the backup, apply the migration exactly once:

```bash
sudo mysql < database/migrations/009_lead_client_conversion.sql
sudo mysql freelanceos -e "SELECT version FROM schema_migrations WHERE version='009_lead_client_conversion'; SHOW COLUMNS FROM leads LIKE 'converted_client_id'; SHOW COLUMNS FROM leads LIKE 'converted_at';"
```

Do not run migration 009 again if its version is already recorded.

## Pull and lint

```bash
cd /home/FreelanceOS
git pull origin main
find . -name '*.php' -not -path './.git/*' -print0 | xargs -0 -n1 php -l
php tests/billing_calculation_test.php
```

## Browser acceptance checks

1. Open Leads, edit a test lead, save, and verify the updated values.
2. Convert a lead that has a unique email; verify the client appears under Clients and the lead remains marked Converted/Won.
3. Try converting the same lead again; it must be blocked.
4. Try converting a lead whose email already belongs to a client; it must be blocked with a clear message.
5. Add, edit and delete a test lead.
6. Add, edit and delete a test client that has no project or invoice references.
7. Add, edit and delete a test project that has no tasks, invoices or expenses.
8. Add, edit and delete a test task.
9. Confirm deleting a client/project with dependent records is blocked.
10. Confirm a read-only user cannot create, edit, delete or convert records.

Use test records only. Do not send passwords or real client data in screenshots/logs.
