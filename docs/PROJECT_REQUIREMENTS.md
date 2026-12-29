# FreelanceOS — Product Requirements and Development Roadmap

**Status:** Approved baseline requirements  
**Version:** 1.0  
**Date:** 29 December 2026

## 1. Product vision

FreelanceOS is a lightweight, team-ready freelance business management system. It manages the full operating cycle in one place:

**Lead → Client → Quotation → Project → Tasks and milestones → Invoice → Payment → Expenses → Reports**

The product must remain practical for a solo freelancer while supporting a small team and multiple workspaces/businesses as the product grows.

## 2. Confirmed product decisions

| Area | Decision |
|---|---|
| Users | Team-based; roles and permissions required |
| Billing | India and international clients |
| Documents | PDF generation and browser printing |
| Default currency | INR |
| Default timezone | Asia/Kolkata |
| Stack | PHP, MySQL, HTML, CSS, vanilla JavaScript |
| Initial deployment | Local WSL development |
| Hosting target | Standard PHP + MySQL hosting |
| Product approach | Lightweight, modular, no mandatory paid APIs |

Do not introduce React, Node.js, Laravel, or a heavyweight framework without explicit approval.

## 3. Product principles

1. Data-first screens: opening a module shows records and useful information, not an always-visible create form.
2. Create and edit forms open in consistent modal dialogs.
3. Important actions require clear feedback; destructive actions require confirmation.
4. Search, filters, sorting and pagination should behave consistently.
5. Show related names and meaningful labels, never raw foreign-key IDs in normal UI.
6. Preserve financial history. Avoid cascading deletion of invoices, payments or audit records.
7. Validate all input on the server; client-side validation is supplementary.
8. Keep the application usable on desktop and mobile.
9. Prefer simple workflows and low operating costs.
10. Build incrementally and test each phase before starting the next.

## 4. Users, workspaces and permissions

### 4.1 Workspace model

- Every business record belongs to a workspace.
- A user may belong to one or more workspaces.
- A workspace has its own business profile, members, clients, leads, projects, settings and financial records.
- All reads and writes must be scoped to the active workspace and authorized membership.
- The initial installation may create one workspace, but the schema and service layer must not assume a single global business forever.

### 4.2 Roles

Initial roles:
- **Owner:** full control, workspace ownership, billing and member administration.
- **Administrator:** manage workspace settings, users and all operational records; sensitive owner-only actions can be restricted.
- **Manager:** manage leads, clients, projects, tasks and documents; financial access is permission-controlled.
- **Team member:** access assigned projects/tasks and permitted client/project information; no access to workspace administration.
- **Read-only:** view explicitly permitted records without creating or modifying them.

Permissions should be enforced server-side on every protected action, not merely by hiding buttons.

### 4.3 Account features

- Invite, activate, deactivate and remove workspace members.
- Secure login, logout, password change and password reset flow.
- Role and permission management.
- Assign project/task ownership.
- Record creator and last editor.
- Audit important actions.
- Prevent users from accessing another workspace by changing an ID in a URL.

## 5. Functional modules

### 5.1 Dashboard

- Lead count and conversion summary.
- Active clients and projects.
- Tasks due today, upcoming and overdue.
- Upcoming milestones and project deadlines.
- Quotations awaiting response.
- Invoiced, received and outstanding amounts, clearly distinguished.
- Monthly income, expenses and cash-based project margin.
- Recent activity and quick actions.
- Workspace-aware date and currency display.

### 5.2 Lead management (CRM)

- Create, view, edit, archive and safely delete leads.
- CSV import with downloadable template, preview, row validation and import summary.
- CSV export.
- Search by name, company, email and phone.
- Filter by status, source, owner and follow-up date.
- Pipeline statuses: New, Contacted, Qualified, Proposal Sent, Won, Lost.
- Estimated deal value and expected close date.
- Notes and dated interaction history.
- Follow-up date and reminders.
- Assign lead owner.
- Convert a won lead into a client, preserving relevant information and history and avoiding duplicate entry.

### 5.3 Client management

- Individual and company client profiles.
- Multiple contacts per company.
- Email, phone, website and contact preferences.
- Country, billing and service addresses.
- Tax identifiers and client tax settings.
- Notes, tags and documents.
- Linked leads, projects, quotations, invoices, payments and communications.
- Client lifetime billed, received and outstanding totals.
- Archive clients without erasing financial history.

### 5.4 Project management

