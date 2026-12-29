# Phase 5 — GST-aware document foundation

## What this change adds

Migration 008 adds recipient tax identity and location fields to clients, document classification and supply/place-of-supply fields to quotations and invoices, and HSN/SAC fields to line items.

The business profile already supports these registration states:
- Unregistered
- Regular GST registration
- Composition registration
- Other / non-GST or foreign tax setup

Business Settings checks the 15-character GSTIN structure and matching two-digit state code when an Indian workspace is marked Regular or Composition. This is a format check, not a checksum or government-registration verification. Client records can store recipient GSTIN/tax number, country, state/region and state code.

New quotation and invoice forms now capture:
- Commercial invoice, GST Tax Invoice, Bill of Supply or Export invoice classification
- Domestic, export, exempt, nil-rated or non-GST supply classification
- Place of supply and optional place-of-supply code
- Reverse-charge flag
- HSN/SAC per line item

The server rejects clearly incompatible Indian document/registration combinations. For regular Indian GST Tax Invoices, it checks the CGST + SGST versus IGST component against the supplier state code and the place-of-supply state code entered by the user. For Indian unregistered and composition profiles, it blocks separately charging GST components on line items. Bills of Supply cannot separately charge GST. Quotation-to-invoice conversion carries the saved document classification and HSN/SAC values.

## Important limitations and safeguards

- The app does not determine place of supply or legal taxability from addresses. The user must enter and verify these details.
- A foreign client address does not automatically qualify a supply as an export of services. Export conditions, LUT/bond or IGST-paid treatment, and evidence must be verified separately.
- HSN/SAC classification and tax rates must be confirmed for the actual supply.
- Reverse charge is recorded as a declaration. The app blocks supplier-side tax collection on a reverse-charge document, but does not determine whether reverse charge legally applies or calculate the recipient's liability.
- Export invoice classification is captured, but LUT/bond versus IGST-paid export execution, refund workflows and supporting-document validation are not automated yet.
- E-invoicing IRN/QR generation, e-way bills, credit/debit notes, SEZ/deemed-export workflows and jurisdiction-specific VAT returns are not part of this milestone.
- Existing issued documents retain NULL document classifications where historical facts were not captured. The app does not guess their past legal type.
- This is operational software, not a tax-compliance certification or substitute for a Chartered Accountant's review.

## Manual test matrix

Use clearly fictional test details; do not enter a real GSTIN unless you intend to store it in this workspace.

1. **Unregistered India:** choose Not registered, create a Commercial invoice, and confirm tax components other than No tax are unavailable. Try a forged POST only in a local test environment to confirm the server rejects a GST component.
2. **Composition India:** configure a format-correct test GSTIN and matching two-digit state code, choose Composition GST, create a Bill of Supply, and confirm GST cannot be added.
3. **Regular GST — same state:** configure Regular GST, a format-correct GSTIN and matching supplier state code. Create a GST Tax Invoice with the same place-of-supply state code; a taxable line must use CGST + SGST.
4. **Regular GST — different state:** use a different place-of-supply state code; a taxable line must use IGST. Try the opposite component and confirm the server rejects it.
5. **Regular GST — exempt/nil-rated:** create a Bill of Supply with the corresponding supply type and No tax on every line.
6. **Other/foreign tax setup:** select Other / foreign tax registration and test a commercial invoice with VAT or Other tax.
7. **Export:** select Export invoice and Export supply type. Treat the result as a draft workflow only; LUT/bond versus IGST-paid execution is not automated.
8. **Quotation conversion:** create and accept a quotation, convert it, and verify document type, supply type, place of supply, reverse-charge flag and HSN/SAC values are carried into the invoice.
9. **Historical records:** open an invoice created before migration 008. It should show “Document type not recorded” rather than guessing its type.

## Rollout

1. Pull the latest main branch.
2. Back up the database.
3. Apply database/migrations/008_tax_document_foundation.sql exactly once.
4. Confirm 008_tax_document_foundation appears in schema_migrations.
5. Run PHP lint across the project and php tests/billing_calculation_test.php.
6. Test one document for each applicable registration state, including a regular GST Tax Invoice, composition Bill of Supply, unregistered commercial invoice, and export-marked invoice.
7. Test quotation conversion and confirm document metadata and HSN/SAC are preserved.

Do not rerun migrations 001–007. Do not apply migration 008 more than once.
