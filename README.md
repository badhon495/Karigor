<div align="center">

<img src="public/favicon.svg" alt="" width="88">

# Karigor

![Laravel](https://img.shields.io/badge/Laravel-13.x-red?style=flat-square&logo=laravel)
![PHP](https://img.shields.io/badge/PHP-8.4+-blue?style=flat-square&logo=php)
![SQLite](https://img.shields.io/badge/SQLite-Database-003B57?style=flat-square&logo=sqlite)

Online booking for a car workshop. Customers choose their mechanic and a two-hour time, and the workshop runs its day from one admin panel.

[Live demo](https://karigor.onrender.com/) · [Screenshots](#screenshots) · [Features](#features) · [Run it locally](#run-it-locally)

</div>

![Home page with the free times of each mechanic](docs/screenshots/home.png)

The live demo is on free hosting, so the first page can take up to a minute to open.

## Screenshots

All names, numbers and cars are made-up demo data.

### For customers

| Book several specialists in one visit | See, change and cancel appointments |
|---|---|
| ![Booking page with two mechanics picked](docs/screenshots/book.png) | ![List of a customer's appointments](docs/screenshots/account.png) |

An invoice, and the site on a phone:

<p>
  <img src="docs/screenshots/visit.png" alt="Invoice with the work done and the charge" width="48%">
  <img src="docs/screenshots/phone-home.png" alt="Home page on a phone" width="22%">
  <img src="docs/screenshots/phone-account.png" alt="Appointments on a phone" width="22%">
</p>

### For the workshop

![One day in the admin panel, with mechanics by time](docs/screenshots/admin-day.png)

| Appointments | Mechanics |
|---|---|
| ![Searchable list of appointments](docs/screenshots/admin-appointments.png) | ![List of mechanics and the form to add one](docs/screenshots/admin-mechanics.png) |

## Features

### Customers

- **Book without an account.** Pick a date, a mechanic and a time, up to 60 days ahead. Times that are taken are crossed out.
- **Find the right mechanic.** Tick what the car needs, and only the mechanics who do that work are shown.
- **Several specialists in one visit.** Each at a different time, with a note on what to look at. The visit is booked whole or not at all.
- **A page for each booking.** It has the job status, a calendar file, a print view and the invoice.
- **Look up a booking** with a phone number or car licence number. Seeing all details needs both, because anyone can read a licence plate.
- **An optional account** remembers contact and car details, fills in the booking form and lists all appointments. Log in with an email or phone number.
- **Change or cancel online** after logging in. This works for bookings made with the account, or made without it but with the same phone number and email.
- **Emails** confirm a booking, remind the customer the evening before, and say when the car is ready. See [Email](#email) to switch them on.

### Workshop admins

- **Day view:** mechanics by time, with a print view.
- **Appointments:** search, move to another date, time or mechanic, and delete.
- **Jobs:** set the status, the work done and the charge, and open the service history of a car.
- **Mechanics:** add and edit them with a photo and a specialty, stop and restart their bookings, or add a new specialty with a description for customers.
- **Days off:** plan closed days and mechanic leave. These can not be booked.
- **Customer issues:** read messages and mark them as resolved.
- **Blocked customers:** delete all of someone's fake bookings and block them.
- **Admins and log:** add other admins, and see who changed what.
- **Own profile:** choose the two pages shown in the header, and change the password.

### Booking rules

- A mechanic takes at most 4 cars a day, one at a time. The database itself refuses double bookings.
- A car can not be with two mechanics at the same time.
- Against fake bookings, one phone number can hold 8 upcoming appointments, and one internet connection can make 10 bookings a day. The connection is stored as a scrambled code, not as an address. Admins can book past these limits for customers who call.
- Forms accept English text only, and every field has a limit. The shared limits are in `app/Support/Rules.php`.

## Run it locally

You need [Git](https://git-scm.com/downloads), PHP 8.4 or newer, and [Composer](https://getcomposer.org/download/). There is nothing to build, so Node.js is not needed.

<details>
<summary><strong>Install these on Ubuntu or Debian</strong></summary>

```bash
sudo apt update
sudo apt install git composer php8.4-cli php8.4-xml php8.4-sqlite3 php8.4-mbstring php8.4-curl php8.4-zip
```

If your system has a newer PHP, such as 8.5, change the number in the package names. `php -v` shows your version.

</details>

<details>
<summary><strong>Install these on Windows</strong></summary>

1. Install [Git](https://git-scm.com/download/win) with the default settings.
2. Download PHP from [windows.php.net](https://windows.php.net/download/), extract it to `C:\php` and add that folder to your `PATH`.
3. In `C:\php`, copy `php.ini-development` to `php.ini`. Open it and remove the `;` in front of `extension_dir = "ext"` and these lines: `extension=curl`, `extension=fileinfo`, `extension=mbstring`, `extension=openssl`, `extension=pdo_sqlite`, `extension=sqlite3` and `extension=zip`.
4. Run the [Composer installer](https://getcomposer.org/download/).

Use Git Bash for the commands below.

</details>

1. Download the project and its packages:
   ```bash
   git clone https://github.com/badhon495/Karigor
   cd Karigor
   composer install
   ```

2. Create the settings file and its secret key:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Create the database and fill it with demo data. Answer **Yes** when it asks to create the SQLite database:
   ```bash
   php artisan migrate --seed
   ```

4. Start the site:
   ```bash
   php artisan serve
   ```

5. Open [http://localhost:8000](http://localhost:8000).

### Demo logins

| | Page | Email | Password |
|---|---|---|---|
| Customer | [/account/login](http://localhost:8000/account/login) | `customer@karigor.example` | `karigor-demo` |
| Admin | [/admin/login](http://localhost:8000/admin/login) | `demo@karigor.example` | `karigor-demo` |

The two logins are separate, so each works only on its own page. No public page links to the admin login.

> [!WARNING]
> Anyone can read these passwords. Never use demo data on a site with real customers. The demo admin stops working when `DEMO_DATA` is not `true`, but visitors may have added other admins, so start a real site with an empty database.

To create your own admin:

```bash
php artisan admin:create you@example.com
```

### Later on

- After downloading a new version, run `composer install` and `php artisan migrate`.
- The demo data covers about two weeks. Run `php artisan db:seed` again to fill new days. It never changes existing records.
- If double bookings from an older version are in the way, `php artisan appointments:protect` lists them. Sort them out and run it again.

### Using PostgreSQL

The live demo uses PostgreSQL. To use it, install the PHP extension `pdo_pgsql` and set these in `.env`:

```env
DB_CONNECTION=pgsql
DB_HOST=your-postgres-host
DB_PORT=5432
DB_DATABASE=your-database-name
DB_USERNAME=your-username
DB_PASSWORD=your-password
```

### Email

By default, emails are only written to `storage/logs/laravel.log`. To send them, set `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_ADDRESS` from your mail provider. Password reset uses email too.

Reminders also need `php artisan schedule:work` running next to the web server. The Docker image does this by itself.

### If something goes wrong

| Problem | Fix |
|---|---|
| `could not find driver` | Install or enable the SQLite extension for PHP: `php8.4-sqlite3` on Ubuntu, `pdo_sqlite` on Windows |
| `No application encryption key has been specified` | `php artisan key:generate` |
| `no such table` or `no such column` | `php artisan migrate` |
| Port 8000 is in use | `php artisan serve --port=8001` |
| Permission denied in `storage` (Linux, Mac) | `chmod -R u+rwX storage bootstrap/cache` |
| A change in `.env` does nothing | `php artisan config:clear`, then restart the server |

For anything else, read the end of `storage/logs/laravel.log`.

To start over, run `php artisan migrate:fresh --seed`. **This deletes everything in the database.**

## Deploying with Docker

The `Dockerfile` serves the app on port 10000. Migrations run when the container starts.

| Variable | Purpose |
|---|---|
| `APP_KEY` | Required. Get one with `php artisan key:generate --show` |
| `DB_CONNECTION`, `DB_HOST`, ... | Your database, as in [Using PostgreSQL](#using-postgresql) |
| `WORKSHOP_PHONE`, `WORKSHOP_EMAIL` | Shown to customers who want to change a booking made without an account |
| `APP_URL` | The public address, used for links in emails. Render sets this by itself |
| `DEMO_DATA=true` | Adds demo data and shows the demo admin login |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Creates your own admin (password of at least 8 characters) |

## Tests

```bash
php artisan test
```

The tests use a temporary database in memory, so your own data is not touched.

## Contributing

Contributions are welcome! Please feel free to submit a Pull Request.

## License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

---

<div align="center">
  <p>⭐ Star this repo if you found it helpful!</p>
</div>
