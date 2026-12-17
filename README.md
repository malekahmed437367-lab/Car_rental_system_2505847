# DriveSmart Car Rental System (PHP + MySQL + XAMPP)

A complete, secure, beginner-friendly Car Rental Management System implementing all customer, branch employee, administrator, and reporting features on a normalized 6-table 3NF MySQL database.

## Team Members

| Name | Student ID |
| --- | --- |
| مالك احمد فريجد احمد | `2505847` |
| سيف الدين السيد العربي | `2505042` |
| اسامه احمد فتحي | `2505019` |
| مازن عصام الدين مصطفى ابراهيم | `2505075` |
| عبدالرحمن محمد أحمد أحمد مختار | `2505050` |

## Database Schema (`database.sql`)

6 normalized InnoDB tables (all FKs use `ON DELETE RESTRICT` + `CHECK` constraints):
- `offices` — Global & local rental branches (Egypt, UAE, UK)
- `car_categories` — Normalized vehicle categories (`Economy`, `Sedan`, `SUV`, `Luxury`)
- `users` — Customers, branch-assigned Employees (`office_id`), and Administrators (`role` ENUM)
- `cars` — Vehicle specs, `office_id`, `category_id`, unique `plate_number`, `daily_rate`, status (`Active`, `Rented`, `Out of service`)
- `reservations` — Bookings with separate `pickup_office_id` & `return_office_id` (one-way rentals supported), `Confirmed` / `Picked Up` / `Returned` / `Cancelled`
- `payments` — Payment records (`Cash`, `Credit Card`, `Online`) with date and status (`Pending`, `Paid`, `Refunded`)

## Files

- `database.sql` — One-click SQL installer (6 tables + full sample data).
- `db.php` — MySQLi connection, security headers, hardened sessions, 256-bit CSRF, RBAC guards (`require_login`, `require_employee`, `require_admin`), and universal `run_filter_query()`.
- `header.php` / `footer.php` / `style.css` — Shared role-adaptive layout and Quiet Luxury responsive + print styles.
- `index.php` — Universal 12-criteria car search & filter (`search`, `country`, `office_id`, `category_id`, `transmission`, `fuel_type`, `year`, `seats`, `color`, `min_price`, `max_price`, and rental dates).
- `register.php` / `login.php` / `logout.php` — Registration (8+ char alphanumeric rule), rate-limited login, POST-only CSRF logout.
- `profile.php` — Personal profile editing and password change.
- `reserve.php` — Public car details view + transactional booking (`FOR UPDATE` lock), return office selection, live price preview, and payment creation.
- `my_reservations.php` — Customer booking history, Pay Now, and Cancel + Refund.
- `employee.php` — Branch-scoped Employee Operations Desk (Pick Up, Mark Returned with automatic one-way car relocation, Collect Cash Payment, Branch Fleet maintenance status).
- `admin.php` — 7-tab Admin Panel with search/filtering: Cars CRUD, Categories CRUD, Offices CRUD, Employees CRUD, Reservations, Payments, and Customers.
- `reports.php` — All 4 required printable reports (Reservations by Period, Car Status on Day, Customer Reservations, Daily Payments).

## Quick Setup (XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open phpMyAdmin (`http://localhost/phpmyadmin`) and import `database.sql`.
3. Visit `http://localhost/name_of_folder/` in your browser.

## Demo Accounts (Password for all: `123456`)

- **Admin:** `admin@example.com` (opens `admin.php` & `reports.php`)
- **Employees:** `alex.staff@example.com` (Alexandria Branch), `cairo.staff@example.com` (Cairo Branch) — opens `employee.php`
- **Customers:** `ahmed@example.com`, `sara@example.com`, `omar@example.com`
