# UI Refresh — FreelanceOS

## Included

- A consistent visual system for dashboard, management, billing, team and settings screens.
- Cleaner spacing, typography, cards, buttons, tables, form controls and modal surfaces.
- Light and dark themes with a theme toggle in application headers and authentication screens.
- Theme preference saved in browser local storage; when no preference exists, the operating-system theme is used.
- Dark theme applies to application chrome and form surfaces. Invoice and quotation print-preview sheets intentionally remain white for legible PDFs and printing.
- Responsive refinements for sidebar, mobile navigation, page headers, dashboard cards, forms and wide tables.
- Visible keyboard focus, reduced-motion support and improved modal backdrop styling retained.
- Shared app.js loaded on settings, login, setup, password-change and document-detail pages for consistent theme controls.

## UI issues addressed

1. Sidebar width and visual weight reduced; active navigation state made clearer.
2. Desktop content uses available viewport width instead of an unnecessarily narrow fixed maximum.
3. Mobile header and navigation layouts improved; sign-out remains reachable on small screens.
4. Tables retain horizontal scrolling instead of forcing whole-page overflow.
5. Form controls, focus states, modal surfaces and secondary buttons use consistent design tokens.
6. Dark theme styles cover tables, inputs, selects, alerts, cards, popups and management-specific controls.

## Theme behavior

- Default follows the operating-system colour preference if the user has not chosen a theme.
- User selection is saved under freelanceos-theme in browser local storage.
- The theme applies per browser, not per workspace or account.
- No server-side preference or database migration is required.

## Verification

This change is CSS and JavaScript only; it does not alter PHP business logic or database schemas. After pulling, run PHP lint as a regression check and manually verify:
- Toggle light/dark on dashboard, leads, quotations, invoices, expenses, team and settings.
- Reload and navigate between pages; chosen theme should persist.
- Sign-in and password-change screens show the same theme control.
- Open and close a modal in both themes.
- Inspect wide tables and navigation at desktop and mobile widths.
- Print an invoice and quotation; document sheets should remain white and print cleanly.

Browser visual regression testing has not been run by the remote GitHub update; complete the manual checks locally.
