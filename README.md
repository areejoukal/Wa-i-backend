<div align="center">

# Waei (وعي) — Backend API

**The Laravel API behind Waei: tasks, mood, challenges, reminders, and an AI assistant that answers from the user's own data.**

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4)
![MySQL](https://img.shields.io/badge/MySQL-database-4479A1)
![Sanctum](https://img.shields.io/badge/Auth-Sanctum-2C4A4A)
![Graduation project](https://img.shields.io/badge/Graduation%20project-99%25-2C4A4A)

[Frontend PWA](https://github.com/areejoukal/Wa-i-frontend) ·
[Portfolio](https://areej.is-a.dev/) ·
[GitHub](https://github.com/areejoukal) ·
[LinkedIn](https://www.linkedin.com/in/areejoukal/)

</div>

> Waei was built by a team of four as their graduation project;
> the backend was built entirely by **Areej Oukal**, a Full Stack Developer at the Islamic University of Gaza, where it received
> a grade of **99%**. It is not publicly deployed yet; this code is the
> reviewed and security-hardened graduation version.

## Authorship

The backend of Waei was designed and developed **entirely by Areej Oukal
alone**, as her part of the four-person graduation team. That includes the
database design, the REST API, authentication and authorization, the AI
features, notifications and reminders, and the security hardening and
Laravel 13 upgrade documented below.

## The problem

Phones pull attention away from real goals. People lose track of their
tasks, mood, and habits across scattered apps, so they cannot see the
pattern behind their distraction. Waei puts tasks, mood, challenges, and
reflection in one calm place, with an AI assistant that answers from the
user's own data instead of generic advice.

## Features

- **Accounts** — email registration with verification, password reset,
  social login (Google, Facebook, LinkedIn via Socialite), and
  remember-me sessions
- **Tasks** — categories, completion tracking, and challenge linking
- **Mood tracking** — daily entries with weekly views and analytics
- **Challenges and achievements** — library, per-day progress, badges
- **Calendar and reminders** — events with scheduled reminder delivery
- **Brain-dump box** — a place to clear mental clutter
- **Notifications** — unread counts and per-user delivery
- **AI features** — chat with personal context, reflections, mood
  analysis, task suggestions, motivational quotes, mental training, and
  weekly reviews

When no AI key is configured or the provider fails, AI endpoints return a
clearly labelled local Arabic fallback (`source`, `ai_generated`, and
`fallback` fields) instead of pretending to be AI output.

## Tech stack

| Layer | Choice |
| --- | --- |
| Framework | Laravel 13 (PHP 8.3+) |
| Database | MySQL |
| Authentication | Laravel Sanctum tokens, Socialite for social login |
| Scheduling | Laravel scheduler for reminder delivery |
| Tests | PHPUnit feature tests for auth, ownership, and rebuild readiness |

## API overview

All endpoints live under `/api`. Authenticated routes require a Sanctum
Bearer token.

| Area | Examples |
| --- | --- |
| Auth | `POST /register`, `POST /login`, `POST /forgot-password`, `POST /reset-password`, `GET /auth/{provider}/redirect` |
| Profile | `GET /user`, `PUT /user/profile`, `PUT /user/change-password` |
| Dashboard | `GET /dashboard`, `GET /dashboard/statistics` |
| Tasks and mood | task CRUD with toggle, mood store, weekly and analytics views |
| Challenges | library, join, daily progress, achievements |
| Calendar | events and reminders |
| AI | chat, reflection, mood analysis, suggestions, weekly review |

## Run locally

```bash
git clone https://github.com/areejoukal/Wa-i-backend.git
cd Wa-i-backend
composer install
cp .env.example .env
php artisan key:generate
# set DB_* values in .env, then:
php artisan migrate
php artisan serve
```

Optional: set an AI provider key in `.env` to enable real AI responses;
without it, the labelled local fallback is used. Set `FRONTEND_URL` so
social-login tokens are delivered only to your frontend origin.

## Security notes

This codebase went through a full security review in December 2026:
ownership is always derived from the authenticated token (client-sent
`user_id` values are ignored), the admin dashboard is restricted to
admins, reset and remember-me tokens are hashed with expiry, sessions are
revoked on logout and password change, auth and AI routes are rate
limited, and internal error details are never returned to clients.
Thirteen feature tests cover these behaviours.

## Known limits and roadmap

- Upgraded to Laravel 13 on PHP 8.3 in December 2026; CI resolves
  dependencies, runs `composer audit`, and passes the full test suite
- Migrations must still be executed against the production database at
  first deployment
- Real email, push notifications, and cron need production configuration

## Author

**Areej Oukal** — Full Stack Developer building bilingual websites and web
apps with Laravel, React, and MySQL.

[Portfolio](https://areej.is-a.dev/) ·
[GitHub](https://github.com/areejoukal) ·
[LinkedIn](https://www.linkedin.com/in/areejoukal/)