- Unique project reference and project title.
- Client, description, scope and deliverables.
- Start date, target date and actual completion date.
- Status: Planning, Not Started, In Progress, On Hold, Completed, Cancelled.
- Agreed value, currency and payment terms.
- Project owner and team members.
- Milestones, tasks, dependencies and progress.
- Project timeline and activity history.
- Documents and project expenses.
- Linked quotations, invoices and payments.
- Project overview with budget, invoiced, received, outstanding and expenses.

### 5.5 Tasks and milestones

- Tasks linked to projects; optional workspace-level tasks.
- Assignee, creator, priority, status, start date and due date.
- Description, checklist and subtasks.
- Status: To Do, In Progress, Blocked, Completed.
- Milestone dates, completion and notes.
- List, calendar and Kanban views.
- Overdue and upcoming indicators.
- Comments/activity history.
- Filters by project, assignee, status, priority and due date.

### 5.6 Quotations and proposals

- Create quotations for leads or clients.
- Unique workspace-configurable numbering.
- Multiple line items, quantity, unit price, discount and tax.
- Currency, issue date, validity date and payment terms.
- Scope, exclusions, notes and terms.
- Draft, Sent, Accepted, Rejected, Expired and Cancelled statuses.
- Revision history; accepted revisions must be preserved.
- Generate PDF and browser print view.
- Record sent/accepted/rejected events manually initially.
- Convert accepted quotation to project and/or invoice without duplicating line items.

### 5.7 Invoices

- Create invoices from accepted quotations or independently.
- Unique numbering per workspace and configurable financial year/series.
- Multiple line items, discounts, tax and currency.
- Issue date, due date, payment instructions and terms.
- Draft, Issued, Partially Paid, Paid, Overdue, Void statuses.
- Partial, milestone and advance invoices.
- Credit note/adjustment support should be designed before production billing.
- PDF download and print.
- Immutable issued-document snapshot: changes to client or workspace details must not rewrite historical issued invoices.
- Outstanding balance calculated from valid allocations and adjustments, not manually typed.

### 5.8 Payments and receipts

- Record full and partial payments.
- Allocate a payment to one or more invoices.
- Date, amount, currency, method and transaction/reference ID.
- Methods include bank transfer, UPI, cash, card and other configurable methods.
- Record fees and exchange-rate details where relevant.
- Generate payment receipts as PDF and print.
- Prevent accidental over-allocation; support unapplied client credit where intentionally recorded.
- Reverse/correct payments through auditable adjustments, not destructive edits.
- Client payment history and invoice allocation history.

### 5.9 Expenses

- Expense date, category, description, vendor and amount.
- Currency, tax fields and payment method.
- Link to workspace and optionally to a project.
- Receipt attachment.
- Recurring expense support in a later phase.
- Filters, CSV export and monthly/project summaries.
- Distinguish cash expenses from tax/accounting classifications.

### 5.10 Documents and files

- Attach documents to workspace, client, project, task, quotation, invoice and expense where relevant.
- Allowed file types and maximum file sizes configurable.
- Store files outside the public web root where hosting permits.
- Download authorization must verify workspace membership and record permissions.
- Safe filenames, MIME validation and upload size checks.
- PDF and print outputs for quotations, invoices, receipts and reports.
- Document templates use workspace branding and configurable business details.

### 5.11 Reports and analytics

- Revenue billed versus cash received.
- Outstanding and overdue invoices.
- Expense summaries.
- Project-level billed, received, expense and margin views.
- Client-wise business summary.
- Lead conversion and source performance.
- Quotation acceptance.
- Task and project delivery status.
- Date range, workspace, currency and project filters.
- CSV export first; PDF report output where useful.
- Multi-currency totals must not be added together without a documented base-currency conversion.

### 5.12 Settings and administration

- Workspace name, logo, address and contact details.
- Default currency and reporting/base currency.
- Timezone, locale and date format.
- Domestic and international tax configuration.
- Invoice/quotation numbering rules.
- Payment methods and default terms.
- Document templates.
- User roles and permissions.
- Backup/export and restore procedures.
- Security/session settings and audit log.

## 6. International and Indian billing requirements

### 6.1 Currency model

- Store currency as an ISO 4217 code on each financial document and transaction.
- Use fixed-precision decimal storage; do not use floating-point types for money.
- Preserve original invoice/payment currency and the exchange rate used at the time of recording.
- Workspace reporting currency is configurable; default INR.
- Store converted reporting amounts separately or derive them from immutable recorded rates.
- Never silently recalculate historical amounts using today's exchange rate.
- Display currency symbols and precision correctly.

