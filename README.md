# FixMate

Book a certified plumber, electrician or AC technician, and follow the job from booking to payment.
CSE370 Database Systems project. Plain PHP and MySQL, with every query written in SQL (PDO, no ORM).

## Run it on any computer

1. Install [XAMPP](https://www.apachefriends.org) with PHP 8.1 or newer, and start **Apache** and **MySQL**.
2. Put this folder in `C:\xampp\htdocs\`. It can have any name; these steps use `fixmate`.
3. Open `http://localhost/phpmyadmin`, click **Import**, choose `database/fixmate_db.sql`, and click **Import**.
4. Open `http://localhost/fixmate`.

Importing the file again resets the demo data. If MySQL has a password or another port, change it in `includes/config.php`.

## Demo accounts

The password is `fixmate123` for all of them.

| Role | Name | Phone |
|---|---|---|
| Customer | Rahim Uddin | 01711000001 |
| Technician | Jahid Hossain | 01812000001 |
| Admin | Tahmid Rahman | 01700000001 |

## Where everything is

```
fixmate/
├── index.php  login.php  logout.php
├── features/     one file per feature, f01 to f13
├── includes/     shared code: app.php, config.php, menu.php, header.php, footer.php
├── assets/       style.css, and vendor/ (Bootstrap, Chart.js, fonts, icons)
├── database/     fixmate_db.sql: tables, demo data, triggers
├── uploads/      certificates uploaded by technicians
└── docs/         EER diagram, relational schema, demo script
```

| Feature | File | Owner |
|---|---|---|
| F1 Customer account and login | `f01_customer.php`, `login.php` | Member 1 |
| F2 Service and technician browsing | `f02_browse.php` | Member 1 |
| F3 Slot booking | `f03_bookings.php` | Member 1 |
| F4 Reviews and ratings | `f04_reviews.php` | Member 1 |
| F5 Technician registration and certificates | `f05_technician.php` | Member 2 |
| F6 Weekly availability | `f06_availability.php` | Member 2 |
| F7 Job progress tracking | `f07_jobs.php` | Member 2 |
| F8 Booking history and audit log | `f08_monitor.php` | Member 3 |
| F9 Payment | `f09_payments.php` | Member 3 |
| F10 Vouchers and discounts | `f10_offers.php` | Member 3 |
| F11 Dispute resolution | `f11_disputes.php` | Member 3 |
| F12 Notifications | `f12_notifications.php` | Member 2 |
| F13 Earnings dashboard | `f13_earnings.php` | Member 3 |

## Working together

- Pull before you start: `git pull`.
- Work on your own branch, such as `f07-jobs`, and change only your feature's file.
- Tell the others before changing `includes/`, `assets/` or `database/`, because everyone uses them.
- Open a pull request, let one teammate try it, then merge into `main`. `main` must always run.
- After pulling a change to `database/fixmate_db.sql`, import it again.
