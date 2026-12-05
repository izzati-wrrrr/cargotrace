# CargoTrace

Cargo and shipment tracking for international freight. Final project (UAS) for **Web Programming 2**.

- **Live demo:** <https://YOUR-DOMAIN> *(add the address after deployment)*
- **Repository:** <https://github.com/izzati-wrrrr/cargotrace>
- **Author:** *Your Name* (*Student ID*)

---

## 1. Problem and goal

Shipment information for cross-border cargo is scattered across carriers, spreadsheets and chat messages. Customers cannot see the current status or travel history of their cargo, and delays or incidents are noticed late.

CargoTrace puts shipment records, tracking history, ETA and delay rules, exception handling, and a world map in one web application with three roles: **Admin**, **Logistics Operator** and **Customer**. A REST API exposes the same business rules.

## 2. Features

**Admin**
- Manage users (create, edit, change role, deactivate; accounts are never deleted so history stays intact)
- Manage carriers and locations; find a location's coordinates with an OpenStreetMap search or by clicking the map
- Configure delay thresholds, the company base currency, and refresh exchange rates
- Read the audit log (who changed what, with old and new values)
- Everything an operator can do

**Logistics Operator**
- Create and edit shipments (editing is only possible before pickup)
- Move shipments through the status lifecycle, add tracking events, update the ETA
- Report and resolve exceptions (customs hold, weather delay, port congestion, damage, misrouting, documentation issue)
- Dashboard, filtered reports and CSV export

**Customer**
- See only their own shipments: status, ETA with the reason behind any delay, timeline, route map, exceptions
- In-app notifications when status, ETA or exceptions change
- Freight cost shown in the currency of their choice

**Dashboard:** KPI cards (total, in transit, delivered, delayed, open exceptions), on-time delivery rate, average delay, exception resolution time, shipments by status, delay rate by carrier, a world map of active shipments, and recent shipments.

## 3. Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.4, Laravel 13 |
| Database | MySQL 8 |
| Frontend | Blade templates, Tailwind CSS 4 (Vite), vanilla JavaScript |
| Maps | Leaflet with OpenStreetMap tiles |
| Charts | Chart.js |
| API authentication | Laravel Sanctum (personal access tokens) |
| Testing | PHPUnit through `php artisan test` |
| Server (production) | Ubuntu, Nginx, PHP-FPM, Let's Encrypt |

## 4. Getting started (local)

### Requirements

- PHP 8.3 or newer (developed on 8.4) with the extensions `curl`, `fileinfo`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`
- Composer 2
- Node.js 22 or newer and npm
- MySQL 8

### Installation

```bash
git clone https://github.com/izzati-wrrrr/cargotrace.git
cd cargotrace

composer install
npm install

