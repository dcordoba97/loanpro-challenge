# LoanPro Notification System

Category-routed, multi-channel notification system built for the LoanPro
take-home challenge.

**Stack:** Laravel 11 (PHP 8.3) · React 19 + Vite + TypeScript · PostgreSQL 16
· Docker (Postgres only) · `database` queue driver with real `jobs` /
`failed_jobs` tables.

---

## Quick start

### Prerequisites

- PHP 8.3 with `pdo_pgsql` and `xml` extensions, Composer 2.x
- Node 22+ and npm 10+
- Docker + Docker Compose v2

### One-time setup

```bash
# 1. Boot Postgres
docker compose up -d                              # postgres:16-alpine on :5432

# 2. Backend
cd api
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed                        # schema + categories/channels/users
cd ..

# 3. Frontend
cd web
npm install
cp .env.example .env                              # VITE_API_BASE_URL=http://localhost:8000/api
cd ..
```

### Run (three terminals)

```bash
# Terminal A — API
cd api && php artisan serve                       # http://127.0.0.1:8000

# Terminal B — Queue worker (REQUIRED for jobs to dispatch)
cd api && php artisan queue:work --tries=3

# Terminal C — Web
cd web && npm run dev                             # http://127.0.0.1:5173
```

Open `http://127.0.0.1:5173`, pick a category, type a message, hit **Send**.
The delivery log table refreshes immediately with `queued` rows; once the
worker drains the queue they flip to `sent` / `failed`. Reload the page (or
submit another message) to see the latest state.

> **Without a running worker, log rows stay `queued` forever.** That is
> correct behavior, not a bug — it is the whole point of decoupling dispatch
> from delivery.

---

## Architecture

```
HTTP request
   │
   ▼
┌─────────────────────────┐   FormRequest validates → SendMessageDto
│  MessageController      │
└──────────┬──────────────┘
           │
           ▼
┌─────────────────────────┐   one DB transaction
│ NotificationDispatch    │   ┌────────────────────────┐
│ Service                 │──►│ MessageRepository      │ ──► messages row
│                         │   └────────────────────────┘
│                         │   ┌────────────────────────┐
│                         │──►│ UserProvider           │ ──► subscribers
│                         │   └────────────────────────┘
│                         │   ┌────────────────────────┐
│                         │──►│ ChannelSelectionStrategy│──► chosen channels
│                         │   └────────────────────────┘
│                         │   ┌────────────────────────┐
│                         │──►│ NotificationLog        │ ──► queued log row
│                         │   │ Repository             │
│                         │   └────────────────────────┘
│                         │   ┌────────────────────────┐
│                         │──►│ Bus::dispatch(Job)     │
└─────────────────────────┘   └────────────┬───────────┘
                                           │  per (user × channel)
                                           ▼
                              ┌────────────────────────┐
                              │ DispatchNotificationJob│
                              └────────────┬───────────┘
                                           │
                                           ▼
                              ┌────────────────────────┐   ChannelSenderFactory
                              │ ChannelSenderInterface │◄──┐ resolves by enum
                              │  ├─ SmsChannelSender   │   │
                              │  ├─ EmailChannelSender │   │
                              │  └─ PushChannelSender  │   │
                              └────────────┬───────────┘   │
                                           │               │
                                           ▼               │
                              ┌────────────────────────┐   │
                              │ NotificationLog        │◄──┘
                              │ Repository.markSent /  │
                              │ .markFailed            │
                              └────────────────────────┘
```

### Layering rules (enforced by code review and by the `Domain/Contracts/`
boundary)

| Layer            | May depend on                                           | May not                                    |
|------------------|---------------------------------------------------------|--------------------------------------------|
| Controller       | FormRequest, Service interface, Resource                | Eloquent, channel senders                  |
| Service          | Repository interfaces, Strategy interface, Bus dispatcher | Eloquent, HTTP                           |
| Repository       | Eloquent models / Query Builder                         | Leak Eloquent types past its boundary      |
| Job              | Channel sender interface, repositories                  | HTTP, controllers                          |
| Channel sender   | (leaf)                                                  | Other channels, HTTP, DB                   |

DTOs cross every boundary (HTTP-in, service-in/out, channel-in/out, repo-out).
Eloquent models live exclusively inside `app/Repositories/` and `app/Models/`.

