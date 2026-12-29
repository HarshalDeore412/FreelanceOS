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


## Dashboard and register refinement

- Dashboard received and outstanding balances are now grouped by invoice currency. INR, USD, GBP, EUR and AUD values are displayed separately and are never summed into a false combined total.
- Outstanding balance uses issued invoice totals less recorded payments; draft and cancelled invoices are excluded from the issued total.
- Leads, clients, projects and tasks registers now include an instant search across the newest 100 displayed records.
- Register search announces the visible result count and provides a no-match state. It filters the current 100-record view; it is not a full-history database search.
- Status values in those registers are presented as readable labels rather than raw underscore-separated values.

## Additional manual checks

- Create test invoices in at least two currencies and record payments in each; verify dashboard amounts remain separated by currency.
- Check dashboard outstanding amounts after a partial payment, a fully paid invoice, a draft invoice and a cancelled invoice.
- Search for a known lead/client/project/task and then search for a value with no matches; clear the search and confirm all current-view rows return.
- Confirm status pills display readable labels such as “In progress” and “On hold”.


## Liquid-glass visual layer

- Added an Apple Liquid Glass-inspired visual treatment using translucent surfaces, subtle background blur/saturation, thin highlight borders and soft layered shadows.
- Sidebar, page header, dashboard cards, quick links, theme control and modal surfaces use restrained glass styling.
- Added a slowly drifting ambient background glow, gentle page entrance motion, card lift and button press feedback.
- Light and dark themes both have glass surface tokens; invoice and quotation document sheets remain white for reliable print/PDF output.
- Uses CSS only; no external libraries, fonts, images or paid services.
- Respects `prefers-reduced-motion`; browsers without backdrop-filter receive opaque fallback surfaces.
- This is an Apple-inspired aesthetic, not Apple's proprietary operating system UI or a claim of exact native Liquid Glass behavior.

### Visual checks still required locally

- Check the dashboard and navigation in light and dark themes.
- Open and close Add Lead, Add Client, Add Project, quotation, invoice and expense modals.
- Confirm form text and table contrast remains readable over translucent surfaces.
- Check the sticky mobile navigation and theme toggle at narrow widths.
- Print invoice and quotation PDFs and confirm their document sheets remain white.
