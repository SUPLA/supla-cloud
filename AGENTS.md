# AGENTS.md

- This repo is Symfony/Doctrine backend code in `src/` plus the Vue/Vite frontend in `frontend/`.
- The frontend source code is in `frontend/`
- Backend entrypoint is `public/index.php`; frontend build output goes to `public/dist`.

## Commands

- Repo-wide lint: `composer run lint` fixes frontend and backend lint violations in place, then checks YAML files in `config/`. It exits
  non-zero when fixes are applied or violations remain.
- Backend lint: `composer run lint-backend`.
- Frontend lint: `cd frontend && npm run lint` (it fixes in place).
- Frontend format check: `cd frontend && npm run format:check`.
- Backend tests: `./vendor/bin/phpunit --testsuite unit|integration|api|measurement_logs`.
- Frontend unit tests: `cd frontend && npm run test:unit`.
- Frontend e2e: `cd frontend && npm run test:e2e:ci`.
- Frontend dev server: `cd frontend && npm run dev` on `http://localhost:25787`, proxied to backend on `127.0.0.1:8008`.
- Frontend build: `composer run webpack` or `cd frontend && npm run build`; the build clears `public/dist` first.

## Workflow Notes

- `phpunit.dist.xml` defines the test suites; `integration`, `api`, and `measurement_logs` are separate suites.
- before running the tests, clear the var/cache/test directory.
- Backend integration/API/measurement-log tests normally use the existing test configuration and the `supla_test` database. These tests drop and recreate the test database and it is ok.
- When agents or test processes run these suites concurrently, the coordinator assigns each a unique database name. Pass it on the command line, e.g. `DATABASE_NAME=supla_agent_09 ./vendor/bin/phpunit --testsuite integration`; Doctrine appends `_test`, yielding `supla_agent_09_test`.
- CI uses `bin/write-ci-env.sh` to configure its environment; this is separate from local test runs.
- CI waits for MariaDB/Postgres with `bin/wait-for-service.sh`; use the same pattern when reproducing those suites locally.
- `composer run collect-translations` runs backend translation generation first, then the frontend collector. Do not run it unless explicitly asked.
- Write frontend text in English and use Vue I18n tags and functions so it can be collected later.
- New Vue components must use Vue 3 compatibility mode: set `compatConfig: { MODE: 3 }` on the component.
- When modifying an existing Vue component, migrate it to Vue 3 syntax and set the appropriate compatibility mode when the change is straightforward. Check its usages and preserve its behavior so the migration does not break consumers.
- Do not create new database migration files. When a schema change is needed, edit the Doctrine entities only; the user generates migrations later.
- Do not edit generated assets, caches, or `public/dist` by hand.
- Public API changes should be treated as backward-compatibility sensitive.

## Agent skills

### Issue tracker

Issues and specs are maintained as local Markdown files under `.scratch/`. See `docs/agents/issue-tracker.md`.

### Domain docs

This repository uses a single-context domain-documentation layout. See `docs/agents/domain.md`.
