# VaultChat Compliance Messaging Hub

VaultChat is a self-hosted, encrypted business instant-messaging platform built for
regulated industries (healthcare/HIPAA, legal, and financial/SEC contexts). It provides
department-scoped channels and direct conversations, message bodies encrypted at rest
(AES-256-CBC), full-text search, real-time delivery, and a built-in compliance layer:
a configurable sensitive-word dictionary that can flag or suppress risky content,
cross-department contact masking, message retention with scheduled purging, abuse
reporting with admin triage, and legal-hold exports. The entire stack runs locally with
no external network dependencies. It is implemented in PHP 8.3 / Laravel 11 with a
Livewire 3 + Alpine + Tailwind single-page workspace, backed by PostgreSQL 16, and
ships as a single Docker Compose stack.

## Prerequisites

You only need a container runtime on the host:

- **Docker Engine** (with the **Docker Compose v2** plugin, i.e. `docker compose`)
- For running the test suite: **`curl`** and **`jq`** on the host (used by the API test script)

No host installation of PHP, Node, Composer, or PostgreSQL is required — everything is
built and run inside containers.

## Quick start (one command)

From the repository root:

```bash
docker compose up --build
```

This builds the images and starts five services on a private Docker network:

| Service     | Container             | Role                                                        |
|-------------|-----------------------|-------------------------------------------------------------|
| `db`        | `vaultchat_db`        | PostgreSQL 16 (data persisted in a named volume)            |
| `app`       | `vaultchat_app`       | PHP-FPM application; runs migrations + seeds on startup      |
| `web`       | `vaultchat_web`       | Nginx web tier, published on the host                        |
| `queue`     | `vaultchat_queue`     | Database queue worker (`queue:work`)                         |
| `scheduler` | `vaultchat_scheduler` | Scheduler (`schedule:work`) for retention/maintenance jobs   |

On first start the `app` container waits for PostgreSQL to become healthy, then runs
database migrations and seeds the demo organization, and finally caches config/routes
before PHP-FPM begins serving. This typically completes within a few seconds after the
database reports healthy. Watch the `vaultchat_app` logs for the line
`[entrypoint] Migrations and seeds complete` — once it appears, the app is ready.

To stop the stack, press `Ctrl+C`, or run `docker compose down` (add `-v` to also drop
the database and storage volumes for a completely fresh start).

## Logging in

Open the workspace in a browser:

- **URL:** http://localhost:8080

Sign in with any of the seeded demo accounts below. The credentials match
`database/seeders/DatabaseSeeder.php` exactly.

| Role             | Username           | Password             | Department            |
|------------------|--------------------|----------------------|-----------------------|
| Super Admin      | `admin`            | `ChangeMe!Admin2026` | (organization-wide)   |
| Department Admin | `dr.reed`          | `Welcome!VaultChat1` | Healthcare Operations |
| Member           | `nurse.bell`       | `Welcome!VaultChat1` | Healthcare Operations |

Additional seeded users (all use the password `Welcome!VaultChat1`):

- `counsel.kim` — Department Admin, Corporate Legal
- `paralegal.ortiz` — Member, Corporate Legal
- `advisor.shah` — Department Admin, Financial Advisory
- `analyst.wong` — Member, Financial Advisory

> These are development defaults for the self-contained demo. Change them (and the
> encryption keys in `.env.example`) before any real deployment.

## Running the tests

From the repository root:

```bash
./run_tests.sh
```

The runner executes **both** suites end-to-end against the real Docker stack and is
safely repeatable:

1. **Unit tests** (`unit_tests/`) — PHPUnit, run inside a dedicated dev-dependency
   container against an isolated `vaultchat_test` PostgreSQL database.
2. **API tests** (`API_tests/`) — `curl`/bash exercising the live HTTP API at
   `http://localhost:8080`, using the seeded demo data.

It prints a `PASS`/`FAIL` line for every individual case followed by a combined summary,
for example:

```
Unit tests : Total  56 | Passed  56 | Failed   0
API tests  : Total  15 | Passed  15 | Failed   0

TOTAL      : Total  71 | Passed  71 | Failed   0
ALL TESTS PASSED
```

The script exits `0` only when every case passes.

## Feature & architecture map

A reviewer can exercise the following areas (REST API under `/api`, consumed by the
Livewire single-page workspace):

- **Authentication & accounts** — local credential login issuing a Laravel Sanctum
  token (`/api/auth/login`, `/me`, `/logout`, `/password`); bcrypt-12 password hashing,
  a password-policy guard that forces expired passwords to be changed, and an
  active-account guard that blocks deactivated users.
- **Messaging** — department channels and direct conversations, message
  send/edit/delete/star, pagination, mute/pin, and 25 MB attachments. Message bodies are
  encrypted at rest with AES-256-CBC under an organization-scoped key.
- **Real-time delivery** — Server-Sent Events as the primary transport
  (`GET /api/stream`) with a polling fallback (`GET /api/poll`), plus presence
  heartbeats and typing indicators (`/api/presence/*`).
- **Search** — PostgreSQL full-text search (`tsvector` + GIN index) over messages
  (`GET /api/search`).
- **Compliance**
  - *Sensitive-word screening* — a configurable dictionary (literal or regex patterns)
    with `flag` or `suppress` actions, seeded with realistic examples such as credential
    requests and off-platform-contact lures.
  - *Contact masking* — phone numbers and email addresses are redacted in message
    display when a conversation crosses department boundaries (presentation-only; stored
    content is never destructively altered).
  - *Retention* — an organization default retention window with per-channel overrides;
    expired messages are purged by a scheduled job.
  - *Reporting & triage* — members file abuse/compliance reports; admins triage them
    through a state machine, and risky messages can be promoted to tracked tasks.
  - *Legal-hold export* — admins can export conversation data for legal hold.
- **Administration** (`/api/admin/*`, role-gated) — user management (create/deactivate/
  reactivate/import), department and channel management, retention configuration,
  sensitive-word dictionary management, report triage, and exports.

## Notes

- **Ports:** the web UI is published on host port **8080** (→ container 80). PostgreSQL
  is published on host port **55432** (→ container 5432) to avoid clashing with a local
  Postgres; the application itself reaches the database internally over the private
  Compose network.
- **Air-gapped / localhost-only:** there are no external network calls at runtime, no
  TLS termination, and no third-party push or cloud services. The stack is intended to
  run entirely on the local host.
- **Default retention:** **365 days** at the organization scope (configurable in
  `config/vaultchat.php` and overridable per channel by an admin).
- **Persistence:** PostgreSQL data and application storage live in named Docker volumes
  (`vaultchat_db_data`, `vaultchat_storage`). Run `docker compose down -v` to reset them.
- **Configuration:** runtime settings (including the demo `APP_KEY` and
  `VAULTCHAT_ENCRYPTION_KEY`) are provided via `.env.example`, which the services load as
  their environment file.
</content>
</invoke>
