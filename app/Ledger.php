<?php

namespace memberpress\courses\drip_notifications;

if (!defined('ABSPATH')) {
    die('You are not allowed to call this page directly.');
}

/**
 * Dedupe store for sent drip notifications, backed by user meta.
 *
 * Each sent notification is recorded as a user meta entry keyed by content ID
 * (`mpcs_drip_notified_{content_id}`), mirroring how MemberPress Courses already
 * tracks per-lesson state (`mpcs_lesson_started_{id}`). This guarantees a learner
 * is never emailed twice for the same item, is cleaned up automatically when the
 * user is deleted, and needs no custom table.
 *
 * The optional per-section grouping mode additionally records a per-section key
 * (`mpcs_drip_notified_section_{section_id}`) so only one email is sent per
 * newly-unlocked section.
 */
class Ledger
{
    /**
     * Meta key prefix for a notified content item.
     */
    const META_PREFIX = 'mpcs_drip_notified_';

    /**
     * Meta key prefix for a notified section (per-section grouping mode).
     */
    const SECTION_META_PREFIX = 'mpcs_drip_notified_section_';

    /**
     * Meta key recording that a content item was notified to a user.
     *
     * @param int $content_id The content post ID.
     * @return string
     */
    public static function content_meta_key($content_id)
    {
        return self::META_PREFIX . (int) $content_id;
    }

    /**
     * Meta key recording that a section was notified to a user.
     *
     * @param int $section_id The section ID.
     * @return string
     */
    public static function section_meta_key($section_id)
    {
        return self::SECTION_META_PREFIX . (int) $section_id;
    }

    /**
     * Whether a notification has already been recorded for this user/content.
     *
     * @param int $user_id    The user ID.
     * @param int $content_id The content post ID.
     * @return bool
     */
    public static function exists($user_id, $content_id)
    {
        return metadata_exists('user', (int) $user_id, self::content_meta_key($content_id));
    }

    /**
     * Whether any item within a section has already been notified to a user.
     *
     * Used by the optional per-section grouping mode so only one email is sent
     * per newly-unlocked section.
     *
     * @param int $user_id    The user ID.
     * @param int $section_id The section ID.
     * @return bool
     */
    public static function exists_for_section($user_id, $section_id)
    {
        if (empty($section_id)) {
            return false;
        }

        return metadata_exists('user', (int) $user_id, self::section_meta_key($section_id));
    }

    /**
     * Record a sent notification.
     *
     * Uses unique add_user_meta so repeat scans never create duplicates. The
     * stored value is the datetime the item became available (for reference).
     *
     * @param int                     $user_id      The user ID.
     * @param int                     $content_id   The content post ID.
     * @param int                     $section_id   The section ID (0 if unknown).
     * @param \DateTimeInterface|null $available_at When the item became available.
     * @return void
     */
    public static function record($user_id, $content_id, $section_id = 0, $available_at = null)
    {
        $user_id = (int) $user_id;

        $value = ($available_at instanceof \DateTimeInterface)
            ? $available_at->format('Y-m-d H:i:s')
            : gmdate('Y-m-d H:i:s');

        add_user_meta($user_id, self::content_meta_key($content_id), $value, true);

        if ((int) $section_id > 0) {
            add_user_meta($user_id, self::section_meta_key($section_id), $value, true);
        }
    }
}
