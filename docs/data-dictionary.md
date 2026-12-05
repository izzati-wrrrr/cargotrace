# Data dictionary

Describes every table and column of the CargoTrace database (MySQL 8). Types, defaults, keys and relationships are taken from the real schema produced by the migrations; the *Description* column explains the business meaning.

Companion documents: [ERD](erd.png), [Architecture](architecture.md), [README](../README.md).

## Contents

- [`users`](#users)
- [`carriers`](#carriers)
- [`locations`](#locations)
- [`shipments`](#shipments)
- [`shipment_items`](#shipment_items)
- [`tracking_events`](#tracking_events)
- [`shipment_exceptions`](#shipment_exceptions)
- [`audit_logs`](#audit_logs)
- [`settings`](#settings)
- [`currencies`](#currencies)
- [`notifications`](#notifications)
- [`personal_access_tokens`](#personal_access_tokens)
- [`sessions`](#sessions)
- [`cache`](#cache)
- [`password_reset_tokens`](#password_reset_tokens)

Other Laravel framework tables (`cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`) exist but hold no business data and are not described.

## users

People who use the system. Role decides what each person may do. Accounts are deactivated, never deleted, so history stays intact.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `name` | varchar(255) | no |  |  | Full name. |
| `email` | varchar(255) | no |  | UNIQUE | Login email address, unique (stored in lower case). |
| `email_verified_at` | timestamp | yes |  |  | Laravel default; not used in this project. |
| `password` | varchar(255) | no |  |  | Password hash (bcrypt). Never logged and never returned by the API. |
| `role` | varchar(20) | no | `customer` |  | `admin`, `operator` or `customer`. Registration always creates `customer`. |
| `is_active` | boolean | no | `true` |  | `false` means the account is deactivated: it cannot log in and API tokens are revoked. |
| `currency_code` | char(3) | no | `IDR` |  | Preferred display currency (ISO 4217). Default `IDR`. |
| `remember_token` | varchar(100) | yes |  |  | Laravel 'remember me' token. |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |

## carriers

Transport companies that carry shipments. Managed by admin only.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `name` | varchar(255) | no |  |  | Carrier name. |
| `code` | varchar(20) | no |  | UNIQUE | Short unique code, stored in upper case. |
| `contact_email` | varchar(255) | yes |  |  | Contact address; hidden from customers in the API. |
| `is_active` | boolean | no | `true` |  | Inactive carriers cannot be chosen for new shipments. |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |

## locations

Ports, cities and warehouses worldwide. Used as shipment origin or destination and as tracking positions. Coordinates are entered through the map or the OpenStreetMap search.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `name` | varchar(255) | no |  |  | Location name. Unique together with `country_code`. |
| `city` | varchar(120) | yes |  |  | City name. |
| `country_code` | char(2) | no |  |  | Two-letter country code (ISO 3166-1 alpha-2), upper case. |
| `type` | varchar(20) | no |  |  | `PORT`, `CITY` or `WAREHOUSE`. |
| `latitude` | decimal(10,7) | no |  |  | Latitude in decimal degrees (-90 to 90). |
| `longitude` | decimal(10,7) | no |  |  | Longitude in decimal degrees (-180 to 180). |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |

Indexes: unique (`name`, `country_code`).

## shipments

The core record: one cargo movement from an origin to a destination. Soft-deleted (`deleted_at`) so history and audit remain.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `shipment_number` | varchar(40) | no |  | UNIQUE | Human-readable number, format `SHP-YYYY-000001`, built from the row id so it never collides. |
| `customer_id` | bigint UNSIGNED | no |  | FK to `users.id` (on delete: restrict) | Owner of the shipment (a user with role `customer`). |
| `carrier_id` | bigint UNSIGNED | no |  | FK to `carriers.id` (on delete: restrict) | Carrier that moves the cargo. |
| `origin_location_id` | bigint UNSIGNED | no |  | FK to `locations.id` (on delete: restrict) | Where the shipment starts. |
| `destination_location_id` | bigint UNSIGNED | no |  | FK to `locations.id` (on delete: restrict) | Where the shipment must arrive. Must differ from the origin. |
| `created_by` | bigint UNSIGNED | no |  | FK to `users.id` (on delete: restrict) | Staff user who created the shipment. |
| `cargo_type` | varchar(100) | no |  |  | Kind of cargo, free text. |
| `weight_kg` | decimal(12,2) | no |  |  | Total weight in kilograms. |
| `volume_cbm` | decimal(12,2) | yes |  |  | Total volume in cubic metres (optional). |
| `freight_amount` | decimal(14,2) | yes |  |  | Freight cost, in the currency stored in `currency_code`. |
| `currency_code` | char(3) | yes |  |  | Currency the freight is paid in (ISO 4217). |
| `expected_departure_at` | datetime | no |  |  | Planned departure time. |
| `expected_arrival_at` | datetime | no |  |  | Original planned arrival. Delay is always measured against this value. |
| `estimated_arrival_at` | datetime | yes |  |  | Latest ETA. After delivery it holds the actual arrival time, so the final delay is exact. |
| `current_status` | varchar(20) | no | `CREATED` |  | Lifecycle status: `CREATED`, `BOOKED`, `PICKED_UP`, `IN_TRANSIT`, `DELIVERED`, `CANCELLED`. Changed only through the service, which validates transitions. |
| `delay_severity` | varchar(10) | no | `NONE` |  | `NONE`, `LOW`, `MEDIUM` or `HIGH`, derived from the ETA and the thresholds in `settings`. |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |
| `deleted_at` | timestamp | yes |  |  | Soft-delete time; `NULL` means the shipment is active. |

Indexes: index (`current_status`); index (`expected_arrival_at`).

## shipment_items

Individual goods that make up one shipment (at least one per shipment). Deleted together with the shipment.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `shipment_id` | bigint UNSIGNED | no |  | FK to `shipments.id` (on delete: cascade) | Parent shipment. |
| `description` | varchar(255) | no |  |  | Goods description. |
| `quantity` | int UNSIGNED | no | `1` |  | Number of units. |
| `weight_kg` | decimal(12,2) | yes |  |  | Weight of this item in kilograms (optional). |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |

## tracking_events

Travel history of a shipment. Append-only: events are never updated or deleted. Times are strictly chronological per shipment.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `shipment_id` | bigint UNSIGNED | no |  | FK to `shipments.id` (on delete: restrict) | Shipment the event belongs to. |
| `location_id` | bigint UNSIGNED | yes |  | FK to `locations.id` (on delete: restrict) | Known location of the event (optional if coordinates are given). |
| `created_by` | bigint UNSIGNED | no |  | FK to `users.id` (on delete: restrict) | User who recorded the event. |
| `event_type` | varchar(40) | no |  |  | What happened: a status (`CREATED`, `BOOKED`, ...), an operational event (`ARRIVED_AT_PORT`, ...), `ETA_UPDATED`, an exception type, or `EXCEPTION_<status>`. |
| `occurred_at` | datetime | no |  |  | When it happened. Never in the future, never earlier than the previous event. |
| `latitude` | decimal(10,7) | yes |  |  | Position copied from the location, or entered manually. |
| `longitude` | decimal(10,7) | yes |  |  | Position copied from the location, or entered manually. |
| `description` | text | yes |  |  | Free-text note, for example the reason for an ETA change. |
| `is_exception` | boolean | no | `false` |  | `true` for events that report an exception; shown highlighted in the timeline. |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |

Indexes: index (`shipment_id`, `occurred_at`).

## shipment_exceptions

Incidents that affect a shipment (customs hold, weather delay, port congestion, damage, misrouting, documentation issue).

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `shipment_id` | bigint UNSIGNED | no |  | FK to `shipments.id` (on delete: restrict) | Affected shipment. |
| `reported_by` | bigint UNSIGNED | no |  | FK to `users.id` (on delete: restrict) | Staff user who reported it. |
| `resolved_by` | bigint UNSIGNED | yes |  | FK to `users.id` (on delete: restrict) | Staff user who resolved it. |
| `type` | varchar(40) | no |  |  | `CUSTOMS_HOLD`, `WEATHER_DELAY`, `PORT_CONGESTION`, `DAMAGED`, `MISROUTED` or `DOCUMENTATION_ISSUE`. |
| `severity` | varchar(10) | no |  |  | `LOW`, `MEDIUM` or `HIGH`. |
| `status` | varchar(20) | no | `OPEN` |  | `OPEN`, `INVESTIGATING` or `RESOLVED` (final; a note is required to resolve). |
| `description` | text | yes |  |  | Details entered by the reporter. |
| `detected_at` | datetime | no |  |  | When the incident was detected (not in the future). |
| `resolved_at` | datetime | yes |  |  | When it was resolved. |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |

Indexes: index (`status`).

## audit_logs

Automatic record of who changed what. Written by the `Auditable` trait; password values are never stored.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `user_id` | bigint UNSIGNED | yes |  | FK to `users.id` (on delete: set null) | Who made the change; empty for guests or system actions. Set to `NULL` if the user is deleted. |
| `action` | varchar(60) | no |  |  | `created`, `updated` or `deleted`. |
| `entity_type` | varchar(80) | no |  |  | Model name, for example `Shipment`. |
| `entity_id` | bigint UNSIGNED | no |  |  | Id of the changed row. |
| `old_values` | json | yes |  |  | Previous values of the changed columns (JSON). |
| `new_values` | json | yes |  |  | New values (JSON). |
| `ip_address` | varchar(45) | yes |  |  | Client IP address. |
| `created_at` | timestamp | no | `CURRENT_TIMESTAMP` |  | When the change happened. |

Indexes: index (`entity_type`, `entity_id`).

## settings

Configuration edited by the admin in the Settings page.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `key` | varchar(100) | no |  | UNIQUE | Setting name: `delay_low_hours`, `delay_medium_hours` or `base_currency`. |
| `value` | varchar(255) | no |  |  | Setting value, stored as text. |
| `description` | varchar(255) | yes |  |  | What the setting means. |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |

## currencies

Cache of exchange rates downloaded from an external API. Filled by `php artisan rates:refresh`; never seeded by hand.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `code` | char(3) | no |  | UNIQUE | Currency code (ISO 4217), for example `EUR`. |
| `rate` | decimal(24,8) | no |  |  | Units of this currency per 1 USD. Conversion goes through USD. |
| `fetched_at` | timestamp | no |  |  | When the rate was downloaded. |

## notifications

In-app notifications (Laravel's standard table). The owner is polymorphic; in practice always a user.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | char(36) | no |  | PK | UUID primary key. |
| `type` | varchar(255) | no |  |  | Notification class name. |
| `notifiable_type` | varchar(255) | no |  |  | Owner model class. |
| `notifiable_id` | bigint UNSIGNED | no |  |  | Owner id. |
| `data` | text | no |  |  | JSON payload: `title`, `message`, `shipment_id`, `shipment_number`, `level`. |
| `read_at` | timestamp | yes |  |  | When it was read; `NULL` means unread. |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |

Indexes: index (`notifiable_type`, `notifiable_id`).

## personal_access_tokens

API tokens issued by Laravel Sanctum. Tokens are stored hashed and expire after one day.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | bigint UNSIGNED | no | auto-increment | PK | Primary key. |
| `tokenable_type` | varchar(255) | no |  |  | Owner model class. |
| `tokenable_id` | bigint UNSIGNED | no |  |  | Owner id. |
| `name` | text | no |  |  | Token label. |
| `token` | varchar(64) | no |  | UNIQUE | SHA-256 hash of the token (the plain token is shown only once). |
| `abilities` | text | yes |  |  | Token abilities (JSON). |
| `last_used_at` | timestamp | yes |  |  | Last time the token was used. |
| `expires_at` | timestamp | yes |  |  | Expiry time. |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |
| `updated_at` | timestamp | yes |  |  | Row last-update time (Laravel). |

Indexes: index (`tokenable_type`, `tokenable_id`); index (`expires_at`).

## sessions

Browser sessions (database session driver, Laravel standard).

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `id` | varchar(255) | no |  | PK | Session id. |
| `user_id` | bigint UNSIGNED | yes |  |  | Logged-in user, if any. |
| `ip_address` | varchar(45) | yes |  |  | Client IP. |
| `user_agent` | text | yes |  |  | Browser description. |
| `payload` | longtext | no |  |  | Serialized session data. |
| `last_activity` | int | no |  |  | Unix time of the last request. |

Indexes: index (`user_id`); index (`last_activity`).

## cache

Application cache (database cache driver): geocoding results, currency list, rate limiters.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `key` | varchar(255) | no |  | PK | Cache key. |
| `value` | mediumtext | no |  |  | Cached value. |
| `expiration` | bigint | no |  |  | Unix time at which the entry expires. |

Indexes: index (`expiration`).

## password_reset_tokens

Laravel default table for password reset. The password reset feature is not used in this project.

| Column | Type | Null | Default | Key | Description |
|---|---|---|---|---|---|
| `email` | varchar(255) | no |  | PK | Account email. |
| `token` | varchar(255) | no |  |  | Reset token hash. |
| `created_at` | timestamp | yes |  |  | Row creation time (Laravel). |

## Allowed values

The database stores these as plain text; the application validates them (PHP enums and request rules).

| Field | Values |
|---|---|
| `users.role` | `admin`, `operator`, `customer` |
| `shipments.current_status` | `CREATED`, `BOOKED`, `PICKED_UP`, `IN_TRANSIT`, `DELIVERED`, `CANCELLED` |
| `shipments.delay_severity` | `NONE`, `LOW`, `MEDIUM`, `HIGH` |
| `shipment_exceptions.type` | `CUSTOMS_HOLD`, `WEATHER_DELAY`, `PORT_CONGESTION`, `DAMAGED`, `MISROUTED`, `DOCUMENTATION_ISSUE` |
| `shipment_exceptions.severity` | `LOW`, `MEDIUM`, `HIGH` |
| `shipment_exceptions.status` | `OPEN`, `INVESTIGATING`, `RESOLVED` |
| `locations.type` | `PORT`, `CITY`, `WAREHOUSE` |
| `tracking_events.event_type` (operational) | `ARRIVED_AT_PORT`, `DEPARTED_PORT`, `CUSTOMS_CLEARED`, `ARRIVED_AT_HUB`, `DEPARTED_HUB`, `OUT_FOR_DELIVERY`, `LOCATION_UPDATE` |
| `tracking_events.event_type` (generated) | a shipment status value, `ETA_UPDATED`, an exception type, or `EXCEPTION_INVESTIGATING` / `EXCEPTION_RESOLVED` |
| `audit_logs.action` | `created`, `updated`, `deleted` |
| `settings.key` | `delay_low_hours` (default 6), `delay_medium_hours` (default 24), `base_currency` (default `IDR`) |

## Status transitions

| From | Allowed next |
|---|---|
| `CREATED` | `BOOKED`, `CANCELLED` |
| `BOOKED` | `PICKED_UP`, `CANCELLED` |
| `PICKED_UP` | `IN_TRANSIT` |
| `IN_TRANSIT` | `DELIVERED` |
| `DELIVERED`, `CANCELLED` | none (final) |

## Relationships (summary)

| Relationship | Meaning |
|---|---|
| users 1 : N shipments (`customer_id`) | A customer owns many shipments. |
| users 1 : N shipments (`created_by`) | A staff member creates many shipments. |
| carriers 1 : N shipments | A carrier moves many shipments. |
| locations 1 : N shipments (`origin_location_id`, `destination_location_id`) | A location can be the origin or destination of many shipments. |
| shipments 1 : N shipment_items | A shipment has at least one item; items are deleted with the shipment. |
| shipments 1 : N tracking_events | Travel history; append-only. |
| locations 1 : N tracking_events | Optional known location of an event. |
| shipments 1 : N shipment_exceptions | A shipment can have several incidents. |
| users 1 : N audit_logs | Who made each change; set to null if the user is removed. |
| users 1 : N notifications / personal_access_tokens | Polymorphic owner columns; no database-level foreign key. |
