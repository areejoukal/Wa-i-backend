# Waei (وعي) — Backend API

Waei is a Progressive Web App that helps people build self-awareness and
reduce digital distraction. It combines daily tasks, mood tracking,
challenges, achievements, a calendar, reminders, a mental brain-dump box,
and an AI assistant in one Arabic, right-to-left experience.

This repository is the **Laravel backend API**. The frontend lives in
[Wa-i-frontend](https://github.com/areejoukal/Wa-i-frontend).

> Waei was built by **Areej Oukal**, a Full Stack Developer, as her
> graduation project at the Islamic University of Gaza, where it received
> a grade of **99%**. It is not publicly deployed yet; this code is the
> reviewed and security-hardened graduation version.
>
> Portfolio: https://areej.is-a.dev/ ·
> GitHub: https://github.com/areejoukal ·
> LinkedIn: https://www.linkedin.com/in/areejoukal/

## The problem

Phones pull attention away from real goals. People lose track of their
tasks, mood, and habits across scattered apps, so they cannot see the
pattern behind their distraction. Waei puts tasks, mood, challenges, and
reflection in one calm place, with an AI assistant that answers from the
user's own data instead of generic advice.

## Features

- Email registration with verification, password reset, social login
  (Google, Facebook, LinkedIn via Socialite), and remember-me sessions
- Tasks with categories, completion tracking, and challenge linking
- Daily mood tracking with weekly views
- Challenges library with per-day progress and achievements/badges
- Calendar events with reminders, plus scheduled reminder delivery
- Brain-dump box for clearing mental clutter
- Notifications with unread counts
- AI chat with personal context, reflections, mood analysis, task
  suggestions, motivational quotes, mental training, and weekly reviews.
  When no AI key is configured or the provider fails, these endpoints
  return a respectful local Arabic fallback and say so in the response
  (`source: "local_fallback"`) instead of pretending to be AI output
- Admin statistics dashboard restricted to admin users

## Tech stack

- PHP 8.1+, Laravel 10, Laravel Sanctum (API tokens), Socialite
- MySQL (the schema also runs on SQLite for tests)
- OpenRouter chat completions for AI features (optional)
- REST API consumed by the separate frontend repository

## Architecture

```text
Wa-i-frontend (HTML/CSS/JS PWA, Arabic RTL)
        |  REST + Bearer token (Sanctum)
        v
Wa-i-backend (this repo, Laravel API)
        |  Eloquent
        v
MySQL database
```

Ownership is enforced on the server: the user id always comes from the
token, never from the request body. Password-reset and remember-me
tokens are stored hashed, expire, and rotate. Access tokens expire
after 7 days, and sensitive routes are rate limited.

## Local setup

Requirements: PHP 8.1+, Composer, MySQL (or SQLite for a quick look).

```bash
git clone https://github.com/areejoukal/Wa-i-backend.git
cd Wa-i-backend
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

| Variable | Purpose |
| --- | --- |
| `DB_*` | Database connection |
| `APP_URL` | Backend URL, e.g. `http://localhost:8000` |
| `FRONTEND_URL` | Frontend origin that receives social-login results |
| `OPENAI_API_KEY` | OpenRouter key for AI features; leave empty to use the local fallback |
| `GOOGLE_*`, `FACEBOOK_*`, `LINKEDIN_*` | Social login credentials (optional) |
| `MAIL_*` | Mail server for verification and password-reset emails |

Then create the schema, seed the challenge library, and run:

```bash
php artisan migrate
php artisan db:seed
php artisan serve
```

Reminders are sent by the scheduler every minute, so keep it running:

```bash
php artisan schedule:work
```

In production, replace that with a cron entry running
`php artisan schedule:run` every minute.

## Tests

```bash
php artisan test
```

Feature tests cover account security (password reset, remember-me
rotation, session revocation), ownership/IDOR protection, the admin
dashboard restriction, notification unread counts, achievement deletion,
and AI history privacy.

## Honest limits and before-production checklist

- This is a graduation project, not a launched product. There are no
  public users yet, and nothing here claims otherwise.
- **Laravel 10 is past its security-support window.** Before any real
  production deployment: run `composer audit`, upgrade Laravel and
  packages step by step (10 → 11 → 12) with the test suite green at
  each step, then re-check Sanctum and Socialite compatibility.
- Run the migrations, including the remember-token expiry column, with
  the code that needs them.
- Set `APP_DEBUG=false`, a real `FRONTEND_URL`, and mail credentials.
- AI features send the user's own context to the AI provider when a key
  is configured; review consent and data-retention wording before
  offering them to real users.

## Author

**Areej Oukal** — Full Stack Developer building bilingual (Arabic/English)
web apps with Laravel, React, and MySQL.

- Website: https://areej.is-a.dev/
- GitHub: https://github.com/areejoukal
- LinkedIn: https://www.linkedin.com/in/areejoukal/
