# TradeAvenue Decision Support System

A web-based Point-of-Sale, Inventory Management, and Decision Support System built for a consumer goods trading business in Malabon. It replaces the owner's Excel-based record keeping with one database, and uses that data to forecast sales, flag stock problems, and answer questions in plain language.

Capstone project, University of the East – Caloocan (2025–2026), built by a team of five. I was the group leader.

<!-- Add screenshots to docs/screenshots/ and link them here, for example:
![Dashboard](docs/screenshots/dashboard.png) -->

## What it does

The system has three connected modules that share one MySQL database.

**Point-of-Sale.** Records sales transactions, prints receipts, and tracks customers and their purchase history.

**Inventory Management.** Tracks products, categories, stock levels, and stock movement, and automatically deducts stock when a sale is made.

**Decision Support System (DSS).** Reads the live sales and inventory data and applies 15 analytical algorithms:

1. Weighted Moving Average forecasting
2. Linear Trend Factor analysis
3. MAE/MAPE accuracy scoring
4. ABC inventory classification
5. Stock velocity and days-to-stockout
6. Gross margin and net profit estimation
7. Period-over-period comparison
8. Capital-at-risk and dead stock detection
9. Price elasticity of demand simulation
10. Discount campaign break-even simulation
11. Reorder point with safety stock
12. Customer RFM-style ranking
13. Peak hour and peak day analysis
14. Inventory stock health scoring
15. 7-day compounding forecast projection

An **AI chatbot** inside the DSS lets staff ask questions about sales trends, inventory, and business performance. It uses the Groq API and answers from the system's live data.

**Roles.** Staff sign in with one of six roles, each with its own dashboard: admin, cashier, stocker, supervisor, DSS analyst, and security. A team portal and activity logs cover user management and auditing.

## Tech stack

PHP, MySQL/MariaDB, JavaScript, HTML, CSS, Chart.js, Groq API (REST), PHPMailer (password reset emails).

## My contributions

- Led the team and the requirements gathering with the business owner
- Designed the database architecture
- Built the POS, inventory, and decision support modules
- Wrote the thesis documentation and system evaluation

The system was evaluated against ISO 25010 by 10 respondents from the business and scored 3.65 out of 4 overall.

## Running it locally

You need PHP 8+, MySQL or MariaDB (XAMPP works), and [Composer](https://getcomposer.org/).

1. **Get the code.** Clone this repo into your web root (for XAMPP: `htdocs/tradeavenue`).
2. **Create the database.** In phpMyAdmin, create a database named `dss_db`, then import these files in order:
   - `database/schema.sql`
   - `database/updates.sql`
   - `database/sample_data.sql` (optional fictional demo data)
3. **Add your config files.** Copy each example and fill in your own values:
   - `db_connect.example.php` → `db_connect.php` (database login)
   - `groq_config.example.php` → `groq_config.php` (free key from [console.groq.com](https://console.groq.com/keys), needed for the chatbot)
   - `mail_config.example.php` → `mail_config.php` (Gmail app password, needed only for password reset emails)
4. **Install dependencies.** Run `composer install` to install PHPMailer.
5. **Open it.** Go to `http://localhost/tradeavenue/` and sign in. With the sample data, the demo login is `admin` / `ChangeMe123!`. Change that password right away.

## Project structure

```
├── Login.php, login_process.php   Authentication
├── *dashboard.php                 One dashboard per role
├── pos.php, process_sale.php      Point-of-Sale and receipts
├── inventory.php, manage_*.php    Inventory, categories, customers, team
├── dss.php, ai_query.php          Decision support analytics and AI chatbot
├── reports.php, performance.php   Reports and staff performance
├── logs.php                       Activity logs
├── database/                      Schema, updates, and sample data
├── images/, style.css, script.js  Front-end assets
└── *.example.php                  Config templates (copy and fill in)
```

## Security notes

- Passwords are stored as bcrypt hashes and checked with `password_verify`.
- Database, API key, and email credentials are kept out of the repository. Only the `*.example.php` templates are committed.
- `uploads/` is for user-uploaded images and is not committed.

## About the database files

`schema.sql` was exported early in development, so `updates.sql` adds the later changes the code needs (extra roles, the profile image column, and the password reset and calendar notes tables). It was reconstructed from the code. If anything doesn't match, replace both with a fresh structure-only export from phpMyAdmin.

## License

No license is specified, so all rights are reserved. This was built for a real business and an academic requirement. Contact me if you'd like to reuse any part of it.

## Author

**Juan Miguel Evangelista** · [Portfolio](https://miguel.ct.ws/index.html?i=1) · [GitHub](https://github.com/wan-miguel) · [LinkedIn](https://www.linkedin.com/in/juan-miguel-evangelista-454166452/)

**Clarence Bayron**

**Marjorie Ann Moina**

**Eulene Margarette Peñalosa**

**Mondrian James Vicente**
