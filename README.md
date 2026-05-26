# LoanPro Notification System

Take-home challenge: category-routed multi-channel notification system.

**Stack:** Laravel 11 (PHP 8.3) · React + Vite + TypeScript · PostgreSQL 16 · Docker.

## Layout

```
/                   # monorepo root
├── api/            # Laravel backend (added in T2)
├── web/            # React + Vite frontend (added in T4)
└── docker-compose.yml  # Postgres only
```

## Quick start

> Full setup, architecture overview, and "how to add a new channel" land in T28 (`docs: README`).
> Until then, see the task table in the implementation plan (kept locally as `plan.md`).

```bash
docker compose up -d   # Postgres on :5432
```

## Conventions

- Conventional Commits (`type(scope): subject`, ≤72 chars).
- One commit per `T{N}-{slug}` branch, PR'd into `main`.
- See `CLAUDE.md` for stack rules and layering conventions.
