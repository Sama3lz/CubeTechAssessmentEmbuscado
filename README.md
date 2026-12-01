# CubeTech Events: Event Registration with QR Check-in

A mobile friendly web app. An organizer creates events with a capacity, attendees register and get a QR code ticket, and door staff scan the QR code (or type the code) to check people in.

Level reached: Level 3 (items 12 to 16 done). Item 17, Deployment, is not claimed. A live copy and database exist, but I have not confirmed the live site works yet (see [Known limitations](#known-limitations)).

## Tech stack

| Part 		  | Choice 								|
| --- 		  | --- 								|
| Language 	  | Plain PHP 8.2, no framework 					|
| Database 	  | MySQL / MariaDB through PDO (prepared statements everywhere) 	|
| QR generation   | qrcode.js in the browser. The QR contains exactly the ticket code 	|
| Camera scanning | jsQR and `getUserMedia` (phone or laptop camera) 			|
| Front end       | Hand written CSS (mobile first) and plain JavaScript 		|
| Server          | Apache from XAMPP locally. Any PHP host (Apache or nginx) when live |

## Setup (XAMPP)

The project lives in `C:\xampp\New folder\htdocs\CubeTech`.

1. Start Apache and MySQL in the XAMPP Control Panel.
2. Check the `.env` file. The XAMPP defaults work as they are: user `root`, empty password, database `cubetech_events`. 
3. Create the database, tables and demo data.
4. Open http://localhost/CubeTech/

The install creates a new database called `cubetech_events`. It does not touch any other database. The older version of this folder was moved to `htdocs\CubeTech_old_version_backup`.

### Demo staff logins

| Role 	     | Username    | Password         | Can do 											     |
| ----       | --------    | --------         | ------ 											     |
| Organizer  | `ops.lead`  | `4XR9xdIHoTNsy6` | Everything: events, attendees, cancel, promote, export, dashboard, staff accounts, audit log |
| Door staff | `door.staff`| `NSVNYQuW6wrpY5` | Check-in screen, read only attendee list, undo a mistaken check-in 			     |

Passwords are stored as bcrypt hashes (`password_hash`). Change them under Staff after the first sign in. These accounts are only for local demos. Never leave them on a live site.

### Demo data

Dates are relative to the day you install, so the demo always works.

| Event 						   | State 				   	    | Why it is there 					   |
| --- 							   | --- 				   	    | --- 						   |
| Cebu Dev Meetup 2026, Ayala Center Cebu, Function Room 2 | Published, capacity 30, happens today 	    | Check-in only works on the event day. 12 seats taken |
| Cebu Product & Design Night 				   | Published, full (15/15) with 3 on the waitlist | To see "Full", the waitlist and a promotion 	   |
| Cebu Startup Pitch Night 				   | Draft 					    | Not visible to attendees 				   |
| Cebu Cloud Study Jam 					   | Closed 					    | No new registrations 				   |
| Cebu Hack Day 2026 					   | Published, already ended 			    | Shown as "Ended" 					   |

`install.php` prints one real sample ticket (code and email) that you can try on Find my ticket. Staff can see every other code in Attendees.

## Deploying to a live server

The `.htaccess` files only work on Apache. On nginx they are ignored, so you have to add the same rules yourself (step 5).

1. Upload the app, but leave out `.env`, `database/install.php`, `database/seed.php` and this `README.md`. The installer and seed file create the demo accounts and demo data, and this README lists the demo passwords.
2. Create the database in your host's control panel. Most shared hosts do not let you run `CREATE DATABASE`. Select that database in phpMyAdmin, open Import, and import `database/schema_hosted.sql` from your computer. It has only the tables (the same ones as `schema.sql`), so it works in a database that already exists.
3. Create `.env` on the server from `.env.example`:
   - `APP_URL` is your `https://` address. It is used in email links.
   - `APP_KEY` is a new random 64 character hex string. Do not reuse the local one.
   - `APP_DEBUG=false`
   - `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` and `DB_PASS` are the values your host gives you. `DB_HOST` is often `localhost`, not `127.0.0.1`.
   - Fill in the `MAIL_*` values and set `MAIL_DRIVER=smtp` if you want real emails.
4. Add a staff account. The installer is not uploaded, so insert an organizer row into `staff_users` yourself, with a bcrypt hash made by PHP's `password_hash()`. Use your own password, never the demo ones.

5. Open the site over HTTPS (the camera needs it), sign in, and check that `/.env` and `/database/` give an error and not a file.

## Testing on a phone

- Registering, tickets, lookup and typed check-in work over plain HTTP on your Wi-Fi. Open `http://<your-PC-IP>/CubeTech/` on the phone and set `APP_URL` in `.env` to that address so email links match.
- Camera scanning needs HTTPS (or `localhost`). Browsers block the camera on plain `http://192.168.x.x`. To test it from a real phone, use an HTTPS tunnel (for example `ngrok http 80` or Cloudflare Tunnel) and open the `https://` address. Typing the code always works as a fallback.
- qrcode.js and jsQR load from a public CDN. To work offline, put copies at `assets/js/vendor/qrcode.min.js` and `assets/js/vendor/jsQR.js`. The app tries those first.

## Project structure

```
index.php  event.php  register.php  ticket.php  lookup.php     attendee pages
staff/     login, dashboard, events, event_form, attendees,
           checkin (and checkin_api), export, staff_users, audit   staff pages
includes/  config (.env), db (PDO), helpers, domain (all business rules),
           auth, mail (SMTP), layout, bootstrap
assets/    css/style.css   js/app.js (QR)   js/checkin.js (camera and counter)
database/  schema.sql (creates the DB and tables)
           schema_hosted.sql (tables only, for hosts)
           install.php   seed.php (demo data)
storage/   mail/ (emails when MAIL_DRIVER=log)   logs/
.env.example
```

`includes/domain.php` holds every rule (capacity, duplicates, waitlist, check-in). The pages only call it, so the rules are enforced on the server no matter what the screen shows.

## Look and feel

Every event is drawn as a ticket. Listings have a date stub and a dashed perforation, the QR ticket has notched sides, and the check-in result is a solid colour panel that has text and an icon as well as colour. All the styling is in `assets/css/style.css`. Headings use Bricolage Grotesque and body text uses Hanken Grotesk, loaded from Google Fonts. Without internet the pages fall back to the system font. The logo is a white ticket icon.

## Data model

```
staff_users    id, name, username (unique), password_hash, role (organizer|door), is_active, created_at
events         id, title, description, venue, starts_at, ends_at, capacity (at least 1),
               status (draft|published|closed), ticket_prefix, created_by, created_at, updated_at
registrations  id, event_id, full_name, email, mobile, ticket_code (UNIQUE),
               status (confirmed|checked_in|waitlisted|cancelled), registered_at, promoted_at,
               cancelled_at, cancelled_by, checked_in_at, checked_in_by,
               checkin_undone_at, checkin_undone_by,
               active_key (generated: event_id:email while not cancelled, UNIQUE)
audit_logs     id, staff_user_id, action, event_id, target_id, details, created_at
rate_limits    bucket, hits, window_start
```

All times are stored as `DATETIME` in Cebu time (Asia/Manila, UTC+8). PHP sets that time zone and every database connection runs `SET time_zone = '+08:00'`. On screen, times use the 12 hour clock with AM/PM.

## Features

Attendee (no sign in)
- Event list with date, start and end time (Cebu time), venue and "12 of 30 spots left". Past events are grouped under "Past events" with an Ended badge. Only Published events are shown.
- Event details with a Register button. It is disabled and marked Full when no seats are left, and there is a Join the waitlist option.
- Registration form: full name, email and Philippine mobile number (`09XXXXXXXXX`, spaces and dashes are ignored). Errors show next to each field.
- Phone friendly ticket page: event, date, time, venue, name, ticket code and a big QR code at the top. Waitlisted people see their position (`#3 on the waitlist`) and no QR.
- Find my ticket: ticket code plus email or mobile. A wrong combination only shows "Ticket not found". You can cancel your own registration from there.
- Confirmation email with the ticket details and a signed link to the QR ticket page, and an email when you are promoted from the waitlist.

Staff and organizer
- Sign in with roles, Organizer and Door staff. The role is checked on the server for every page and action.
- Events: create, edit and close. Status is Draft, Published or Closed. The end must be after the start, capacity must be at least 1, and capacity cannot go below the number already registered.
- Attendees: totals (`registered / capacity`, `checked in / registered`, waitlisted, cancelled), search by name, code, email or mobile, status filter, cancel, promote the first person on the waitlist, undo a check-in, and CSV export. The CSV is UTF-8 with a BOM, mobile numbers keep their leading 0 in Excel, and cells are protected against formula injection.
- Dashboard: capacity, confirmed, waitlisted, cancelled, checked in and no-shows for every upcoming event. Confirmed includes people already checked in, because that is the number that counts toward capacity. No-shows are confirmed people who did not check in, and they only show after the event starts.
- Check-in screen: pick the event, then scan with the camera or type or scan a code. Results use text, colour and an icon: green Checked in (with the name), yellow Already checked in (with the first time), red Invalid ticket, On waitlist (not confirmed), Cancelled, or Not event day. A live counter like "8 / 13 checked in" updates after each scan and every 10 seconds for other phones. Camera results stay for 2 seconds, then the scanner is ready for the next ticket. It also works without JavaScript (plain form post).
- Undo check-in records who undid it and when, and it also goes in the audit log.
- Staff accounts (add, deactivate, reset password) and an Audit log (event created or edited, registration cancelled, waitlist promotion, check-in, undo check-in, exports) that shows who did what and when.

## Booking rules (enforced in `includes/domain.php`)

- Capacity counts Confirmed and Checked in. Waitlisted and Cancelled do not count.
- One active registration per email per event. Cancelled registrations do not block registering again.
- Check-in works only for a Confirmed ticket, for the event selected on the check-in screen, on the event day, and only once.
- A cancelled ticket frees one seat. A checked in registration cannot be cancelled, by the attendee or by staff.
- Waitlist order is first come, first served. Staff promote the first person.

### How the race conditions are handled (Level 3, item 13)

- Last spot. Registering, waitlist promotion and capacity edits run in a transaction that first takes a row lock on the event (`SELECT ... FOR UPDATE`). Simultaneous requests are handled one after another, and each one counts the taken seats again. The first gets the seat and the others become waitlisted (or see "Full"). A database `UNIQUE` key on a generated `active_key` column (`event_id:email`, `NULL` once cancelled) is a second safety net against duplicate registrations.
- Same ticket scanned by two phones. Check-in is one atomic statement: `UPDATE registrations SET status='checked_in' ... WHERE id=? AND status='confirmed'`. Only one request sees "1 row affected" and shows Checked in. The other one reads the row again and shows Already checked in with the first time. Cancel and undo use the same pattern.

### Secure QR content (item 14)

- The ticket code is made with PHP's `random_int` (a secure random source). It is a 2 to 5 letter event prefix plus 12 random characters from a 31 character alphabet without look alike letters (about 2^59 possibilities), for example `CDM-7K3P-9QX2-M4TH`. The QR contains exactly that text.
- Codes are never sequential. Made up, sequential or edited codes are simply "Invalid ticket". The input is normalised (case, spaces, dashes) before the lookup.
- Rate limiting is stored in the database, per IP or per staff member: ticket lookup 10 failures in 10 minutes, sign in 10 failures per IP and 6 per username in 10 minutes, registration 20 in 10 minutes, check-in 120 scans a minute and 25 invalid codes in 5 minutes.
- Opening a ticket page needs proof: registering in the same browser, code plus email or mobile on Find my ticket, or the HMAC signed link in the confirmation email. Otherwise you are sent to the lookup page and nothing is shown.

### Email (item 15)

Set `MAIL_DRIVER=smtp` and fill in `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USERNAME` and `MAIL_PASSWORD` in `.env`. A Mailtrap sandbox works: `sandbox.smtp.mailtrap.io`, port 2525, `tls`. The built in mailer speaks SMTP with STARTTLS or SSL and AUTH LOGIN. The default `MAIL_DRIVER=log` writes each email as an `.eml` file in `storage/mail/`, so you can read it without any mail server. Keys live only in `.env` (git ignored).

### Security basics

- Passwords are hashed with bcrypt. Secrets are only in `.env` (`.env.example` has fake values).
- Prepared statements for every query. Output is escaped with `htmlspecialchars`.
- A CSRF token on every POST (including the check-in API), a session cookie with `HttpOnly` and `SameSite=Lax` (and `Secure` on HTTPS), a new session id at sign in, and a `next` parameter that cannot redirect off the site.
- Staff pages check the role on the server. `includes/`, `database/*.sql`, `storage/` and `.env` are blocked by `.htaccess` on Apache (see the nginx rules above for nginx).
- Security headers: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` and `Permissions-Policy` (camera for this site only).

## Acceptance checklist

The three level tables below are the results of my original test run, done before the UI redesign. I ran an automated script (an HTTP client against Apache and MariaDB, 117 checks, including truly simultaneous requests for the race tests) and checked by hand in the browser at phone size. I did not repeat all of it after the redesign. Items that need real hardware or an online host are marked.

### Re-checked after the UI redesign

I checked these again in the browser, in a phone sized and a desktop sized window, after the new look went in:

| What | Result |
| --- | --- |
| Event list shows upcoming and past events with a date stub, venue and a spots left or Full badge | Pass |
| Event detail page shows date, time, venue and spots taken | Pass |
| Find my ticket with a correct code and email opens the ticket with its QR code and ticket code | Pass |
| Staff sign in works with a newly generated bcrypt hash, and door staff land on the check-in page | Pass |
| Check-in with a made up code shows the red "Invalid ticket" result and adds it to Recent scans | Pass |
| Organizer dashboard shows per event counts and a Status column (Published, Closed, Draft) | Pass |

Everything else in the level tables below was not run again after the redesign, including the two race condition tests, the QR decode and the email checks.

### Level 1: all pass

| # | Check | Result |
| - | --- | --- |
| 1 | Register on a phone sized screen and see a ticket with a QR code | Pass |
| 2 | QR scanned with a phone app shows the same ticket code | Pass. The rendered QR was decoded with a QR decoder and matches the ticket code. Not yet tried with a real phone app |
| 3 | Refresh, then find the ticket again with code and email | Pass |
| 4 | Wrong code or wrong email shows "Ticket not found" and no details | Pass |
| 5 | Same email twice for one event is blocked | Pass |
| 6 | Bad email and a 10 digit mobile both show errors | Pass |
| 7 | Seeded full event shows "Full" and Register is disabled | Pass |
| 8 | Staff page while signed out goes to the sign in page | Pass (all staff pages and the check-in API) |
| 9 | Valid ticket shows green "Checked in" with the name | Pass |
| 10 | Same ticket again shows yellow "Already checked in" with the first time | Pass |
| 11 | Made up code, and a real code from another event, show "Invalid ticket" | Pass |
| 12 | Attendee list shows correct registered and checked in totals | Pass |

### Level 2: all pass

| # | Check | Result |
| - | --- | --- |
| 1 | Draft event is hidden, and appears once published | Pass |
| 2 | End before start is blocked | Pass |
| 3 | Lowering capacity below the registered number is blocked with a message | Pass |
| 4 | Fill an event, join the waitlist, see your position | Pass |
| 5 | Scan a waitlisted ticket and see "On waitlist, not confirmed" | Pass |
| 6 | Cancel a confirmed registration: spots left goes up by 1 and a scan shows "Cancelled" | Pass |
| 7 | Promote the first waitlisted person and they get a working ticket | Pass (checked in successfully on the event day) |
| 8 | Cancelling a checked in registration is blocked | Pass (attendee and staff) |
| 9 | Undo a check-in: can be checked in again, and the undo is recorded | Pass |
| 10 | Dashboard counts match the list, and the CSV export opens correctly in Excel | Pass for the counts and the CSV format (UTF-8 BOM, leading zeros). Not opened in Excel itself |

### Level 3

| # | Check | Result |
| - | --- | --- |
| 1 | Scan a ticket from another phone's screen with the camera, then be ready for the next scan | Pass in simulation. A simulated camera stream showing the QR was decoded, checked in, reset after 2 seconds and scanned the next ticket. Not yet tried with a real phone camera |
| 2 | Two browsers register for the last spot at the same moment and only one gets it | Pass. 6 simultaneous requests for 1 seat gave 1 confirmed and 5 waitlisted |
| 3 | Two devices check in the same ticket at once and only one says "Checked in" | Pass. 6 simultaneous scans gave 1 "Checked in" and 5 "Already checked in" |
| 4 | Guessed or edited ticket codes are never valid | Pass |
| 5 | Registration and promotion emails arrive in a sandbox inbox with the QR or ticket link | Partly verified. Emails with the signed ticket link are generated (log driver) and the SMTP client was tested against a local test SMTP server. Not tested against a real Mailtrap inbox (the STARTTLS path is untested) |
| 6 | Door staff cannot create or edit events, but the Organizer can | Pass (403 on every organizer page and action) |
| 7 | Deployed link works on a phone over HTTPS, including the camera | Not done. A live copy and database exist, but the live site was returning 403 Forbidden from nginx because the nginx rules above had not been applied yet, so I am not claiming this |

## Known limitations

- Deployment is not confirmed. The app is ready to deploy (plain PHP and MySQL, secrets in `.env`, cookies that work on HTTPS) and a live copy with its database exists, but I have not confirmed the live site works, so Level 3 item 17 is not claimed. Follow [Deploying to a live server](#deploying-to-a-live-server). On nginx the `.htaccess` protections do not apply, so the nginx rules in step 5 are required. Do not upload `database/install.php` or `database/seed.php`.
- I did not have a real phone camera, a real phone QR app, Excel or a live Mailtrap inbox while building, so those checks are simulated or partial, as marked above.
- qrcode.js and jsQR load from a CDN unless local copies are added (there are no subresource integrity hashes).
- A spot freed by a cancellation is open to anyone registering until staff promote the waitlist. There is no automatic reservation for waitlisted people, so staff should promote quickly.
- Waitlist promotion is manual on purpose. Staff cancelling a registration does not email the attendee.
- Rate limiting identifies clients by IP address only (`REMOTE_ADDR`), so many people behind one shared IP share one limit.
- Events are single day (one date with a start and end time).
- Set `CHECKIN_ANY_DAY=true` in `.env` only for demos where you need to check in an event that is not happening today.
