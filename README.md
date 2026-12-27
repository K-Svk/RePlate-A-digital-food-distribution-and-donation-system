# RePlate — A Digital Food Distribution and Donation System

**RePlate** is a responsive, database-driven web application built with **HTML, CSS, JavaScript, jQuery, PHP, and MySQL** that connects restaurants, hotels, supermarkets, event organisers, and individual donors with verified NGOs, charitable organisations, and recipients to minimise food waste and streamline surplus food redistribution.

---

## Tech Stack

- **Front End:** HTML5, CSS3 (responsive grid/flexbox design), JavaScript (ES6+), jQuery `3.7.1`, Chart.js `4.4.4`
- **Back End:** PHP `8.2+` (PDO MySQL with prepared statements, transactions, `password_hash`, PHP sessions, CSRF tokens, MIME-validated uploads)
- **Database:** MySQL `8.0+` / MariaDB `10.11+` (`InnoDB`, `utf8mb4`)
- **Deployment:** Apache / PHP built-in server / Docker (`Dockerfile` included)

---

## Core Modules

1. **User Registration & Authentication** (`register.php`, `login.php`, `logout.php`, `api/auth_action.php`)
   - Multi-role registration for **Food Donors**, **NGOs / Charitable Organisations** (with mandatory registration number and verification document upload), and **Recipients**.
   - Client-side jQuery validation and server-side PHP validation, `password_hash` security, and role-based session access control.
2. **Home / Role-Based Dashboard** (`index.php`)
   - Automatically opens registration for signed-out visitors and role-tailored dashboards for signed-in **Donors**, **NGOs/Recipients**, and **Administrators**.
   - Displays live donation metrics, unread notifications, quick actions, and recently listed donations.
3. **Food Donation & Listing** (`add_donation.php`, `edit_donation.php`, `my_donations.php`, `api/donations_api.php`)
   - Captures food item name, category, description, quantity, unit, preparation & expiry times, storage conditions, pickup location, contact info, and food image upload.
   - Generates unique `RP-DON-...` reference numbers and automatically expires listings past their safe consumption window.
4. **Available Food Donations** (`donations.php`, `donation_detail.php`)
   - Dynamic jQuery AJAX search and filtering by food category, city/location, minimum available quantity, expiry window, availability status, and sort order.
   - Switchable **Cards** and **Table** views.
5. **Food Collection Requests** (`requests.php`, `api/requests_api.php`)
   - Verified NGOs and recipients submit collection requests validated against available stock and expiry time (`RP-REQ-...`).
   - Donors approve or reject requests using atomic database transactions (`SELECT ... FOR UPDATE`) to keep remaining quantities consistent.
6. **Donation Tracking & Distribution** (`tracking.php`, `api/tracking_api.php`)
   - Two-step handover confirmation (Donor confirms handover -> Recipient confirms collection) with `RP-TX-...` tracking codes and visual stepper progress.
7. **User Profile & Support Tickets** (`profile.php`, `complaints.php`, `api/profile_api.php`, `api/complaints_api.php`)
   - Profile/password management, notification inbox, and issue/complaint reporting (`RP-CMP-...`).
8. **Administrator Portal** (`admin.php`, `api/admin_api.php`)
   - Platform KPIs, Chart.js analytics, NGO document verification (`verified` / `rejected`), user management, listing moderation, request oversight, and complaint resolution.
9. **Donation History & Reports** (`history.php`, `export_report.php`)
   - Monthly and yearly redistribution summaries with **CSV** download and printable **PDF** report export.

---

## Database Schema (`RePlate`)

Defined in [`database/schema.sql`](database/schema.sql):
- `Users`
- `DonorProfiles`
- `RecipientProfiles`
- `FoodDonations`
- `CollectionRequests`
- `DonationTransactions`
- `Complaints`
- `Notifications`

---

## Local Setup & Running

### 1. Configure Environment
Copy `.env.example` to `.env` and update your MySQL/MariaDB credentials:
```env
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=RePlate
DB_USER=root
DB_PASS=
APP_TIMEZONE=Asia/Kolkata
```

### 2. Initialize Database & Demo Accounts
Run the installer once via CLI or browser:
```bash
php database/install.php
```
This creates the `RePlate` database, all 8 tables, and sample demo accounts (password for all demo accounts: `RePlate@123`):
- **Admin:** `admin@replate.org`
- **Donor (Restaurant):** `donor@greenbistro.com`
- **Donor (Hotel):** `events@grandpalacehotel.com`
- **NGO (Verified):** `ngo@hopeplate.org`
- **NGO (Pending Verification):** `ngo@annadanam.org`
- **Recipient:** `recipient@communitycare.org`

### 3. Start Local Server
```bash
php -S 127.0.0.1:8000 router.php
```
Open `http://localhost:8000/` in your browser.

*(For XAMPP Apache, place the project in `htdocs/replate`, start Apache and MySQL, and visit `http://localhost/replate/`.)*

---

## Cloud Deployment

- **Docker / Railway / Render / Fly.io:** Build with the included [`Dockerfile`](Dockerfile) (PHP 8.2 + Apache + `pdo_mysql` + `mysqli`), attach a MySQL 8 database, and set `MYSQL_URL` (or `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).
- **Shared PHP/MySQL Hosting:** Upload the project files, import [`database/schema.sql`](database/schema.sql) via phpMyAdmin, configure `.env`, and run `database/install.php` once if you want demo seed data.