---

## Design patterns

| Pattern        | Location                                                   | What it buys                                                   |
|----------------|------------------------------------------------------------|----------------------------------------------------------------|
| **Strategy**   | `Domain/Strategy/IntersectSubscribedChannelsStrategy`      | `User × Category → Channel[]` is swappable without service changes |
| **Factory**    | `Domain/Services/ChannelSenderFactory`                     | `ChannelType` enum → sender instance via tagged container binding; **zero `switch`/`if` on channel type in callers** |
| **Repository** | `Domain/Contracts/*RepositoryInterface` + `app/Repositories/*` | Service stays pure-domain; unit tests mock at the interface |
| **Command / Queued Job** | `Jobs/DispatchNotificationJob`                    | One job per `(user, channel)` → per-attempt isolation + retry  |

The Laravel `Notification` facility is intentionally **not** used — the rubric
asks for candidate-authored channel classes and an explicit selection
strategy. The Laravel **queue** (jobs / failed_jobs / retry / backoff) is
used as-is.

---

## How to add a new channel

Adding e.g. a `Slack` channel is **three edits** and one DB row.

1. **Enum + catalog seed**

   ```diff
   // api/app/Domain/Enums/ChannelType.php
   enum ChannelType: string {
       case Sms = 'sms';
       case Email = 'email';
       case Push = 'push';
   +   case Slack = 'slack';
   }
   ```

   ```diff
   // api/database/seeders/ChannelSeeder.php
       ['code' => 'push',  'name' => 'Push'],
   +   ['code' => 'slack', 'name' => 'Slack'],
   ```

2. **Channel sender** — implement `ChannelSenderInterface`.

   ```php
   final class SlackChannelSender implements ChannelSenderInterface
   {
       public function __construct(
           private readonly LoggerInterface $logger,
           private readonly bool $simulateFailure = false,
       ) {}

       public function type(): ChannelType { return ChannelType::Slack; }

       public function send(NotificationAttemptDto $attempt): DeliveryResultDto
       {
           // ... return DeliveryResultDto::success([...]) or ::failure('...')
       }
   }
   ```

3. **Container binding** — register and tag in `DomainServiceProvider`:

   ```diff
        $this->app->tag(
            [
                SmsChannelSender::class,
                EmailChannelSender::class,
                PushChannelSender::class,
   +            SlackChannelSender::class,
            ],
            'channel.senders',
        );
   ```

That's it. The factory picks the new sender up via the tag, the strategy
intersects it with any subscriber that has `Slack` enabled, the job dispatches
to it, and the log row carries `channels.code = 'slack'` automatically.

No controller, no service, no repository edits.

---

## Testing

```bash
cd api
php artisan test                                  # unit + feature
```

Coverage (per the plan, ≥3 scenarios per service / function):

- **Channel senders** — happy path, missing contact info, simulated failure.
- **Strategy** — full intersect, partial intersect, empty intersect, missing
  subscription.
- **Repositories** — persistence + projection + cursor pagination newest-first.
- **`NotificationDispatchService`** — happy fan-out, no-subscribers no-op,
  subscriber-with-no-channels, multi-subscriber fan-out math, blank-body
  guard, log-repo dependency failure rollback.
- **`MessageController`** (feature) — 201 with N queued jobs, 422 on empty
  body / missing category / unknown category / body > 2000 chars.
- **`LogController`** (feature) — empty page, newest-first nested resource
  shape, cursor pagination across 3 pages.

Tests run against the same Postgres instance from `docker compose` (JSONB +
window functions used in the repo layer). Bus is faked at the service /
feature boundary so the queued contract is asserted without the worker.

---

## Fault tolerance

- **Per-`(user, channel)` job** — one outage on one channel for one user
  cannot block any other delivery.
- **`$tries = 3`, `$backoff = [5, 15, 60]`** on `DispatchNotificationJob`.
- **`failed_jobs`** populated on final retry exhaustion; the job's `failed()`
  hook also writes `status = failed` + the error onto the log row.
- **Two-tier failure semantics** on `ChannelSenderInterface::send`:
  - **Returns** a `Failed` DTO → expected miss (no phone, simulated outage):
    mark the log row failed immediately, **do not retry**.
  - **Throws** → unexpected fault (transient I/O): job re-queues per
    `$backoff` until exhausted.
