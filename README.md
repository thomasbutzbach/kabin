<p align="center">
  <img src="design/assets/kabin-logo.png" alt="kabin" width="220">
</p>

<p align="center">
  A minimalist, self-hosted, single-user Kanban board — a lightweight alternative to Trello.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-%E2%89%A5%208.1-777bb4" alt="PHP >= 8.1">
  <img src="https://img.shields.io/badge/database-MariaDB-003545" alt="MariaDB">
  <img src="https://img.shields.io/badge/license-MIT-blue" alt="MIT License">
</p>

---

**kabin** organizes your work into **Boards → Lanes → Cards**, with Markdown support on every card and a card archive. It is deliberately small: it runs on a Raspberry Pi or on cheap shared hosting, needs no build step for the frontend, and is meant for a single person — no teams, no roles, no sharing.

The limited scope is a feature, not a limitation. See [Non-goals](#non-goals) for what kabin intentionally leaves out.

## Features

- **Boards, Lanes, Cards** — the classic Kanban hierarchy, nothing more.
- **Markdown cards** — both the card headline and body are Markdown. Rendered and sanitized server-side.
- **Drag & drop everywhere** — reorder boards, lanes, and cards; move cards within and between lanes. Touch-friendly for mobile.
- **Card archive** — archive cards instead of deleting them; reactivate or permanently delete from the archive.
- **Board colors** — give each board a background color to tell them apart.
- **Trello import/export** — import a Trello board JSON, or export a board in the same minimal, round-trip-compatible format.
- **Single-account login** — one password, session-based auth. No registration.
- **Mobile-friendly** — client-rendered UI that works from any browser, including phones.

## Tech stack

| Area        | Choice                                             | Why                                                        |
|-------------|----------------------------------------------------|------------------------------------------------------------|
| Backend     | PHP with PDO, **JSON-only** API                    | Runs on Raspberry Pi and shared hosting; widely available  |
| Database    | MariaDB, **prepared statements only**              | Standard on shared hosting                                 |
| Frontend    | Vanilla JS, client-side rendering — **no framework** | Not needed at this scope; no build step                  |
| Drag & drop | [SortableJS](https://github.com/SortableJS/Sortable) | Small and touch-capable                                 |
| Markdown    | [Parsedown](https://github.com/erusev/parsedown) + [HTML Purifier](https://github.com/ezyang/htmlpurifier) | Render + sanitize, both server-side (defense in depth) |
| Auth        | PHP sessions, `password_hash()` / `password_verify()` | Minimal but sound for a single account                  |

**Architecture principle:** the backend serves **only JSON**; the frontend renders the UI client-side. Markdown is rendered to sanitized HTML at a single server-side choke point, so unsanitized input can never reach the client.

## Requirements

- PHP **8.1+** with `pdo`, `pdo_mysql`, and `mbstring`
- MariaDB (or MySQL)
- [Composer](https://getcomposer.org/)

## Getting started (local development)

```bash
git clone https://github.com/thomasbutzbach/kabin.git
cd kabin
composer install
```

Create a database and a user, e.g.:

```sql
CREATE DATABASE kabin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'kabin'@'localhost' IDENTIFIED BY 'kabin';
GRANT ALL PRIVILEGES ON kabin.* TO 'kabin'@'localhost';
```

Serve the `public/` directory (the docroot) and route through `router.php`:

```bash
php -S localhost:8000 -t public/ public/router.php
```

Open <http://localhost:8000>. On first run — while no `config.local.php` exists — you are sent to the **installer**.

## Installation (the installer)

kabin has **no registration**. Instead, a one-time installer (`public/install.php`) runs as long as `config.local.php` is missing. It:

1. collects the database credentials and tests the connection,
2. creates the schema (`sql/schema.sql`),
3. sets the single account password (stored with `password_hash()`),
4. writes `config.local.php` (which is git-ignored),
5. and then disables itself once the config exists.

`config.example.php` documents every setting the config file contains.

## Deployment (shared hosting)

kabin has **no frontend build** — the only build step is installing production dependencies. The `build.sh` script assembles a `dist/` folder ready for FTP upload:

```bash
./build.sh
```

Point the web server's document root at `public/`. Set `session.secure` to `true` in the config when serving exclusively over HTTPS.

## API

The backend is a small JSON API under `/api`. All writing endpoints require a CSRF token.

| Method   | Path                       | Purpose                              |
|----------|----------------------------|--------------------------------------|
| `POST`   | `/auth/login`              | Log in                               |
| `POST`   | `/auth/logout`             | Log out                              |
| `GET`    | `/auth/session`            | Current session state                |
| `GET`    | `/boards`                  | List boards                          |
| `POST`   | `/boards`                  | Create board                         |
| `GET`    | `/boards/{id}`             | Board with lanes and active cards    |
| `PATCH`  | `/boards/{id}`             | Rename / recolor board               |
| `PATCH`  | `/boards/{id}/move`        | Reorder board                        |
| `DELETE` | `/boards/{id}`             | Delete board                         |
| `GET`    | `/boards/{id}/export`      | Export board as JSON                 |
| `POST`   | `/lanes`                   | Create lane                          |
| `PATCH`  | `/lanes/{id}`              | Rename lane                          |
| `PATCH`  | `/lanes/{id}/move`         | Reorder lane                         |
| `DELETE` | `/lanes/{id}`              | Delete lane (only if empty)          |
| `POST`   | `/cards`                   | Create card                          |
| `GET`    | `/cards/{id}`              | Get card                             |
| `PATCH`  | `/cards/{id}`              | Update card                          |
| `PATCH`  | `/cards/{id}/move`         | Move card (within / between lanes)   |
| `POST`   | `/cards/{id}/archive`      | Archive card                         |
| `POST`   | `/cards/{id}/unarchive`    | Reactivate card                      |
| `DELETE` | `/cards/{id}`              | Delete card permanently              |
| `GET`    | `/archive`                 | Archived cards, grouped by board/lane |
| `POST`   | `/import/trello`           | Import a Trello board JSON           |

## Data model

Three entities, each with an integer `id` and a gap-based `position` (steps of 100; averaged on insert, renumbered only when a gap is exhausted):

- **board** — `name`, `color` (`#rrggbb`, nullable = default)
- **lane** — `board_id`, `title`
- **card** — `lane_id`, `headline` (Markdown), `body` (Markdown), `archived_at` (`NULL` = active)

Archiving is a **flag on cards only** (`archived_at`). The live view shows `archived_at IS NULL`; the archive view shows the rest and pulls in the parent board/lane via joins. A board or lane can therefore appear in both views at once — that is intentional. Archiving lanes or boards directly is not part of v1.0.

## Import / export

`POST /import/trello` turns a Trello board export into a new kabin board (in one transaction): the board `name`, open `lists` become lanes, `cards` become cards, and Trello's `closed` flag maps to `archived_at`. All the rest of the Trello payload (actions, checklists, members, …) is ignored.

`GET /boards/{id}/export` returns the same minimal `{ name, lists, cards }` format the importer reads, so an exported file can be re-imported unchanged — including archived cards via `closed`.

## Security

- **SQL injection** — prepared statements only (PDO).
- **XSS** — Markdown is rendered and sanitized server-side before any HTML is served.
- **CSRF** — token required on all writing endpoints (`POST`/`PUT`/`PATCH`/`DELETE`).
- **Passwords** — `password_hash()` when set, `password_verify()` on login.
- **Session cookie** — `HttpOnly`, `Secure` (under HTTPS), `SameSite`.

## Project structure

```
public/          Web docroot
  api/           JSON API entry point + routing
  assets/        Vanilla JS, CSS, self-hosted SortableJS
  index.php      App shell (client renders the rest)
  install.php    One-time installer
src/             PHP (PSR-4, namespace Kabin\)
  Controller/    Board / Lane / Card / Archive / Auth / Import
  Http/          Router, Request, Response, Security
  Repository/    Gap-based ordering helper
sql/             schema.sql + migrations
build.sh         Assembles dist/ for shared-hosting upload
```

## Non-goals

Deliberately **not** in v1.0:

- Multiple users, roles, sharing, teams
- Archiving lanes or boards directly
- Labels, due dates, checklists, attachments
- Comments, activity history
- External integrations, webhooks, notifications
- Full-text search

## License

[MIT](LICENSE) © Thomas Butzbach
