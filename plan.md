# Karigor audit and plan

Audit of the whole codebase on 24 December 2026, on branch `improve/audit-and-redesign`.
`[x]` is fixed on this branch. `[ ]` is still open.

## Do this before deploying

1. The old `admin@gmail.com` / `admin123` login is gone. On Render, set one of these or nobody can log in:
   - `DEMO_DATA=true` adds demo data and a public demo admin (`demo@karigor.example` / `karigor-demo`).
   - `ADMIN_EMAIL` and `ADMIN_PASSWORD` (at least 8 characters) create a private admin.
2. With the demo admin on, anyone can read and delete everything in that database. If the live database holds real people's bookings, clear them first.
3. Check the live `admins` table for accounts you do not recognise. The old login was public.
4. The container now listens on port 10000, Render's default. If the service has a `PORT` variable set to something else, remove it.
5. Six migrations run on the first start. They add indexes, columns and tables, and rewrite stored phone numbers as digits only and login emails in lowercase. Back up first if the data matters.

## Security

- [x] **Critical: hardcoded admin login.** `admin@gmail.com` / `admin123` worked on every install and was printed in the README. Removed. Admins are created with `php artisan admin:create`.
- [x] **Critical: third-party script on every page.** `custom.js`, from the bought template, loaded and ran `leostop.com/tracking/tracking.js`, including on the admin pages. Removed with the template.
- [x] **High: deletes worked by opening a link.** Appointments, mechanics and admins were deleted by GET requests with no CSRF check, so another site could trigger them for a logged-in admin. They now need DELETE and a token.
- [x] **High: outdated packages.** `composer audit` listed dozens of advisories in Laravel, Symfony, Guzzle and others. It now reports none.
- [x] **High: customer data in logs.** Every booking wrote names, phones and addresses to the log, and admin edits logged the full request.
- [x] **Medium: no login rate limit.** Now 5 tries a minute per address. Public forms allow 20.
- [x] **Medium: session handling.** The session ID was not renewed at login, and a deleted admin stayed logged in.
- [x] **Medium: raw exception text** was shown to admins.
- [x] **Medium: anyone with a phone number could see its bookings.** Track now needs the car licence number too. (Later relaxed: one of the two finds the date, time, mechanic and status; all details still need both, and changes need a login.)

## Bugs

- [x] Admin table: each row requested its slots three times. The second request read the "Loading" placeholder as the current slot, so rows lost their time and Update failed.
- [x] Admin table: validation errors were never shown, so a failed "Add mechanic" looked like nothing happened. After saving, the page also jumped back to the first tab.
- [x] Two people could book the same slot at the same moment. Bookings now lock the mechanic row.
- [x] Past dates, slots that had already started, and made-up slot names were accepted by the server.
- [x] Customers sharing a name could not book on the same day.
- [x] Any booking error cleared the whole form.
- [x] Choosing a mechanic before a date left the time field disabled.
- [x] If slots failed to load, the form stayed on "Loading Mechanics" for good.
- [x] An invalid `?date=` on the availability API was passed straight to the database.
- [x] Text over 191 characters failed in the database instead of showing a message.
- [x] The app ran in UTC, so "today" was wrong in Bangladesh until 6 AM. Now `Asia/Dhaka`; change it with `APP_TIMEZONE`. Timestamps saved earlier will read 6 hours early.
- [x] The production HTTPS setting used `env()`, which can be empty once config is cached. The app now also trusts the host's proxy, so it sees real visitor addresses.
- [x] About 12 missing CSS and JS files were requested on every page.
- [x] `composer install` failed on PHP 8.5. The app now supports 8.4 and 8.5.
- [x] The deploy script ended by publishing a Cloudinary package that is not installed.
- [x] `npm run build` pointed at files that do not exist, and nothing used its output. Removed.
- [x] The README suggested `migrate:fresh --force` for migration errors, which deletes all data. It now carries a warning.
- [x] The SQLite path is fixed in `config/database.php`, so tests following `phpunit.xml` would have wiped the local database. The test base class now forces an in-memory one.
- [x] Phone numbers were compared exactly, so `01712-345678` did not find `01712345678`. They are now stored and compared as digits, and `+880` counts as a leading 0.
- [x] Two bookings by one customer with different mechanics, sent at the same instant, could both pass the one-per-day check. Bookings for a day now run one at a time.
- [x] Rolling back two old migrations changed columns they had not created.
- [x] Engine numbers with letters were refused. Real ones usually have them.

## Speed

| | Before | After |
|---|---|---|
| Admin page, 63 appointments | 235 requests | 7 requests |
| Home page | 45 requests, many failing | 7 requests, none failing |
| Home page download | not measured reliably | 92 KB, before gzip |
| Files in `public/css` and `public/js` | about 8.7 MB | about 17 KB, plus 66 KB of fonts |
| Forced loading screen on home | 1.5 seconds | none |

- [x] Removed jQuery, Bootstrap, Font Awesome, Google Fonts, source maps and all template images.
- [x] The booking page ran two queries per mechanic. It now runs two in total.
- [x] The admin page loaded every appointment, issue, mechanic and admin at once. Each tab now loads its own data, 25 rows a page for appointments and issues.
- [x] Added database indexes for the date, mechanic and phone lookups.
- [x] The new Docker image has gzip, one-year caching for assets, and OPcache on.
- [x] Packages are installed when the image is built, not on every start, so waking from sleep is quicker.
- [ ] Render's free tier sleeps when idle, so the first visit can take up to a minute. Only a paid plan or a scheduled ping changes that.

