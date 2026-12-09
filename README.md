# PO-Keun Repository

Simple POS system for restaurants & cafes — built with multi-tenancy architecture (tenant isolation, PostgreSQL, subscription).

## Phases

- Phase 0: Architecture Freeze (ADR approval)
- Phase 1–7: Implementation gates

See GitHub issues #8 (schedule) and #9–#16 (phase gates), and the project board "PO-keun Development".

## Development

- Stack: Laravel 12 + Inertia.js + React + Tailwind
- Multi-tenant: stancl/tenancy, DB per tenant, PostgreSQL
- Architecture: docs/adr/

## References

- Background: [[RW/Projects/PO-keun/Background PO-keun]]
- Riset Pasar: [[RW/Projects/PO-keun/Riset Pasar PO-keun]]


## Getting started

```bash
cp .env.example .env
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan tenant:create demo "Demo Cafe" --admin-email=owner@demo.test --sample
npm install && npm run dev
```

Details: [AGENTS.md](AGENTS.md), [docs/getting-started.md](docs/getting-started.md), architecture in [docs/modules.md](docs/modules.md), API docs in [docs/api.md](docs/api.md), runbooks in `docs/runbooks/`.
CI (`.github/workflows/ci.yml`) runs Pint, the test suite on PostgreSQL, the frontend build and a per-tenant backup/restore check.

Branch convention: `feature/po-keun/<issue>-<desc>-<progress%>` (see `scripts/setup-git-hooks.sh`).