cp .env.example .env          # on Windows: copy .env.example .env
php artisan key:generate
```

Create an empty MySQL database named `cargotrace`, then set the `DB_*` values in `.env`.

```bash
php artisan migrate --seed    # tables, demo accounts, demo carriers/locations, default settings
php artisan rates:refresh     # downloads real exchange rates into the database
```

### Run

Use two terminals:

```bash
php artisan serve             # application on http://127.0.0.1:8000
npm run dev                   # Vite dev server for CSS and JS
```

### Demo accounts

| Role | Email | Password |
|---|---|---|
| Admin | admin@cargotrace.test | `password` |
| Operator | operator@cargotrace.test | `password` |
| Customer | customer@cargotrace.test | `password` |
| Customer | customer2@cargotrace.test | `password` |

These passwords are for local use only. The seeder reads `DEMO_PASSWORD` from `.env` and **refuses to run in production with the default password**.

### Demo data

The seeders create fictional carriers and 18 locations with approximate coordinates. Treat them as sample data: verify or replace the coordinates on the **Locations** page (OpenStreetMap search). Exchange rates are never seeded; they always come from the live API through `php artisan rates:refresh`.

### Configuration (`.env`)

| Key | Purpose |
|---|---|
| `DB_*` | Database connection |
| `APP_TIMEZONE` | Display timezone (default in this project: `Asia/Jakarta`) |
| `GEOCODER_USER_AGENT` | Identifies the app to Nominatim (required by its usage policy); include a contact email |
| `GEOCODER_URL` | Geocoding endpoint (optional, defaults to the public Nominatim server) |
| `DEMO_PASSWORD` | Password for demo accounts created by the seeder (required in production) |

## 5. Business rules

### Roles

| Capability | Admin | Operator | Customer |
|---|---|---|---|
| View shipments | all | all | own only |
| Create / edit shipment | yes | yes | no |
| Change status, update ETA, add tracking events | yes | yes | no |
| Report and resolve exceptions | yes | yes | view only (own shipments) |
| Delete shipment (soft delete) | yes | no | no |
| Reports and CSV export | yes | yes | no |
| Users, carriers, locations, settings, audit log | yes | no | no |

Authorization is enforced on the server with policies and middleware, not only by hiding buttons.

### Shipment lifecycle

```
CREATED -> BOOKED -> PICKED_UP -> IN_TRANSIT -> DELIVERED
   |          |
   +----------+--> CANCELLED   (only before pickup)
```

- Transitions are validated in `ShipmentService`; skipping a step or leaving `DELIVERED` / `CANCELLED` is rejected (HTTP 422 in the API).
- Shipment data can be edited only in `CREATED` or `BOOKED`.
- The status change is written as a tracking event, so history is never overwritten.
- Row locking (`lockForUpdate`) prevents two operators from changing the same shipment at once.

### Tracking events

- Append-only: events are never updated or deleted.
- Allowed only while the shipment is `PICKED_UP` or `IN_TRANSIT`.
- The event time must not be in the future and must not be earlier than the latest event.
- Each event needs a location or coordinates, so the last known position is always available.

### ETA and delay

`delay = estimated arrival - expected arrival`

| Delay | Severity |
|---|---|
| 0 or earlier | NONE (on time) |
| up to the LOW threshold (default 6 hours) | LOW |
| up to the MEDIUM threshold (default 24 hours) | MEDIUM |
| more than the MEDIUM threshold | HIGH |

- Thresholds are stored in the `settings` table and can be changed by an admin; all shipments are recalculated after a change.
- The application shows the reason and the numbers used for each decision.
- When a shipment is delivered, the ETA field stores the actual arrival time, so the final delay is exact.
- Every ETA change is recorded in the timeline with a mandatory reason.

### Exceptions

- Types: `CUSTOMS_HOLD`, `WEATHER_DELAY`, `PORT_CONGESTION`, `DAMAGED`, `MISROUTED`, `DOCUMENTATION_ISSUE`; severity `LOW`, `MEDIUM`, `HIGH`.
- Status flow: `OPEN` -> `INVESTIGATING` -> `RESOLVED` (an open exception may be resolved directly). `RESOLVED` is final and needs a note.
- Opening an exception adds a highlighted timeline event.

### Currency

- Freight cost is stored in the currency it is paid in (ISO code, for example `EUR`).
- Each user picks a display currency; staff also see the company base currency (set in Settings).
- Rates come from the ExchangeRate-API open endpoint, are cached in the `currencies` table, and are refreshed at most once a day (scheduled at 02:00).
- Conversion goes through USD. If the API fails, the stored rates keep being used and the screen says the rates may be outdated.

### Notifications and audit log

- Customers are notified about their own shipments (status, ETA, exceptions); staff are notified about new exceptions and shipments that become `HIGH` delay. The person who performed an action is not notified about it.
- Notifications are sent only after the database transaction has committed.
- Changes to shipments, exceptions, carriers, locations, settings and users are recorded automatically with old and new values. Passwords are never logged.

## 6. REST API

Base URL: `/api` (for example `http://127.0.0.1:8000/api`). Every response is JSON. Authentication uses a bearer token that expires after one day.

