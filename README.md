# Teyvat Go — Travel Booking & Director Management Portal

A PHP/MySQL web application for browsing curated tour packages across Teyvat's seven nations, submitting itemized multi-passenger bookings with live slot tracking and invoice references, and managing reservations through a role-protected Director Console.

## Features

### Customer Portal
- **Role-Based Authentication & Profile:** Register, log in, manage saved contact details, and update passwords securely.
- **Filterable Tour Catalog & Live Availability:** Browse Mondstadt, Liyue, Inazuma, Sumeru, Fontaine, Natlan, and Snezhnaya packages with real-time slot counts.
- **Itemized Multi-Passenger Booking:** Select travel dates, add travelers, choose add-ons (`INSURANCE`, `MEALS`, `TRANSFER`), and generate unique Booking (`TGV-...`) and Invoice (`INV-...`) references.
- **My Bookings & Manifest Management:** Look up bookings by reference/traveler, track the 24-hour payment countdown timer, view invoices, and update/cancel pending reservations (automatically locked once confirmed).

### Director / Admin Console
- **Live KPI Overview:** Track Total Bookings, Pending/Confirmed Bookings, Active Packages, and Total Revenue.
- **Booking Queue:** Search, filter, confirm, or cancel customer reservations.
- **Tour Package & Slot Inventory CRUD:** Create, edit, toggle active status, update slot capacities, and manage packages across all seven nations.
- **Passenger Record Management:** Search, verify, edit, and remove passenger manifest entries.

### Security & Code Integrity
- PDO **Prepared Statements** for all database queries (SQL injection prevention)
- Server-side input validation, CSRF token checks, and `htmlspecialchars` output escaping (XSS prevention)
- Session-based **role protection** blocking customers from Director portal routes

---

## Requirements
- **Laragon / XAMPP / WAMP** (or equivalent local stack) with:
  - PHP 8.0+ (with `pdo_mysql` enabled)
  - MySQL 5.7+ or MariaDB 10.4+
  - Apache Web Server

---

## Local Setup Steps

1. **Place the project in your web root**
   - Clone or extract this repository into your local server folder:
     - **Laragon:** `C:\laragon\www\teyvatgo`
     - **XAMPP:** `C:\xampp\htdocs\teyvatgo`

2. **Start Apache and MySQL**
   - Open your Laragon/XAMPP control panel and start both **Apache** and **MySQL**.

3. **Create and import the database**
   - Open **phpMyAdmin** (`http://localhost/phpmyadmin`) or **HeidiSQL** (via Laragon's **Database** button).
   - Run `teyvat-go.sql` to create the `teyvatgo_db` database, tables, inventory, add-ons, and sample accounts.
   - *(Optional / existing DB only)* If upgrading an older Tranche 3 database instead of doing a fresh import, run `director-portal-migration.sql` (and `customer-auth-migration.sql` if needed).

4. **Check database configuration (`db.php`)**
   - Confirm the host, database name, username, and password in `db.php` match your local MySQL setup:
     ```php
     $host = 'localhost';
     $dbname = 'teyvatgo_db';
     $username = 'root';
     $password = ''; // default Laragon/XAMPP password is empty
     ```

5. **Run the application**
   - Open your browser and navigate to:
     - **Main Site / Customer Portal:** `http://localhost/teyvatgo/about.php`
     - **Login Page:** `http://localhost/teyvatgo/login.php`
     - **Director Dashboard:** `http://localhost/teyvatgo/director-dashboard.php`

---

## Sample Test Credentials

All seeded accounts in `teyvat-go.sql` use the default demo password **`password`**.

| Role | Email | Password | Access |
| :--- | :--- | :--- | :--- |
| **Customer** | `traveler@teyvatgo.com` | `password` | Catalog, Booking Journey, My Bookings, Profile |
| **Director / Admin** | `director@teyvatgo.com` | `password` | Director Dashboard, Package & Slot CRUD, Passenger Records |

*(Regional staff accounts are also seeded for each nation—e.g., `mondstadt.ops@teyvatgo.com`, `liyue.ops@teyvatgo.com`, `inazuma.ops@teyvatgo.com`, `sumeru.ops@teyvatgo.com`, `fontaine.ops@teyvatgo.com`, `natlan.ops@teyvatgo.com`, and `snezhnaya.ops@teyvatgo.com`—with the same default password `password`.)*

---

## Seeded Database Overview (`teyvatgo_db`)

| Table | Purpose |
| :--- | :--- |
| `users` | Customer, Staff, and Director accounts with bcrypt password hashes and role-based access |
| `packages` | The 7 regional tour packages (`MOND-01` to `SNEZ-07`) with duration, base price, and active status |
| `package_inventory` | Shared slot capacity (`total_slots` / `available_slots`) linked to each package |
| `addons` | Optional per-traveler add-ons (`INSURANCE`, `MEALS`, `TRANSFER`) |
| `bookings` | Invoice-tracked reservations with `booking_reference`, `invoice_reference`, `booking_status`, `payment_status`, and `payment_deadline` |
| `booking_passengers` | Normalized passenger manifest linked to each booking (with `is_lead` flag) |
| `booking_addons` | Selected add-on quantities and unit prices per booking |
| `inquiries` | Customer inquiries submitted from `about.php` |

---

## Key Project Files

```text
teyvatgo-dev/
├── db.php                          # PDO database connection (teyvatgo_db)
├── teyvat-go.sql                   # Full database schema & sample seed data
├── customer-auth-migration.sql     # Customer auth schema migration (legacy upgrade)
├── director-portal-migration.sql   # Director portal & inventory migration (legacy upgrade)
├── includes/
│   ├── auth.php                    # Session, CSRF & role-based guards
│   ├── booking-inventory.php       # Slot deduction & expiration release logic
│   ├── director-actions.php        # Director POST actions (bookings, packages, passengers)
│   ├── navbar.php                  # Shared navigation bar
│   ├── customer-nav-links.php      # Customer nav links
│   └── profile-menu.php            # Authenticated user dropdown menu
├── about.php                       # Landing page & trip overview
├── mondstadt.php ... snezhnaya.php # Seven-nation tour package pages
├── login.php / register.php / logout.php / profile.php
├── booking-journey.php             # Multi-passenger booking & add-ons flow
├── booking-confirmation.php        # Itemized invoice & confirmation view
├── bookings.php                    # My Bookings, countdown & manifest editor
├── director-dashboard.php          # KPI metrics & booking queue
├── director-packages.php           # Package & slot inventory CRUD
├── director-passengers.php         # Passenger record management
├── style.css / director-portal.css
└── script.js
