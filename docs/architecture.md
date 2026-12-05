# Architecture

This document shows how CargoTrace is put together: the main parts of the system, how one request travels through the code, how exchange rates are refreshed, and how the application is deployed. The diagrams are written in Mermaid, so GitHub draws them automatically.

Companion documents: [Data dictionary](data-dictionary.md), [ERD](erd.png), [README](../README.md).

## 1. System overview

```mermaid
flowchart LR
    subgraph Clients["Clients"]
        B["Browser: Admin, Operator, Customer"]
        P["API client: Postman, scripts"]
    end

    N["Nginx with HTTPS"]

    subgraph App["Laravel 13 application, PHP 8.4-FPM"]
        R["Routes: web.php and api.php"]
        M["Middleware: auth, active account, role, security headers, rate limits"]
        C["Controllers"]
        Q["Form Requests: validation"]
        O["Policies: authorization"]
        S["Services: shipments, delay, exceptions, notifications, exchange rates, geocoding"]
        V["Blade views and JavaScript: Leaflet, Chart.js"]
        J["API Resources: JSON shape"]
        E["Eloquent models with Auditable trait"]
    end

    DB[("MySQL 8")]

    subgraph Ext["External services"]
        X["ExchangeRate-API: exchange rates"]
        G["Nominatim: place search"]
        T["OpenStreetMap tiles: map images"]
    end

    CRON["Cron: schedule:run, rates:refresh at 02:00"]

    B -->|HTTPS| N
    P -->|HTTPS and bearer token| N
    N --> R
    R --> M
    M --> C
    C --> Q
    C --> O
    C --> S
    C --> V
    C --> J
    S --> E
    E --> DB
    S -->|HTTP client, timeouts, fallbacks| X
    S -->|1 request per second, cached| G
    B -.->|loads map images| T
    CRON --> S
```

**Reading the diagram.** Every request enters through Nginx and reaches a route. Middleware checks the login, the account status and the role, adds security headers and applies rate limits. The controller asks a Form Request to validate the input and a Policy to check that the user may do the action. Business rules live in the services, so the website and the REST API behave identically. Models save to MySQL, and the `Auditable` trait writes the audit log on every change. Two external services are called by the server (exchange rates and place search); map images are loaded directly by the browser.

## 2. Layers and responsibilities

| Layer | Where | Responsibility |
|---|---|---|
| Routes | `routes/web.php`, `routes/api.php` | Map URLs to controllers; attach middleware and rate limits |
| Middleware | `app/Http/Middleware` | Role check, active-account check, JSON for API, security headers |
| Form Requests | `app/Http/Requests` | Validate input and authorize the action |
| Controllers | `app/Http/Controllers`, `Api/` | Thin coordination: call services, return a view or JSON |
| Policies | `app/Policies` | Who may view, edit, change status, or delete a shipment |
| Services | `app/Services` | Business rules: status lifecycle, delay, exceptions, notifications, rates, geocoding |
| Enums | `app/Enums` | Allowed values and allowed status transitions |
| Models | `app/Models` | Database access, relationships, casts, audit trait |
| Resources | `app/Http/Resources` | Exact JSON fields returned by the API |
| Views and JS | `resources/` | Pages, maps, charts, geocoding search box |

## 3. One request: an operator changes a shipment status

```mermaid
sequenceDiagram
    actor Op as Operator
    participant Web as Nginx and Laravel
    participant MW as Middleware
    participant Ctl as ShipmentController
    participant Pol as ShipmentPolicy
    participant Svc as ShipmentService
    participant DB as MySQL
    participant Ntf as NotificationService

    Op->>Web: POST /shipments/1/status with the next status
    Web->>MW: check login, active account, role, CSRF
    MW->>Ctl: request passes
    Ctl->>Pol: may this user change the status?
    Pol-->>Ctl: allowed for admin and operator
    Ctl->>Svc: changeStatus
    Svc->>DB: begin transaction and lock the shipment row
    Svc->>Svc: check the transition with the enum rules
    alt invalid transition
        Svc-->>Ctl: ValidationException, shown as error 422 in the API
    else valid transition
        Svc->>DB: update status, insert tracking event, write audit log
        Svc->>DB: commit
        Svc->>Ntf: after commit, notify the customer
        Ntf->>DB: insert notification
        Svc-->>Ctl: updated shipment
    end
    Ctl-->>Op: redirect back with a message
```

**Why it is built this way.** The row lock stops two operators from changing the same shipment at the same moment. The notification is sent only after the commit, so a failed transaction never produces a false notification. The same `ShipmentService` is used by the REST API, which is why web and API cannot disagree about the rules.

## 4. Exchange rate refresh

```mermaid
flowchart TD
    A["Trigger: daily cron, admin button, or stale rates when a page opens"] --> B{"Rates older than 24 hours?"}
    B -->|No| Z["Use stored rates, no call"]
    B -->|Yes| C{"Tried within the last hour?"}
    C -->|Yes| Z
    C -->|No| D["Call ExchangeRate-API with a short timeout"]
    D --> E{"Response complete and valid?"}
    E -->|Yes| F["Save rates in the currencies table"]
    E -->|"No: timeout, error, bad data"| G["Keep old rates, write a log line, show a clear message"]
    F --> Z
    G --> Z
```

The same pattern (cache first, limit the call rate, validate the response, never overwrite good data with bad data) is used for the place search through Nominatim, which allows one request per second.

## 5. Delay decision

```mermaid
flowchart TD
    A["ETA changes or shipment is delivered"] --> B["delay = estimated arrival minus expected arrival"]
    B --> C{"delay is 0 or less?"}
    C -->|Yes| N["NONE: on time"]
    C -->|No| D{"delay up to LOW threshold, default 6 h?"}
    D -->|Yes| L["LOW"]
    D -->|No| E{"delay up to MEDIUM threshold, default 24 h?"}
    E -->|Yes| M["MEDIUM"]
    E -->|No| H["HIGH"]
```

The two thresholds come from the `settings` table and can be changed by an admin; all shipments are recalculated after a change. The screen shows the numbers used for each decision.

## 6. Deployment

```mermaid
flowchart TB
    U["User browser"] -->|"HTTPS, port 443"| NG["Nginx"]

    subgraph VPS["Ubuntu 24.04 server"]
        NG --> FPM["PHP 8.4-FPM runs Laravel"]
        FPM --> MYSQL[("MySQL 8")]
        CR["cron every minute"] --> CLI["PHP CLI: artisan schedule:run"]
        CLI --> MYSQL
    end

    GH["GitHub repository"] -->|"git pull through deploy.sh"| VPS
    FPM -->|HTTPS| EXT["ExchangeRate-API and Nominatim"]
    CLI -->|HTTPS| EXT
```

Updates follow one path: change the code on a laptop, push to GitHub, then run `deploy.sh` on the server. It pulls the code, installs packages, builds the CSS and JavaScript, runs new migrations and refreshes the caches. Secrets live only in the server's `.env` file, which is never committed.

## 7. Security boundaries

| Boundary | Protection |
|---|---|
| Browser to server | HTTPS, CSRF tokens on forms, security headers, rate-limited login and registration |
| API clients to server | Bearer tokens (hashed in the database, valid one day), rate limits, JSON errors without stack traces |
| User to data | Policies and role middleware on the server; customers filtered at query level |
| Server to database | Query bindings only; a dedicated MySQL user with access to one database |
| Server to external APIs | Timeouts, response validation, caching, rate limits, errors never crash the page |
