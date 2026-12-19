# CLAUDE.md

## Project overview
Static-first PHP 8+ public website with a lightweight MySQL-backed admin panel (content management).

- `public/` — web root (front controller, static assets)
- `views/public/`, `views/admin/` — templates
- `admin/` — admin panel entry points
- `src/` — application code (`src/Database/` for DB access)
- `database/migrations/` — ordered, reproducible SQL migrations

Path-scoped rules in `.claude/rules/` load automatically when matching files are touched.

## Local environment
- Start server: `php -S localhost:8000 -t public`
- Lint all PHP files: `find . -path ./vendor -prune -o -name "*.php" -exec php -l {} +`
- Database: always connect via TCP `127.0.0.1` (never `localhost`, which uses the Unix socket).
- Config comes from `.env` (copy `.env.example`). Never read or print `.env` contents.

## Workflow rules
- Before implementing any multi-file feature, write a concise blueprint to `.ai-scratch/plan.md` and wait for approval.
- Keep dependencies minimal; prefer native PHP 8+ PDO, prepared statements, and standard library features.
- Always run the PHP lint command after editing `.php` files.
- All UI (public and admin) must be responsive and mobile-first; see `.claude/rules/responsive.md`.
- When adding a migration, seed, or setup script, add it to `INSTALL.md` in the correct order.
- When code reads a new `.env` key (`Env::get` / `Env::bool` / `Env::require`), add it to `.env.example` in the same
  change (safe default or empty, never a real secret, with a short comment) and to the `.env` table in `INSTALL.md`.
  If `.env.example` can't be edited, say so and give the user the exact lines to add.
- Use `/handoff` before `/clear` to persist session state to `.ai-scratch/handoff.md`.
