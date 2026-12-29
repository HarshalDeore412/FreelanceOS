# FreelanceOS

A lightweight, team-ready freelance business management system built with PHP, MySQL, HTML, CSS and vanilla JavaScript.

## Product requirements

The approved product scope, architecture decisions, acceptance criteria and phased roadmap are maintained in [docs/PROJECT_REQUIREMENTS.md](docs/PROJECT_REQUIREMENTS.md). That document is the source of truth for future development.

## Approved stack
- PHP
- MySQL
- HTML5, CSS3 and vanilla JavaScript
- Standard PHP hosting; WSL is suitable for local development
- No mandatory paid APIs or hosted services

## Product direction

FreelanceOS is designed to manage the complete workflow:

**Lead → Client → Quotation → Project → Tasks and milestones → Invoice → Payment → Expenses → Reports**

Confirmed requirements:
- Team accounts with workspaces, roles and permissions.
- India and international billing, including INR and multiple currencies.
- Configurable Indian GST fields and international tax fields.
- PDF generation and browser printing for business documents.
- Data-first module pages with consistent modal forms.
- Responsive interface and low operating cost.

## Current prototype

The repository currently contains the first PHP/MySQL prototype:
- Initial administrator setup and sign-in.
- Dashboard with basic operational and billing metrics.
- Create/list screens for leads, clients, projects and tasks.
- CSV lead import foundation.
- Database tables for invoices, payments and expenses.
- Shared responsive UI and basic security helpers.

**Important:** The current prototype is not yet a complete team/workspace application. Workspace isolation, role-based permissions, full CRUD, quotations, complete invoicing, payment allocation, expenses, reporting and production hardening remain roadmap work. Do not treat the existing prototype as production-ready for multiple users or public hosting.

## Local setup (WSL)

1. Install PHP with PDO MySQL support, MySQL and Git.
2. Import `database/schema.sql` into MySQL.
3. Copy `config/config.example.php` to `config/config.php` and set local database credentials.
4. Run the project from its directory with `php -S 127.0.0.1:8000`.
5. Open `http://localhost:8000/setup.php` and create the first administrator.
6. Remove or disable `setup.php` after initial setup.
7. Open `http://localhost:8000/login.php`.

For local development only, keep the server bound to loopback. Before public hosting, implement and verify workspace authorization, HTTPS, secure session cookies, login throttling, protected uploads, backups and the production setup guard.

## Phase 0 local verification\n\nFollow [docs/PHASE_0_LOCAL_TESTS.md](docs/PHASE_0_LOCAL_TESTS.md) for repeatable WSL startup, installation, authentication, module, CSV-import, error-handling and database backup/restore checks. Phase 0 code changes are committed, but the local browser/database smoke tests must still be run in your WSL environment before Phase 0 can be signed off.\n\n## Development policy

- Follow the approved requirements and phase exit criteria in `docs/PROJECT_REQUIREMENTS.md`.
- Keep the stack lightweight: PHP, MySQL, HTML, CSS and vanilla JavaScript.
- Do not add frameworks or paid dependencies without approval.
- Test database migrations and workflows in WSL before considering a feature complete.
- Never commit `config/config.php`, credentials or other secrets.