```bash
curl -X POST http://127.0.0.1:8000/api/login \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"admin@cargotrace.test","password":"password"}'

curl http://127.0.0.1:8000/api/shipments \
  -H "Accept: application/json" -H "Authorization: Bearer <token>"
```

| Method and path | Description | Access |
|---|---|---|
| `POST /register` | Create a customer account, returns a token | public (10/min) |
| `POST /login` | Returns a token | public (5/min) |
| `POST /logout` | Revokes the current token | authenticated |
| `GET /user` | Current user | authenticated |
| `GET /shipments` | List with filters `q`, `status`, `delay`, `carrier_id`, `per_page` | authenticated (customers see their own) |
| `POST /shipments` | Create a shipment with items | admin, operator |
| `GET /shipments/{id}` | Detail with delay explanation | owner or staff |
| `PUT` / `PATCH /shipments/{id}` | Update (PATCH sends only changed fields) | admin, operator |
| `DELETE /shipments/{id}` | Soft delete | admin |
| `POST /shipments/{id}/status` | Change status | admin, operator |
| `PATCH /shipments/{id}/eta` | Update ETA with a reason | admin, operator |
| `GET`, `POST /shipments/{id}/tracking` | Read or add tracking events | read: owner or staff; add: staff |
| `GET`, `POST /shipments/{id}/exceptions` | Read or report exceptions | read: owner or staff; report: staff |
| `PATCH /exceptions/{id}` | Change exception status | admin, operator |
| `GET /carriers`, `GET /locations` | Paginated lists with search | authenticated |
| `POST /carriers`, `POST /locations` | Create | admin |

All authenticated routes are limited to 60 requests per minute.

**Errors** always use the same shape and never include stack traces (details go to the server log):

```json
{ "message": "The given data was invalid.", "errors": { "field": ["..."] } }
```

| Status | Meaning |
|---|---|
| 401 | Missing, invalid or expired token |
| 403 | Authenticated but not allowed |
| 404 | Resource not found (also for unknown URLs) |
| 422 | Validation or business rule failed (for example an invalid status transition) |
| 429 | Rate limit exceeded |
| 500 | Server error (generic message) |

A Postman collection with 29 ready-made requests is in `docs/postman/CargoTrace.postman_collection.json`. Import it, run **Login admin**, and the token is saved automatically.

## 7. Testing

The tests need their own database, because every test run empties it:

```bash
mysql -u root -e "CREATE DATABASE cargotrace_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan test
```

Useful variations:

```bash
php artisan test --filter=DelayRuleTest
php artisan test tests/Feature/ShipmentApiTest.php
```

Safety: the test base class stops immediately if the connected database is not `cargotrace_test`, so application data is never wiped.

The suite (about 82 tests) covers:

- Authentication: valid and invalid login, inactive accounts, missing token, rate limiting, logout
- Authorization: role access to pages and API, customers blocked from other customers' data
- Shipments: create, validate, PATCH, soft delete, filters and pagination
- Status lifecycle and tracking rules, including chronological order
- Delay rules at every boundary (6 hours exactly is LOW, 6 hours 1 second is MEDIUM, and so on), plus configurable thresholds
- External APIs with faked HTTP: timeouts, server errors, rejected requests, incomplete responses, cache and rate limit
- Audit log, notifications, CSV export (formula injection is neutralised) and security headers

No test calls the internet.

## 8. Security notes