- **Demo a forced failure**:

  ```bash
  SIMULATE_SMS_FAILURE=true php artisan queue:work --tries=3
  ```

  Submit a message that fans out over SMS — observe the log row land in
  `failed` with `error = "simulated sms provider outage"`.

---

## API contract

| Method | Path              | Body / params                            | Response                                                                 |
|--------|-------------------|------------------------------------------|--------------------------------------------------------------------------|
| GET    | `/api/categories` | —                                        | `{ data: [{ id, slug, name }] }`                                         |
| GET    | `/api/channels`   | —                                        | `{ data: [{ id, code, name }] }`                                         |
| POST   | `/api/messages`   | `{ category_id, body }`                  | `201 { data: { id, category_id, body, created_at, queued_attempts } }` · `422 { message, errors }` |
| GET    | `/api/logs`       | `?limit=25&cursor=…`                     | `{ data: [...], next_cursor: string \| null }`                          |

Frontend `web/src/api/types.ts` mirrors these shapes 1:1.

---

## Repo layout

```
/
├── docker-compose.yml          # Postgres only
├── README.md
├── CLAUDE.md                   # session memory (stack rules, conventions)
├── api/                        # Laravel 11
│   ├── app/
│   │   ├── Channels/           # Sms / Email / Push ChannelSender
│   │   ├── Domain/
│   │   │   ├── Contracts/      # 5 interfaces
│   │   │   ├── DTOs/           # 8 readonly DTOs
│   │   │   ├── Enums/          # ChannelType, DeliveryStatus
│   │   │   ├── Services/       # NotificationDispatchService, ChannelSenderFactory
│   │   │   └── Strategy/       # IntersectSubscribedChannelsStrategy
│   │   ├── Http/
│   │   │   ├── Controllers/    # Message, Log, Catalog
│   │   │   ├── Requests/       # SendMessageRequest
│   │   │   └── Resources/      # Message, NotificationLog
│   │   ├── Jobs/               # DispatchNotificationJob
│   │   ├── Models/             # User, Message, NotificationLog
│   │   ├── Repositories/       # Eloquent + Query Builder impls
│   │   └── Providers/          # DomainServiceProvider (interface bindings, tagged senders)
│   ├── database/{migrations,seeders}/
│   ├── routes/api.php
│   └── tests/{Unit,Feature}/
└── web/
    ├── src/
    │   ├── api/                # client.ts, endpoints.ts, types.ts (mirror API DTOs)
    │   ├── components/         # MessageForm, LogHistory
    │   └── App.tsx
    └── .env.example            # VITE_API_BASE_URL
```

---

## Conventions

- **Conventional Commits** (`type(scope): subject`, ≤72 chars).
- One commit per `T{N}-{slug}` branch, merged via PR into `main`.
- All HTTP-edge inputs validated by FormRequest; service has its own
  defense-in-depth guards.
- JSON responses use unwrapped lower-case snake_case keys that match the DB
  columns; the frontend types file mirrors them verbatim.

---

## Rubric cross-reference

| Rubric pin                       | Where                                                                                  |
|----------------------------------|----------------------------------------------------------------------------------------|
| Validations + exception handling | `Http/Requests/SendMessageRequest` + service guards + `try/catch` in `DispatchNotificationJob` |
| OOP / SOLID                      | Interface per collaborator under `Domain/Contracts/`, DI through container             |
| Patterns                         | Strategy / Factory / Repository / Command (see table above)                            |
| Layered architecture             | Routes → Controllers → Services → Repositories, DTOs at every boundary                 |
| Tests (per service + ≥3 scenarios) | `tests/Unit/{Services,Channels,Strategy,Repositories}` + `tests/Feature/Http`        |
| DB design (migrations + seeders + FKs + indexes + catalogs) | `api/database/{migrations,seeders}/`                          |
| Performance (indexes)            | `(category_id, created_at)`, `(user_id, created_at)`, `created_at`, `status` on `notification_logs` |
| Fault tolerance                  | Queue + retries + `failed_jobs` + per-attempt log rows                                 |
| Scalability                      | "How to add a channel" above — three edits, zero callers touched                       |
