# FreelanceOS

A lightweight personal freelance business manager built with PHP, MySQL, HTML, CSS and vanilla JavaScript.

## Requirements
- PHP 8.1+
- MySQL 5.7+ / MariaDB 10.4+
- Apache with PDO MySQL enabled

## Setup
1. Create a MySQL database named `freelanceos`.
2. Import `database/schema.sql` using phpMyAdmin or the MySQL CLI.
3. Copy `config/config.example.php` to `config/config.php` and set database credentials.
4. Point Apache document root to this project directory (or use XAMPP `htdocs/FreelanceOS`).
5. Open `/setup.php` once to create the first administrator, then delete or disable `setup.php`.
6. Sign in at `/login.php`.

Never commit real credentials or expose this application publicly before configuring HTTPS and restricting setup access.

## MVP modules
Dashboard, lead pipeline, clients, projects, tasks, invoices, payment records and expenses.

## Security
Uses PDO prepared statements, password hashing, session regeneration, CSRF tokens, output escaping and server-side validation.
