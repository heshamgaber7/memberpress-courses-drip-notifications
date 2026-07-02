# CLAUDE.md

Guidance for AI agents (Claude, Cursor, etc.) working in this repository.

## What this is

A standalone WordPress add-on plugin, **MemberPress Courses - Drip Notifications**. It emails enrolled learners when a dripped course lesson, section item, or quiz becomes available. It is an extension of MemberPress Courses and depends on both **MemberPress** and **MemberPress Courses** being active.

The core problem it solves: MemberPress Courses evaluates content dripping only when a user visits a page, and it fires no event and no email when content unlocks. This plugin adds a scheduled scan that detects newly-available items and sends one email per item through the existing Courses email pipeline.

## Requirements

- WordPress 6.5+
- PHP 7.4+
- MemberPress (active)
- MemberPress Courses (active)

## Architecture

- `memberpress-courses-drip-notifications.php` - Plugin header, `ABSPATH` guard, constants, PSR-style autoloader for the `memberpress\courses\drip_notifications` namespace, dependency check, and activation/deactivation hooks.
- `app/Plugin.php` - Singleton controller. Registers the email (`mpcs_register_addon_emails`), the custom cron schedule (`cron_schedules`), the scan callback (`mpcs_drip_notifications_scan`), and admin merge-tag vars. Handles activation (baseline timestamp, schedule) and deactivation (clear schedule). Dedupe is user-meta based, so there is no table to create.
- `app/emails/UserContentDrippedEmail.php` - Extends `\memberpress\courses\lib\BaseEmail`, so it gains a full admin UI (enable toggle, subject/body editor, test send) and DB-backed storage automatically. Enabled by default.
- `app/views/emails/user_content_dripped_email.php` - Default HTML body template using merge tags.
- `app/DripDateCalculator.php` - Reuses `Drip\BaseDateFactory`, `ItemInfoProviderFactory`, and `Drip::calculate_available_date()` to compute the exact unlock datetime (core's `get_content_available_date()` returns `false` once an item is available, so it cannot report the date after the fact).
- `app/DripScanner.php` - The cron scan: dripping courses -> started users -> curriculum items -> compute date -> baseline/dedupe/bypass gates -> send via `EmailManager`. Merge-tag values built in `drip_params()` are escaped (`esc_html`/`esc_url`) because the Courses email pipeline substitutes tags without escaping.
- `app/Ledger.php` - Dedupe store backed by **user meta** (no custom table): `mpcs_drip_notified_{content_id}` per item, and `mpcs_drip_notified_section_{section_id}` for the optional per-section mode. This mirrors how Courses already tracks per-lesson state and is cleaned up automatically when a user is deleted.

## Key integration points (MemberPress Courses)

- `mpcs_register_addon_emails` - register the email class with the Courses `EmailManager`.
- `\memberpress\courses\lib\BaseEmail` - base class for the email; provides admin UI + storage.
- `\memberpress\courses\lib\Drip` and `\memberpress\courses\lib\Drip\*` - drip date calculation.
- `helpers\Courses::get_email_params/get_email_vars` and `helpers\Lessons::get_email_params/get_email_vars` - standard merge tags.
- Course start is recorded as user meta `mpcs_course_started_{course_id}` (the drip audience).

## Merge tags added by this plugin

`{$drip_item_type}`, `{$drip_item_name}`, `{$drip_item_url}`, `{$drip_available_date}` (in addition to the standard Courses/Lesson tags such as `{$course_name}`, `{$lesson_name}`, `{$user_full_name}`).

## Filters

- `mpcs_drip_notifications_interval` (int seconds) - scan frequency, default `DAY_IN_SECONDS`.
- `mpcs_drip_notify_per_section` (bool, `$course`) - one email per section instead of per item.
- `mpcs_drip_should_notify` (bool, `$user`, `$content_id`, `$course`) - final send gate.

## Conventions

- Namespace root: `memberpress\courses\drip_notifications`. The autoloader maps `Foo\Bar` to `app/Foo/Bar.php` (email classes live in `app/emails/`).
- Every PHP file starts with an `ABSPATH` guard.
- Do not narrate code with obvious comments; only explain non-obvious intent.
- Delivery must go through the Courses email pipeline (`EmailManager` + `BaseEmail`), never a bare `wp_mail()`, so admin settings and background jobs apply.
- The scanner runs under WP-Cron (`DOING_CRON`), where there is no "current user"; never rely on `get_current_user_id()` in scan paths.

## Verifying changes

- Lint: run `php -l` on changed files.
- Live smoke test (requires the DB running): activate the plugin, confirm the "New Content Available Notice" email appears under MemberPress > Courses > Emails, then run `wp cron event run mpcs_drip_notifications_scan` against a course with dripping enabled and a started user whose next item's drip date has passed.

## License

GPL-3.0. See `LICENSE`.
