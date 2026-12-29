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
- Reverse charge is recorded as a declaration; the app does not calculate the recipient's reverse-charge liability.
- Export invoice classification is captured, but LUT/bond versus IGST-paid export execution, refund workflows and supporting-document validation are not automated yet.
- E-invoicing IRN/QR generation, e-way bills, credit/debit notes, SEZ/deemed-export workflows and jurisdiction-specific VAT returns are not part of this milestone.
- Existing issued documents retain NULL document classifications where historical facts were not captured. The app does not guess their past legal type.
- This is operational software, not a tax-compliance certification or substitute for a Chartered Accountant's review.

## Rollout

1. Pull the latest main branch.
2. Back up the database.
3. Apply database/migrations/008_tax_document_foundation.sql exactly once.
4. Confirm 008_tax_document_foundation appears in schema_migrations.
5. Run PHP lint across the project and php tests/billing_calculation_test.php.
6. Test one document for each applicable registration state, including a regular GST Tax Invoice, composition Bill of Supply, unregistered commercial invoice, and export-marked invoice.
7. Test quotation conversion and confirm document metadata and HSN/SAC are preserved.

Do not rerun migrations 001–007. Do not apply migration 008 more than once.