- Passwords are hashed (bcrypt); tokens are stored hashed and expire after one day.
- Policies and role middleware protect every route; customers are filtered at query level.
- Mass assignment is restricted (`current_status` and `delay_severity` are never fillable; a registering user can never choose a role).
- All queries use bindings; Blade escapes output; text inserted into JavaScript uses `@js()`; map popups are built with `textContent`.
- CSRF protection on all web forms; login and registration are rate limited.
- Security headers: `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, and HSTS over HTTPS.
- CSV export prefixes cells that start with `=`, `+`, `-` or `@`.
- `.env` is never committed; production seeding refuses the default demo password.

## 9. Deployment guide (Ubuntu 24.04, Nginx, PHP 8.4-FPM, MySQL 8)

1. Install Nginx, PHP 8.4 (fpm, cli, mysql, mbstring, xml, curl, zip, intl, bcmath), MySQL, Composer, Node.js 22, Certbot.
2. Create a database and a dedicated MySQL user.
3. Clone the repository to `/var/www/cargotrace`, copy `.env.example` to `.env`, and set at least:

   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://your-domain
   DB_*  (database credentials)
   SESSION_SECURE_COOKIE=true
   GEOCODER_USER_AGENT="CargoTrace/1.0 (contact: your-email)"
   DEMO_PASSWORD=<a strong password>
   ```

4. Install and build:

   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --class=UserSeeder --force
   php artisan db:seed --class=SettingSeeder --force
   php artisan rates:refresh
   ```

5. Point Nginx at `public/`, enable HTTPS with Certbot, and add a cron entry so the scheduler runs the daily rate refresh:

   ```
   * * * * * cd /var/www/cargotrace && php artisan schedule:run >> /dev/null 2>&1
   ```

6. Later updates: push to GitHub, then run `deploy.sh` on the server (pull, install, build, migrate, cache).

## 10. External services and credits

| Component | Used for | Source |
|---|---|---|
| Laravel | Application framework | <https://laravel.com> |
| Laravel Sanctum | API tokens | <https://laravel.com/docs/sanctum> |
| Leaflet | Interactive maps | <https://leafletjs.com> |
| OpenStreetMap | Map tiles and place search (Nominatim) | <https://www.openstreetmap.org/copyright>, usage policy <https://operations.osmfoundation.org/policies/nominatim/> |
| Chart.js | Dashboard charts | <https://www.chartjs.org> |
| Tailwind CSS | Styling | <https://tailwindcss.com> |
| Fontsource (Plus Jakarta Sans, Bricolage Grotesque) | Fonts | <https://fontsource.org> |
| symfony/intl | Currency names | <https://symfony.com/components/Intl> |
| ExchangeRate-API (open endpoint) | Exchange rates; attribution link is shown in the app | <https://www.exchangerate-api.com> |

All other code was written for this project. Application data (carriers, locations, shipments) is entered through the application; seeded values are sample data only.

### Use of AI assistance

*(Edit this paragraph so it describes your own work accurately.)* Parts of the code were produced with the help of an AI assistant (Claude, by Anthropic). The author reviewed, ran, tested and can explain the code in this repository.

## 11. Known limitations

- Route lines on maps are straight lines between points, not real sailing or flight paths.
- Notifications are shown inside the application only; there is no email delivery.
- The audit log does not record changes made from the console (seeders, tinker).
- Exchange rates update once a day, so conversions are approximate.
- Place search depends on the public Nominatim service, which allows one request per second; results are cached and failures fall back to clicking the map.

## 12. Project structure

```
app/
  Enums/                 status, delay and exception types with allowed transitions
  Http/Controllers/      web controllers (Api/ holds the REST controllers)
  Http/Requests/         validation and authorization of form input
  Http/Resources/        JSON shape of API responses
  Models/                Eloquent models (Concerns/Auditable records changes)
  Policies/              authorization rules
  Services/              business rules: shipments, delay, exceptions, notifications, rates, geocoding
config/                  geocoder.php, cargotrace.php
database/                migrations and seeders
resources/               Blade views, CSS and JavaScript (maps, charts, geocoding)
routes/                  web.php, api.php, console.php (scheduler)
tests/                   unit and feature tests
docs/                    data dictionary, architecture, ERD, Postman collection
```

See also: `docs/data-dictionary.md`, `docs/architecture.md`.