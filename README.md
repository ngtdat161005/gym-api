# Gym API

PHP/PDO JSON API for the Gym Fitness course project. The API handles authentication, membership eligibility,
class schedules, bookings and administrator operations against the eight-table `gym_fitness` database.

The React application and SQL files are maintained in a separate repository:
[ngtdat161005/gym-fitness-react](https://github.com/ngtdat161005/gym-fitness-react).
This repository contains the PHP backend only.

```sh
git clone https://github.com/ngtdat161005/gym-api.git <XAMPP>/htdocs/gym-api
```

## Requirements

- XAMPP with Apache, PHP 8.2 and MariaDB 10.4.
- PHP extensions: `pdo_mysql` and `mbstring`.
- The schema and seed from `gym-fitness-react/database/gym_fitness.sql`.

No Composer installation is required by the current backend.

## Local setup

1. Place this repository at `<XAMPP>/htdocs/gym-api`.
2. If `config/db.php` does not exist, copy `config/db.example.php` to that path.
3. Set the database host, database name, MySQL port, user and password for your machine.
4. Start Apache and MySQL in XAMPP.
5. Import `database/gym_fitness.sql` from the frontend repository through phpMyAdmin when creating a fresh database.
6. Open `http://127.0.0.1/gym-api/public/plans.php` and check that it returns a JSON array.

The database name is `gym_fitness`. The example configuration uses port `3307`, matching the development machine;
the usual XAMPP MySQL port is `3306`. The MySQL port is independent of Apache's HTTP port.
Keep `config/db.php` local: it is excluded from Git. Do not publish real connection credentials.

**The seed contains `DROP TABLE` statements.** Export a backup before importing over data you need to keep.
The frontend repository also contains one-time migrations for older databases. A fresh import already includes
those schema and sample-data changes; inspect each migration before applying it.

Run the React application with `npm run dev` in its own repository. Its Vite proxy forwards `/gym-api/*`
to Apache at `http://127.0.0.1`. Calls made through that dev origin share the PHP session cookie.

## Request and response conventions

- Base path: `/gym-api/`.
- Non-empty request bodies must use `Content-Type: application/json`.
- Read endpoints return JSON arrays or objects; an empty list is `[]`.
- Errors return `{ "message": "..." }` with an HTTP error status.
- Numeric IDs and prices are JSON numbers. Permission and cancellation flags are booleans.
- Dates use `YYYY-MM-DD`; times use a 24-hour format. PHP/database calculations use Vietnam time.
- Authentication uses the PHP session cookie. Every restricted endpoint checks access on the server.

| Status | Meaning |
| --- | --- |
| 200 / 201 | Request succeeded / record created |
| 400 | Invalid input |
| 401 | No authenticated session |
| 403 | Role or membership does not permit the operation |
| 404 | Requested record was not found |
| 405 | Unsupported HTTP method |
| 409 | Duplicate, conflicting state or business-rule refusal |
| 415 | Unsupported request content type |
| 500 | Server/database error |

## Endpoints

### Authentication and public data

| Endpoint | Method | Access | Input or result |
| --- | --- | --- | --- |
| `auth/register.php` | POST | Public | `fullName`, `email`, `password`, optional `phone` |
| `auth/login.php` | POST | Public | `email`, `password`; returns the signed-in user |
| `auth/logout.php` | POST | Public/session | Clears the session and expires its cookie |
| `auth/me.php` | GET | Public/session | Current user or `null` |
| `public/plans.php` | GET | Public | Active membership plans |
| `public/categories.php` | GET | Public | Category IDs and names |
| `public/classes.php` | GET | Public | Optional `q`; classes and their assigned trainers |
| `public/trainers.php` | GET | Public | Trainers and classes taught |
| `public/sessions.php` | GET | Public | Optional `month`, `category`, `classId`; scheduled sessions |

### Account and member operations

| Endpoint | Method | Access | Input or result |
| --- | --- | --- | --- |
| `member/profile.php` | GET / POST | Signed-in account | Profile; POST updates `fullName` and optional `phone` |
| `member/change-password.php` | POST | Signed-in account | `currentPassword`, `newPassword` |
| `member/booking-status.php` | GET | Member | `sessionId`; own booking and membership eligibility |
| `member/book.php` | POST | Member | `sessionId` |
| `member/cancel.php` | POST | Member | `sessionId` |
| `member/my-bookings.php` | GET | Member | Upcoming and history arrays |
| `member/my-membership.php` | GET | Member | Current membership or `null`, plus history |

### Administrator operations

| Endpoint | Method | Input or result |
| --- | --- | --- |
| `admin/classes.php` | GET / POST | Classes; POST: optional `id`, `categoryId`, `name`, `description` |
| `admin/class-delete.php` | POST | `id`; refuses deletion when the class has sessions |
| `admin/trainers.php` | GET / POST | Trainers; POST: optional `id`, `name`, `specialty`, `biography`, optional `image` |
| `admin/trainer-delete.php` | POST | `id`; refuses deletion when the trainer has sessions |
| `admin/sessions.php` | GET / POST | GET: optional `from`, `to`; POST fields described below |
| `admin/bookings.php` | GET | Optional `sessionId`, `status` |
| `admin/members.php` | GET | Optional `q` for name/email search |
| `admin/member-details.php` | GET | `id`; member details and membership history |
| `admin/assign-membership.php` | POST | `userId`, `planId`, `startDate` |
| `admin/plans.php` | GET / POST | Optional `id`, `tier`, `description`, `durationMonths`, `price`, `status` |
| `admin/plan-delete.php` | POST | `id`; only an unused plan can be deleted |

Session POST fields: optional `id`, `classId`, `trainerId`, `date`, `startTime`, `capacity`, `status`, `facility`
and optional `repeatMonth`. The server derives the end time; a client-supplied `endTime` does not override it.
For create/update endpoints, an absent/null/empty `id` creates a record; a positive `id` updates it.

## Business rules

- Registration creates a Member account without assigning a plan. Passwords must be 8–72 bytes,
  matching bcrypt's limit; registration and password change apply the same rule.
- Gold does not include group classes. Diamond and VIP eligibility comes from `membership_plans.can_book_classes`.
- Booking requires an active membership covering the session date, a scheduled future session,
  no existing booked row for that member/session, and capacity remaining on the server.
- Booking and cancellation use transactions and session-row locks. Rebooking reuses a previously cancelled row.
- Members may cancel only their own booking and at least `CANCEL_HOURS` before the session starts.
- Public/member schedule and eligibility responses do not expose capacity or remaining-seat counts.
- Starts must be whole hours. `SESSION_HOURS` and `SESSION_PERIODS` determine duration and period boundaries.
- Facilities are fixed codes: `district-1`, `district-7`, `thu-duc`.
- `repeatMonth: true` creates the selected weekday/time within the chosen month, skipping past start times
  and matching existing sessions. The batch is transactional; this is not a stored recurrence or series-wide edit.
- Admin cancellation preserves bookings. Member history identifies sessions cancelled by the gym.
- Capacity cannot be reduced below the number already booked.
- Assignments reject overlapping active date ranges. End dates use SQL `DATE_ADD`; validity is inclusive.
  A start date whose end date would fall outside the database date range is rejected with HTTP 400.
- Deactivating a plan stops new assignments but preserves the entitlement of memberships already assigned.
- Referenced classes, trainers and plans cannot be deleted. Assigned plans cannot change tier/duration.

Online payments, private PT appointments and facility management are outside this API's current scope.

## Structure

```text
admin/       Administrator endpoints
auth/        Registration, login, logout and current session
config/      Connection example and shared business constants
includes/    JSON responses, access checks and input helpers
member/      Profile, password, membership and booking operations
public/      Public catalog and schedule endpoints
```

## Verification and current limits

Check PHP syntax from the backend directory in PowerShell, using the PHP executable from your XAMPP installation:

```powershell
$phpExe = '<XAMPP>\php\php.exe'
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { & $phpExe -l $_.FullName }
```

Syntax checks do not establish correct authorization, persistence or concurrency behaviour.
The repositories do not currently contain a maintained automated regression suite.

Previously reported input boundaries, fixed in commit `bdf7b1b`:

- Registration now rejects passwords longer than 72 bytes with HTTP 400, as password change already did.
- An extreme membership start date that overflows `DATE_ADD` now returns HTTP 400 and rolls back, instead of HTTP 500.

## References

- [PDO prepared statements](https://www.php.net/manual/en/pdo.prepared-statements.php)
- [PDO transactions](https://www.php.net/manual/en/pdo.transactions.php)
- [Password hashing](https://www.php.net/manual/en/function.password-hash.php)
- [PHP session security](https://www.php.net/manual/en/features.session.security.management.php)
- [MariaDB FOR UPDATE](https://mariadb.com/docs/server/reference/sql-statements/data-manipulation/selecting-data/for-update)
