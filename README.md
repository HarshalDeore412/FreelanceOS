# FreelanceOS

A lightweight personal freelance business manager built with PHP, MySQL, HTML, CSS and vanilla JavaScript.

## Stack
- PHP 8.1+
- MySQL 5.7+ / MariaDB 10.4+
- HTML5, CSS3 and vanilla JavaScript
- Apache (XAMPP is suitable for local development)

## Current MVP
- Secure single-user sign-in and first-admin setup
- Dashboard with lead, client, project, task and billing summary metrics
- Create and list leads
- Create and list clients
- Create and list projects linked to clients
- Create and list tasks linked to projects
- MySQL schema for invoices, payments and expenses (management screens are still to be built)
- Responsive layout

## Local setup
1. Create a MySQL database by importing `database/schema.sql` using phpMyAdmin or the MySQL CLI.
2. Copy `config/config.example.php` to `config/config.php` and set your database credentials.
3. Put the project in XAMPP's `htdocs/FreelanceOS` directory (or configure Apache's document root).
4. Open `http://localhost/FreelanceOS/setup.php` and create the first administrator.
5. **Delete `setup.php` immediately after creating the administrator.**
6. Sign in at `http://localhost/FreelanceOS/login.php`.

## Security notes
- Uses PDO prepared statements, password hashing, session ID regeneration, CSRF tokens and output escaping.
- Keep `config/config.php` private; it is excluded by `.gitignore`.
- Use HTTPS and configure secure session cookies before exposing the app to the internet.
- Back up the database regularly.

## Roadmap
Invoice and quotation screens, payment allocation, expense tracking, project milestones/timeline, edit/delete actions, filters/search, export and reports.
