# Phase 0 — Local development, test and backup guide

This guide is for the current single-user prototype running locally in WSL. It is not a production deployment guide.

## 1. Start the application

From the WSL terminal:

```bash
cd /home/FreelanceOS
sudo service mysql start
php -v
php -m | grep -E 'PDO|pdo_mysql'
find . -name '*.php' -not -path './.git/*' -print0 | xargs -0 -n1 php -l
php -S 127.0.0.1:8000
```

Keep the terminal running while using the application. Open:

- Dashboard/login: http://localhost:8000/login.php
- First-time setup only: http://localhost:8000/setup.php

The local PHP server is bound to `127.0.0.1`, so it is intended for this computer only.

## 2. First-time setup

1. Confirm that the database has been imported from `database/schema.sql`.
2. Copy `config/config.example.php` to `config/config.php` if you have not already done so.
3. Enter the local MySQL connection details in `config/config.php`.
4. Open `/setup.php` and create the first administrator with a strong password.
5. After the administrator is created, `setup.php` blocks further setup because a user already exists. For additional protection, remove or rename the setup file from the local project after successful setup.
6. Sign in through `/login.php`.

Never commit `config/config.php` or database passwords to Git.

## 3. Phase 0 smoke-test checklist

Run these checks in the browser after pulling the latest changes. Use disposable sample records; do not use sensitive client information.

### Installation and authentication

- [ ] MySQL starts without errors.
- [ ] PHP reports the PDO and pdo_mysql extensions.
- [ ] The app opens without a blank page or PHP warning.
- [ ] First administrator can be created on a fresh database.
- [ ] Setup refuses to create a second administrator after one exists.
- [ ] Correct credentials sign in successfully.
- [ ] Incorrect credentials show a generic error without revealing whether the email exists.
- [ ] Sign out works.
- [ ] Visiting a protected page after sign out redirects to login.
- [ ] Refreshing a form and submitting it works; an expired/invalid CSRF token is rejected.

### Data screens

- [ ] Dashboard loads and its counts match the sample records.
- [ ] Add one lead, client, project and task.
- [ ] Required fields are enforced.
- [ ] Invalid email, negative amount and invalid date values are rejected.
- [ ] Project rows show the client name, not a numeric client ID.
- [ ] Task rows show the project name, not a numeric project ID.
- [ ] Each Add button opens its modal; the form is not permanently displayed on page load.
- [ ] Modal closes using Cancel, close button, Escape and backdrop click.
- [ ] Keyboard focus enters the modal and returns to the opener after closing.
- [ ] The pages remain usable at a narrow/mobile browser width.

### CSV lead import

- [ ] Download the sample CSV.
- [ ] Import it and confirm the success count.
- [ ] Import a CSV without a `name` column and confirm it is rejected.
- [ ] Try a row with an invalid email, amount or date and confirm it is skipped.
- [ ] Confirm the import limit and file-size limit are respected.

### Error handling

- [ ] Temporarily stop MySQL and reload the app; it should show a safe database error, not credentials or a stack trace.
- [ ] Restart MySQL and confirm the app works again.
- [ ] Check the PHP server terminal for diagnostic log messages.

## 4. Database backup

Create a private backup directory outside the Git repository:

```bash
mkdir -p ~/FreelanceOS-backups
chmod 700 ~/FreelanceOS-backups
sudo mysqldump --single-transaction --routines --triggers freelanceos > ~/FreelanceOS-backups/freelanceos-$(date +%F-%H%M%S).sql
```

Check that the backup is not empty:

```bash
ls -lh ~/FreelanceOS-backups/
```

Keep backups outside the repository. Do not upload them to a public GitHub repository.

## 5. Restore a backup

Restoring overwrites the current contents of the target database. Confirm the filename before running:

```bash
sudo mysql freelanceos < ~/FreelanceOS-backups/your-backup-file.sql
```

For a safer restore test, create a separate test database and restore the dump there instead of overwriting your working database.

## 6. Known limitations after Phase 0

Phase 0 stabilizes the existing prototype; it does not complete the product.

- The current data model is still single-workspace and is not safe for multiple teams.
- Full edit, archive/delete, search, filters and pagination are not yet implemented.
- Quotations, full invoice line items, payment allocations, expense workflows and PDF documents are not implemented.
- Dashboard billing totals are basic prototype figures, not accounting statements.
- There is no production-grade login throttling, password reset, invitation flow or role/permission system.
- No public hosting should be used for real client or financial data yet.

## 7. Before moving to Phase 1

Do not start workspace migration until the local smoke tests pass and a database backup has been created. Phase 1 will introduce workspaces, memberships and server-side authorization through a versioned migration; it must preserve existing records and include a rollback/restore plan.