### 6.2 India

- Support GSTIN and business tax registration details.
- Support configurable CGST, SGST and IGST components and tax rates.
- Support intra-state/inter-state tax selection based on configured place-of-supply data and user confirmation.
- Support tax-inclusive and tax-exclusive line pricing.
- Store tax breakdown snapshots on issued documents.
- Configure financial-year numbering and Indian address fields.
- Tax treatment must be configurable and reviewed against applicable rules; do not hardcode assumptions about every service or transaction.

### 6.3 International

- Country-aware client addresses.
- Optional VAT/GST/tax registration identifiers.
- Multiple invoice currencies, including INR, USD, GBP, EUR and AUD.
- Record exchange-rate source/date or manually entered rate.
- Configurable international payment instructions.
- Country-specific tax fields must remain optional/configurable.
- The application is an operational billing tool, not a substitute for jurisdiction-specific tax or accounting advice.

## 7. Document requirements

Every generated document must:
- Support PDF download and browser printing.
- Include workspace branding and contact details.
- Include document number, dates, client details, line items, currency and totals.
- Show relevant tax breakdown and payment terms.
- Preserve a snapshot of issued document content.
- Render consistently on A4 paper and on screen.
- Avoid exposing internal database IDs or private notes.
- Have a clear filename and document status.

Required document types:
- Quotation/proposal.
- Invoice.
- Payment receipt.
- Client statement.
- Project summary.
- Expense and financial reports.

## 8. UX and navigation

Suggested sidebar:
- Overview
- Leads
- Clients
- Projects
- Tasks
- Timeline / Calendar
- Quotations
- Invoices
- Payments
- Expenses
- Documents
- Reports
- Team
- Settings

Common interaction requirements:
- Data table/list appears first when a module opens.
- Add and edit forms open in a consistent modal.
- Leads page has a separate Import Leads action with preview and result summary.
- Clear empty states, loading states and error/success feedback.
- Search, filter, sort and pagination patterns are consistent.
- Responsive layout for desktop and mobile.
- Accessible labels, keyboard focus, modal close behaviour and confirmation dialogs.

## 9. Technical architecture and security

### 9.1 Approved stack

- PHP with modular, maintainable server-side code.
- MySQL with foreign keys and appropriate indexes.
- HTML, CSS and vanilla JavaScript.
- PDO prepared statements.
- No mandatory third-party hosted services or paid APIs.

### 9.2 Architecture requirements

- Shared bootstrap, authentication, authorization, validation and database layers.
- Separate route/controller logic from templates where practical.
- Centralized permission checks and workspace scoping.
- Reusable modal, table, form and pagination components.
- Database migrations/versioned schema changes after initial setup.
- Consistent error handling and logging without exposing secrets.
- Configuration and secrets excluded from Git.

### 9.3 Security requirements

- Password hashing with PHP password APIs.
- Session ID regeneration at login; secure cookie settings in hosted HTTPS environments.
- CSRF protection on all state-changing requests.
- Output escaping to prevent XSS.
- Prepared statements for all user-supplied database values.
- Server-side validation and authorization on every operation.
- Login throttling and safe password reset.
- Upload validation and protected file delivery.
- Workspace isolation tests.
- Audit logs for sensitive changes.
- No production default passwords; remove/disable setup installer after initial setup.
- HTTPS required on public hosting.
- Backups and restore tests before production use.

## 10. Data model direction

The current prototype has users, leads, clients, projects, tasks, invoices, payments and expenses. The team-ready design requires a controlled schema evolution.

Expected core entities:
- workspaces
- users
- workspace_memberships / roles / permissions
- leads / lead_activities
- clients / client_contacts
- projects / project_members / milestones
- tasks / task_checklists / task_comments
- quotations / quotation_items / quotation_revisions
- invoices / invoice_items / invoice_adjustments
- payments / payment_allocations
- expenses / expense_attachments
- documents
- activity_logs / notifications
- currencies / exchange_rates / tax configurations
- workspace settings and document numbering sequences

Use workspace IDs and foreign keys consistently. Add indexes for common filters and enforce uniqueness within the correct workspace scope. Financial records should use immutable snapshots and auditable corrections.

## 11. Development roadmap

Build in small, verifiable phases. Do not implement every module in one large change.