## Design

The slot board, showing each mechanic and their four two-hour slots, is what sets this workshop apart, so it now leads the home page with live data. Clicking a free slot opens the booking form with it selected. Colours follow painted truck panels: yellow enamel, maroon lettering and a green trim. The typeface is Anek Bangla, which covers the Bangla and English names in one style.

- [x] Rebuilt every page with one small stylesheet, working from phone to desktop.
- [x] Replaced the success pop-ups with a message that shows the booked date, time and mechanic.
- [x] Admin rows are plain text with one shared Change dialog, instead of three form controls per row.
- [x] Labels, visible keyboard focus, a skip link and errors beside their fields.
- [x] Removed content that looked invented: four testimonials, "Since 2005", "certified technicians", the `+71 9087654321` number, the `admin@gmail.com` address and social links that went nowhere.
- [x] Admin appointments are sorted by date and time, and each row becomes a labelled block on phones.
- [x] Error pages (not found, expired, too many tries, server error) match the site.

## Added

- **Demo data** (`php artisan migrate --seed`): 6 mechanics, 18 days of appointments around today, 5 customer messages and a demo admin. It can be run again safely and only fills empty days. The footer says the site is a demo.
- **Customers** can change or cancel an upcoming appointment from My appointments, if they booked it while logged in, or with the same phone number and email as their account. Otherwise they call or email the workshop.
- **Admins** can search appointments, switch between upcoming and past, stop bookings for a mechanic who leaves, and mark issues as resolved.
- **GitHub Actions** runs the tests on PHP 8.4 and 8.5 for every pull request.

## Upgrades

| | Before | After |
|---|---|---|
| Laravel | 12.8 | 13.49 |
| Tinker | 2.10 | 3.2 |
| PHPUnit | 11.5 | 13.5 |
| PHP in Docker | 8.2.7 (June 2023) | 8.5 |
| Docker image | `richarvey/nginx-php-fpm` | `serversideup/php:8.5-fpm-nginx` |

Laravel 13 cannot run on the PHP in the old image, so the image had to change. The new one brings its own nginx config, so `conf/` and `scripts/` are gone. Unused packages (Sail, Pail, Faker) are removed.

## Added in the third round

- **Customer accounts**, optional: register, log in, reset a password, see and cancel appointments, and have the booking form filled in. Demo login: `customer@karigor.example` / `karigor-demo`.
- **Emails** for booked, changed and cancelled appointments, for customers who give an address. They need a mail server; see the README.

## Several specialists in one visit

The original one-appointment-per-day rule is replaced. A car can now see up to four mechanics in a day.

- One form: pick a mechanic for each time, with an optional note for each. A visit is booked whole or not at all.
- A car can only be in one place at a time. This is checked by licence and by engine number, whatever the spacing or case (engine numbers too short to be real are ignored), for customers and for admin changes.
- One phone number can hold 8 upcoming appointments, and one internet connection can make 10 bookings a day.
- Changing the date keeps the picks that are still free and names the ones it removed.
- If someone takes a slot first, the message says which one, and the other picks and notes stay.
- After logging in, the menu shows My appointments instead of Track appointment, and My profile (details and log out) instead of Log in.
- Track and My appointments group jobs into visits. Customers can cancel one job, or all that have not started, or add another specialist.
- One email covers the whole visit.
- A double click on Book sends one booking.

## Second audit

- [x] Password reset and email links used the address of the request, so a forged Host header could send a reset link to another site. They now use `APP_URL`.
- [x] Admin search treated any digit as part of a phone number: "METRO GA 11" found the wrong customer and "Tanvir 1" found everyone.
- [x] A phone like "0-----" or a licence like "---" was accepted, and the booking could then never be tracked.
- [x] On PostgreSQL, A@x.com and a@x.com were two accounts. Emails are now lowercase.
- [x] "+880 01712..." was stored as a different number from "01712...".
- [x] `/track?phone[]=1` and the same trick on the reset page gave a 500 error.
- [x] The home page could show a day with nothing free. It now skips to the next day with a free slot.
- [x] My appointments put the furthest date first. It now starts with the next visit, then past ones.
- [x] The track form lost what was typed after an error, and after a cancellation.
- [x] Moving an old appointment sent the customer an email about a past date.
- [x] `/admin` was a 404.
- [x] On 320px phones, admin search ran off the screen and "10-12 PM" wrapped.

## Everything on the ideas list

- [x] **Start from the problem.** Tick what the car needs and the right mechanics move to the top. The services on the home page link there.
- [x] **Confirmation page** for each booking, with a calendar file and a print view. The link is signed, so it can not be guessed.
- [x] **Day view for admins**: mechanics by time, today first.
- [x] **Mechanic photos.** Kept in the database, because many hosts erase uploaded files. The browser shrinks them first.
- [x] **Customers move their own appointment** until its time starts. The old time stays theirs until the new one is saved.
- [x] **Closed days, mechanic leave and a 60 day limit.**
- [x] **Edit a mechanic, change your own admin password.** A new password logs out that admin's other sessions.
- [x] **Job status**, with an email when the car is ready.
- [x] **Reminder email** the evening before.
- [x] **Service history** for each car, and an **invoice** for each visit.
- [x] **Log of admin changes.**

Not done:

- [ ] **Text messages.** Needs an account with a paid SMS provider.
- [ ] **Photos of the real workshop and people.** Needs the pictures.
- [ ] **Payments.** The invoice shows the charge, but not whether it is paid.

## Tests

There were none. There are now 55, covering all of the above: `php artisan test`.
