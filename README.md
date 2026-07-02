# MemberPress Courses - Drip Notifications

Sends an email to enrolled learners when a dripped course **lesson**, **section item**, or **quiz** becomes available. MemberPress Courses evaluates dripping only when a user visits a page, so by default nothing tells the learner that new content has unlocked. This add-on closes that gap with a scheduled scan that emails one notification per newly-unlocked item.

## Requirements

- MemberPress
- MemberPress Courses

Both must be active. If either is missing, the plugin shows an admin notice and stays inert.

## How it works

1. **Email** - Registers a new user email, *New Content Available Notice*, through the Courses email system (`mpcs_register_addon_emails`). It appears under **MemberPress > Courses > Emails** with the usual enable toggle, subject/body editor, and test-send. It is enabled by default.
2. **Scan** - A WP-Cron event (`mpcs_drip_notifications_scan`, daily by default) looks at every course with dripping enabled, every user who has started that course, and every curriculum item. For each item it computes the unlock datetime using the Courses drip engine. When an item is newly available, the learner is emailed.
3. **Dedupe** - Each sent notification is recorded as user meta (`mpcs_drip_notified_{content_id}`), so no learner is ever emailed twice for the same item. This mirrors how MemberPress Courses already stores per-lesson state and is cleaned up automatically when a user is deleted (no custom table).
4. **Baseline** - On activation a baseline timestamp is stored; content that was already available before activation is never back-emailed.

## Merge tags

In addition to the standard Courses/Lesson tags (`{$course_name}`, `{$course_url}`, `{$lesson_name}`, `{$user_full_name}`, ...), this email adds:

| Tag | Description |
| --- | --- |
| `{$drip_item_type}` | Lesson / Quiz / Assignment |
| `{$drip_item_name}` | Name of the dripped item |
| `{$drip_item_url}` | URL to the dripped item |
| `{$drip_available_date}` | When the item became available (course drip timezone) |

## Filters

- `mpcs_drip_notifications_interval` (int seconds) - change the scan frequency (default `DAY_IN_SECONDS`).
- `mpcs_drip_notify_per_section` (bool, `$course`) - when `true`, send only one email per newly-unlocked section instead of one per item.
- `mpcs_drip_should_notify` (bool, `$user`, `$content_id`, `$course`) - final gate before each send.

## Notes

- Audience is users who have **started** the course (`mpcs_course_started_{course_id}` user meta), which is the natural drip audience.
- Delivery uses the existing Courses email pipeline, so background email jobs and from-name/from-email settings apply.
- Admins (and any role/user covered by the `mpcs_dripping_*` bypass filters) are not emailed.

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
