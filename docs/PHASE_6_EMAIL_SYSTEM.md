# Phase 6 — Workspace Email System

## What is included

- Workspace-specific sender name, sender email and optional Reply-To address.
- Two delivery methods:
  - **PHP mail()** using the server's configured local mail transport.
  - **SMTP (default)** using a direct PHP socket implementation with SSL/TLS, STARTTLS and optional SMTP AUTH LOGIN.
- A multipart email with both HTML and plain-text alternatives.
- Quotation and invoice emails include the complete document summary in the HTML and plain-text bodies and attach a generated PDF copy. The PDF contains issuer and recipient snapshots, dates, line items, HSN/SAC where supplied, quantities, prices, discounts, tax treatment, totals, terms and notes; invoice PDFs also include paid and balance-due totals.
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

The current quotation and invoice print views use browser Print / Save PDF. Quotation and invoice emails now generate a self-contained PDF attachment in PHP and send it through both SMTP and PHP mail(). The document details are also included in the message body, even if a custom HTML template does not contain the `{{document_details}}` token. The generated PDF uses standard Helvetica fonts and transliterates unsupported characters to a readable ASCII equivalent.

## Local verification

After pulling the changes and applying migration 010:
1. Run PHP lint on every PHP file.
2. Run `php tests/billing_calculation_test.php`.
3. Run `php tests/email_mime_test.php` (includes PDF generation and MIME attachment checks).
4. Configure PHP mail() or SMTP and send a test to an address you control.
5. Send a test cold email to your own address using a test lead. Confirm recipient, subject, HTML layout, plain-text fallback and send log.
6. Add that test address to the suppression list and verify a new send is blocked.
7. Remove the suppression and confirm the address is eligible again.
8. Send a test quotation and invoice email to an address you control. Check line items and totals against the document screens. Confirm a draft changes to Sent only after transport acceptance.
9. Confirm a second cold email to the same lead within 24 hours is blocked.
10. Confirm a 51st accepted send in one workspace day is blocked.

Do not test with real client or lead addresses until the sender identity, template, recipient and legal basis for contact have been reviewed.


## Indian GST profile guidance

- If the Indian business does not have an active GST registration, set **Tax registration / business tax status** to **Not registered** and leave GSTIN blank. FreelanceOS blocks separately charging GST and only offers ordinary commercial quotation/invoice documents for that profile.
- Do not select Regular GST or Composition GST until the registration has actually been granted and the correct GSTIN and supplier state code are available. For regular GST profiles, the application validates the GSTIN format and checks whether the selected CGST + SGST or IGST component matches the supplier and place-of-supply state codes. The user remains responsible for entering the correct supply category, place of supply and tax rate.
- For many businesses supplying services in Maharashtra and other non-special-category States, the general Section 22 registration threshold is ₹20 lakh aggregate turnover in a financial year (PAN-based across India). This is not a universal safe harbour: compulsory-registration provisions, notified exemptions and transaction-specific rules can change the result. CBIC guidance describes the threshold and exceptions; a CA should review your actual turnover and supply pattern before deciding whether you must or should register.
- Service classification (SAC), place of supply, export treatment, reverse charge and applicable rates depend on the actual business and transaction facts. The software intentionally does not decide those matters. Confirm them with a qualified Indian tax professional before charging GST or issuing statutory tax documents.
- Official references: [CBIC Invoice Rules](https://cbic-gst.gov.in/gst-invoice-rules.html), [CGST Act Section 22](https://taxinformation.cbic.gov.in/content-page/explore-act/1000291/1000001), [CGST Act Section 31](https://taxinformation.cbic.gov.in/content-page/explore-act/1000300/1000001/invoice/ACTS), and [GST Council registration flyer](https://www.gstcouncil.gov.in/sites/default/files/e-version-gst-flyers/Registration_under_GST_Law_new.pdf).