### Phase 0 — Stabilize the existing prototype
- Inspect and document current code and schema.
- Test installation, login, setup and database connection in WSL.
- Fix PHP warnings/errors and broken links.
- Standardize layout, modal forms and navigation.
- Add safe error handling and consistent validation.
- Add basic test checklist and backup instructions.

**Exit criteria:** clean installation and repeatable local startup; existing CRUD screens work without PHP errors.

### Phase 1 — Team/workspace foundation
- Design and migrate to workspace-scoped data.
- Add workspace creation and membership.
- Implement roles and server-side permission checks.
- Add team member management.
- Scope all existing modules by workspace.
- Add audit trail for key actions.

**Exit criteria:** two test workspaces cannot read or alter each other's data; each role can only perform permitted actions.

### Phase 2 — Complete CRM
- Complete lead CRUD, CSV import/export, validation and filters.
- Add lead interactions and reminders.
- Complete client profiles and contacts.
- Implement lead-to-client conversion.
- Add global activity timeline and search foundations.

**Exit criteria:** a lead can be qualified, followed up and converted to a client without duplicate data.

### Phase 3 — Project delivery
- Project workspace/details.
- Project members and assignments.
- Milestones and task management.
- List, Kanban and calendar views.
- Project files and activity history.
- Progress and overdue tracking.

**Exit criteria:** a client project can be planned, assigned, tracked and completed with a visible timeline.

### Phase 4 — Quotations and document engine
- Reusable line items and pricing.
- Quotation numbering and statuses.
- PDF and print templates.
- Revision history.
- Accepted quotation conversion to project/invoice.

**Exit criteria:** create, revise, print and PDF-export a quotation and convert an accepted one without re-entering its details.

### Phase 5 — Multi-currency billing and payments
- Currency and exchange-rate model.
- India GST configuration and tax snapshots.
- International client and tax fields.
- Invoice generation and numbering.
- Partial payments and allocations.
- Receipts, outstanding balances and adjustments.

**Exit criteria:** test domestic GST invoices and foreign-currency invoices; partial payments produce correct balances and historical values remain unchanged.

### Phase 6 — Expenses and reporting
- Expense CRUD and attachments.
- Project expense allocation.
- Revenue, cash received and outstanding reports.
- Project and client summaries.
- CSV and PDF exports.

**Exit criteria:** reconcile sample invoices, payments and expenses to dashboard and reports without mixing currencies incorrectly.

### Phase 7 — Reliability and production readiness
- Security review and permission tests.
- Backup/restore drills.
- Upload and file access tests.
- Mobile and accessibility review.
- Performance and database index review.
- HTTPS hosting deployment guide.
- Production setup hardening and operational documentation.

**Exit criteria:** documented deployment, tested restore, no known critical authorization/security defects, and acceptance tests pass.

## 12. Testing and acceptance standards

Every feature must be tested for:
- Correct normal workflow.
- Missing/invalid input.
- Unauthorized user and wrong workspace access.
- Duplicate submissions.
- Edit and delete behaviour.
- Empty and large data sets.
- Desktop and mobile display.
- Database failure/error handling where relevant.

Financial acceptance tests must cover:
- Discounts and tax rounding.
- Tax-inclusive and tax-exclusive prices.
- CGST/SGST/IGST scenarios.
- Foreign currency and recorded exchange rates.
- Partial, multiple and reversed payments.
- Overpayment/unallocated credit.
- Invoice void/adjustment and immutable issued documents.
- Report totals across date ranges and currencies.

## 13. Explicitly deferred features

Do not prioritize these until the core system is stable:
- Customer/client portal.
- Automated email and WhatsApp sending.
- Payment gateway integration.
- Bank feed synchronization.
- Payroll and full accounting ledger.
- Inventory and purchase orders.
- Subscription billing.
- Native mobile apps.
- AI automation.
- Public SaaS multi-tenant signup and subscription plans.

These can be reconsidered after real usage identifies a need.

## 14. Definition of done

A feature is complete only when:
1. Database changes are committed and documented.
2. Server-side validation and authorization are implemented.
3. UI follows the shared data-first/modal interaction pattern.
4. Success, failure and empty states are handled.
5. Related screens and reports remain consistent.
6. Tests are performed in the WSL environment.
7. No secrets or local configuration are committed.
8. The user-facing workflow is documented where necessary.

---

**Implementation rule:** The approved stack and these requirements are the source of truth. If a proposed change expands scope or changes architecture, document the impact and obtain approval before implementing it.
