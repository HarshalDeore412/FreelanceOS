# Phase 6 — Workspace Email System

## What is included

- Workspace-specific sender name, sender email and optional Reply-To address.
- Two delivery methods:
  - **PHP mail()** using the server's configured local mail transport.
  - **SMTP (default)** using a direct PHP socket implementation with SSL/TLS, STARTTLS and optional SMTP AUTH LOGIN.
- A multipart email with both HTML and plain-text alternatives.
- Workspace HTML templates for cold outreach, quotations, invoices and general email.
- Template editing for workspace owners and administrators, with a rendered HTML preview for saved and unsaved edits.
- A Mail Center with recent send history and accepted/failed status.
- Email actions from lead, quotation and invoice records.
- Workspace-scoped recipient suppression list.
- One recipient per send, a 24-hour repeat-cold-email guard for the same lead, and a 50 accepted-email daily workspace limit.
- CSRF protection, permission checks, input validation, prepared statements and activity logging.

**Accepted is not the same as delivered.** PHP mail() returning true or SMTP returning 250 means the transport accepted the message. It does not prove that the recipient's mail server placed it in the inbox.

## Migration 010

File: `database/migrations/010_workspace_email_system.sql`

It creates:
- `workspace_email_settings`
- `email_templates`
- `email_logs`
- `email_suppressions`

The migration must be applied exactly once. It is ordered after migration 009. Before applying it, confirm migrations 008 and 009 are recorded in `schema_migrations`, and take a verified database backup.

## SMTP password encryption key

SMTP passwords are encrypted with AES-256-GCM before being stored in MySQL. The encryption key must remain private and must not be committed to GitHub.

Generate a key locally in WSL:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Copy the generated value into the local, ignored `config/config.php` under the `app` array:

```php
'app' => [
    'name' => 'FreelanceOS',
    'timezone' => 'Asia/Kolkata',
    'mail_encryption_key' => 'PASTE_YOUR_PRIVATE_GENERATED_KEY_HERE',
],
```

Do not paste the generated key into chat, GitHub, screenshots or the example config. Keep a secure backup of the key: if it is lost, saved SMTP passwords cannot be decrypted and must be entered again.

## Configure delivery

Open **Email settings** in FreelanceOS.

### PHP mail()

Choose PHP mail(), then set the sender name and email address. This requires the hosting server to have a working local mail transport (for example, sendmail or an MTA). A default WSL PHP installation often does not have one configured, so the test may fail until a mail transport is installed and configured.

### SMTP (default)

New workspaces and the initial email settings default to SMTP. Existing saved workspaces keep their currently selected transport until an administrator changes and saves it. Choose SMTP and enter the values supplied by your email provider:
- SMTP hostname
- Port
- SSL/TLS or STARTTLS
- Username and password, if authentication is required
- Sender email address permitted by that provider

Save settings and send a test email. Use a provider-issued app password where required; do not use your normal account password if the provider requires app passwords. The implementation currently supports SMTP AUTH LOGIN, not OAuth2.

For reliable delivery, use a domain and sender address you control, configure SPF and DKIM as instructed by your mail provider, and publish DMARC. Do not assume that successful SMTP submission guarantees inbox placement.

## Sending

- **Lead:** click the envelope icon in the Leads register. The cold-outreach template includes a personal introduction and portfolio URL; review and edit it before sending.
- **Quotation:** open the quotation and click Email quotation. The message includes the quotation number, issue date, line items and total. A draft quotation becomes Sent after transport acceptance.
- **Invoice:** open the invoice and click Email invoice. The message includes invoice details and totals. A draft invoice becomes Sent after transport acceptance.
- **General:** open Mail Center and compose a one-off message.

Cancelled invoices and cancelled/rejected quotations cannot be emailed through these actions. Sending is one recipient at a time; no unattended bulk campaign is provided.

## PDF attachments

The current quotation and invoice print views use browser Print / Save PDF. The first email workflow therefore includes document details in the HTML email body; it does not attach a PDF. Server-side PDF generation and secure PDF attachments should be a separate follow-up feature.

## Local verification

After pulling the changes and applying migration 010:
1. Run PHP lint on every PHP file.
2. Run `php tests/billing_calculation_test.php`.
3. Run `php tests/email_mime_test.php`.
4. Configure PHP mail() or SMTP and send a test to an address you control.
5. Send a test cold email to your own address using a test lead. Confirm recipient, subject, HTML layout, plain-text fallback and send log.
6. Add that test address to the suppression list and verify a new send is blocked.
7. Remove the suppression and confirm the address is eligible again.
8. Send a test quotation and invoice email to an address you control. Check line items and totals against the document screens. Confirm a draft changes to Sent only after transport acceptance.
9. Confirm a second cold email to the same lead within 24 hours is blocked.
10. Confirm a 51st accepted send in one workspace day is blocked.

Do not test with real client or lead addresses until the sender identity, template, recipient and legal basis for contact have been reviewed.
