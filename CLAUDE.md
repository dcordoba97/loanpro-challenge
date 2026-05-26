# CLAUDE.md — LoanPro Notification System

Session memory for Claude Code. Read this first; skip rediscovery.

## Stack (locked)

- **Backend:** PHP 8.3 + Laravel 11
- **Frontend:** React + Vite + TypeScript
- **DB:** PostgreSQL 16 (Docker only; no host `psql`)
- **Queue:** `database` driver (real `jobs` + `failed_jobs` tables)
- **Layout:** monorepo — `api/` (Laravel), `web/` (Vite), `docker-compose.yml` at root

## Commit + branch workflow

- One commit per branch. Branch name: `T{N}-{kebab-slug}` (e.g. `T1-skeleton`).
- **User** creates the branch, commits, pushes, opens the PR, merges on GitHub.
- **Claude** writes/edits files only. Does NOT run `git add`, `git commit`, `git push`, `gh pr create`, or `gh pr merge`.
- After file work, Claude reports done + suggests a Conventional Commit subject (≤72 chars, imperative).
- Conventional Commits types: `chore`, `feat`, `refactor`, `test`, `docs`, `fix`, `build`, `ci`. Scopes: `repo`, `infra`, `api`, `web`, `db`, `channels`, `ci`.

## Layering rules (api/)

| Layer | May call | Must not |
|---|---|---|
| Controller | Service (via interface), FormRequest, Resource | Eloquent, channel senders directly |
| Service | Repository interfaces, Strategy interface, dispatch Jobs | Eloquent, HTTP concerns |
| Repository | Eloquent models | Leak Eloquent types past its boundary |
| Job | Channel sender interface, repositories | Reach into HTTP, controllers |
| Channel sender | (nothing inbound — leaf) | Know about other channels |

**DTOs at every boundary:** HTTP-in, service-in/out, channel-in/out.

## Design patterns to apply

- **Strategy** — `ChannelSelectionStrategyInterface` resolves `User × Category → Channel[]`.
- **Factory** — `ChannelSenderFactory` maps `ChannelType` enum → sender instance via tagged container binding. No `switch`/`if` on channel type in callers.
- **Repository** — interface in `Domain/Contracts/`, Eloquent impl in `Repositories/`.
- **Command/Job** — `DispatchNotificationJob` per `(user, channel)`. `tries=3`, `backoff=[5,15,60]`.

Do **not** use Laravel's `Notification` channel system — rubric requires candidate-authored channel classes. Do use Laravel's queue plumbing (jobs/failed_jobs/retry).

## Rubric pins (must satisfy)

- Validation via FormRequest + service guards + try/catch in jobs.
- SOLID: interface for every collaborator, DI via container.
- DB: migrations + seeders + FKs + indexes + correct types. Catalogs (`categories`, `channels`) seeded — **rubric "plus"**.
- Tests: per service + per function, ≥3 scenarios each (happy, validation fail, dependency fail).
- Fault tolerance: queue + retries + `failed_jobs` + per-attempt log rows.
- Scalability: adding a new channel = new sender class + DB row + provider bind. Document in README.

## Token-efficiency rules

- Prefer generators (`composer create-project`, `php artisan make:*`, `npm create vite`) over hand-emitting boilerplate.
- Prefer `Edit` over `Write` after scaffold; target precise paths.
- Batch related edits in one turn.
- Subagents only for bulk test scaffolding if time tightens.

## Folder map (target — built across T1..T29)

```
api/app/
├── Channels/                    # SmsChannelSender, EmailChannelSender, PushChannelSender
├── Domain/
│   ├── Contracts/               # interfaces (sender, repos, user provider, strategy)
│   ├── DTOs/                    # SendMessageDto, NotificationAttemptDto, DeliveryResultDto
│   ├── Enums/                   # ChannelType, DeliveryStatus
│   └── Services/                # NotificationDispatchService
├── Http/{Controllers,Requests,Resources}/
├── Jobs/                        # DispatchNotificationJob
├── Models/
├── Repositories/                # Eloquent impls
└── Providers/                   # DomainServiceProvider (bindings)

web/src/
├── api/                         # client.ts, endpoints.ts, types.ts (mirror API DTOs)
├── components/                  # MessageForm.tsx, LogHistory.tsx
└── pages/App.tsx
```

## Open items / risks

- JSONB in `notification_logs.payload` may block sqlite test driver — confirm at T7. Fallback: switch tests to Postgres.
- Queue worker required for demo (`php artisan queue:work`); README must call this out.
- CI (T29) is time-permitting; drop if needed.
- No auth — brief omits it.

## Reference

- Full plan: `plan.md` at repo root (gitignored, local-only).
