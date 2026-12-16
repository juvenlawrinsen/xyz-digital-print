# XYZ Digital Print — Pre-Order Sales & Production Tracking System

Web application for managing custom digital printing pre-orders, automated pricing estimation, digital proofing approval, and production stage tracking. Built with native **PHP 8 (PDO)**, **MySQL / MariaDB**, **HTML5**, **CSS3**, and **Vanilla JavaScript** with zero external runtime build steps.

## Key Features

- **Guest Portal (`index.php`, `pesan.php`, `lacak.php`):**
  - Browse active printing catalog and calculate print cost by material, dimensions, and quantity.
  - Track production status publicly using an order code (`kode_pesanan`) without exposing customer personal data or uploaded files.
- **Customer Portal (`register.php`, `login.php`, `checkout_proses.php`, `pesanan_saya.php`, `proofing_aksi.php`, `nota.php`):**
  - Submit custom print orders with design file and payment proof uploads.
  - Review admin-uploaded digital proofs and approve or request revisions.
  - Re-upload payment proof if rejected and print digital order invoices.
- **Admin Dashboard (`admin/`):**
  - Verify customer payments, download original design files, and upload digital proofs.
  - Update production stages per order and manage product pricing/catalog items.
- **Security & Access Control:**
  - Protected `uploads/` directory (`uploads/.htaccess` + gated file streaming through `file.php`).
  - Parameterized PDO queries and HTTP-only session cookies (`SameSite=Lax`).

## Project Structure

```text
xyz-digital-print/
├── admin/             # Admin controllers (dashboard, order detail, product catalog)
├── assets/            # Stylesheets and client-side price calculator scripts
├── config/            # Database PDO helper, pricing rules, and upload validation
├── includes/          # Shared header, footer, and admin sidebar partials
├── uploads/           # Protected storage for design files, payment proofs, and digital proofs
├── views/             # Page templates for guest, customer, and admin views
├── tests/             # PHP backend unit/integration tests and JS frontend tests
├── database.sql       # MySQL / MariaDB schema and sample seed data
├── router.php         # Local router for PHP built-in server (blocks direct /uploads access)
└── *.php              # Entry-point route handlers
```

## Local Setup (Laragon / XAMPP or PHP CLI)

1. Create a database named `xyz_digital_print` in MySQL or MariaDB and import `database.sql`:
   ```bash
   mysql -u root xyz_digital_print < database.sql
   ```
2. Configure connection settings via environment variables (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`) or adjust defaults in `config/database.php`.
3. Run locally with PHP's built-in server:
   ```bash
   php -S 127.0.0.1:8000 router.php
   ```
4. Open `http://127.0.0.1:8000/index.php` in your browser.
