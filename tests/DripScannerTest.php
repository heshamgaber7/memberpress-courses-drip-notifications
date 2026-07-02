<?php

namespace memberpress\courses\drip_notifications\tests;

use PHPUnit\Framework\TestCase;
use memberpress\courses\drip_notifications\DripScanner;

/**
 * Tests the scanner's per-item gating order (process_item) plus the merge-tag
 * builder (drip_params) and the item-type label helper.
 */
class DripScannerTest extends TestCase
{
    /** @var int */
    private $now;
    /** @var int */
    private $baseline;

    protected function setUp(): void
    {
        parent::setUp();
        cc_reset_globals();

        $this->now      = strtotime('2026-06-30 00:00:00 UTC');
        $this->baseline = strtotime('2026-01-01 00:00:00 UTC');

        // Lesson 10, course 1, section 2 — available 2026-06-01 (unlocked, post-baseline).
        $GLOBALS['__posts'][10]      = new \WP_Post(['ID' => 10, 'post_type' => 'mpcs-lesson', 'post_title' => 'Lesson Ten']);
        $GLOBALS['__lessons'][10]    = ['section_id' => 2, 'course_id' => 1];
        $GLOBALS['__courses'][1]     = ['dripping' => 'enabled', 'drip_frequency_type' => 'days', 'drip_type' => 'course_start'];
        $GLOBALS['__sections'][2]    = ['id' => 2, 'title' => 'Module 2'];
        $GLOBALS['__drip_item_info'] = ['current_index' => 1];
        $GLOBALS['__drip_available'] = new \DateTimeImmutable('2026-06-01 09:00:00', new \DateTimeZone('UTC'));
        $GLOBALS['__post_type_objects']['mpcs-lesson'] = (object) ['labels' => (object) ['singular_name' => 'Lesson']];
        $GLOBALS['__permalinks'][10] = 'https://example.test/lesson-ten';
        $GLOBALS['__options']['date_format'] = 'F j, Y';
        $GLOBALS['__options']['time_format'] = 'g:i a';
    }

    /**
     * Run process_item with the seeded scenario.
     *
     * @param bool $per_section Whether per-section grouping is on.
     */
    private function runProcessItem($per_section = false)
    {
        $course = new \memberpress\courses\models\Course(1);
        $item   = $GLOBALS['__posts'][10];
        $user   = new \WP_User(['ID' => 5, 'user_email' => 'learner@example.test']);

        cc_invoke(DripScanner::class, 'process_item', [
            $course, $item, $user, $this->now, $this->baseline, $per_section,
        ]);
    }

    private function emailSentCount()
    {
        return count($GLOBALS['__email_double']->sent);
    }

    /** Whether the notification was recorded as user meta for learner 5 / content 10. */
    private function wasRecorded()
    {
        return isset($GLOBALS['__usermeta'][5]['mpcs_drip_notified_10']);
    }

    public function testSendsAndRecordsOnHappyPath()
    {
        $this->runProcessItem();

        $this->assertSame(1, $this->emailSentCount(), 'email should be sent');
        $this->assertTrue($this->wasRecorded(), 'notification should be recorded in user meta');
        $this->assertSame('learner@example.test', $GLOBALS['__email_double']->to);
    }

    public function testSkipsWhenStillLocked()
    {
        $GLOBALS['__drip_available'] = new \DateTimeImmutable('2026-12-01 09:00:00', new \DateTimeZone('UTC'));

        $this->runProcessItem();

        $this->assertSame(0, $this->emailSentCount());
        $this->assertFalse($this->wasRecorded());
    }

    public function testSkipsWhenAvailableBeforeBaseline()
    {
        // Became available before the plugin was active -> no back-blast.
        $GLOBALS['__drip_available'] = new \DateTimeImmutable('2025-12-15 09:00:00', new \DateTimeZone('UTC'));

        $this->runProcessItem();

        $this->assertSame(0, $this->emailSentCount());
        $this->assertFalse($this->wasRecorded());
    }

    public function testSkipsWhenAlreadyNotified()
    {
        // Pre-existing dedupe meta for learner 5 / content 10.
        $GLOBALS['__usermeta'][5]['mpcs_drip_notified_10'] = '2026-06-01 09:00:00';

        $this->runProcessItem();

        $this->assertSame(0, $this->emailSentCount());
    }

    public function testSkipsWhenNotDripScheduled()
    {
        $GLOBALS['__drip_item_info'] = ['current_index' => 0]; // first item

        $this->runProcessItem();

        $this->assertSame(0, $this->emailSentCount());
    }

    public function testPerSectionSkipsWhenSectionAlreadyNotified()
    {
        // Content not yet notified, but the section already was.
        $GLOBALS['__usermeta'][5]['mpcs_drip_notified_section_2'] = '2026-06-01 09:00:00';

        $this->runProcessItem(true);

        $this->assertSame(0, $this->emailSentCount());
        $this->assertFalse($this->wasRecorded());
    }

    public function testSkipsWhenBypassed()
    {
        $GLOBALS['__drip_bypassed'] = true; // e.g. administrator

        $this->runProcessItem();

        $this->assertSame(0, $this->emailSentCount());
        $this->assertFalse($this->wasRecorded());
    }

    public function testSkipsWhenShouldNotifyFilterReturnsFalse()
    {
        $GLOBALS['__filters']['mpcs_drip_should_notify'] = function ($should, $user, $content_id, $course) {
            return false;
        };

        $this->runProcessItem();

        $this->assertSame(0, $this->emailSentCount());
        $this->assertFalse($this->wasRecorded());
    }

    public function testDoesNotRecordWhenEmailFetchFails()
    {
        $GLOBALS['__email_fetch_throw'] = true;

        $this->runProcessItem();

        $this->assertFalse($this->wasRecorded(), 'must not record if send failed');
    }

    // ---- drip_params -------------------------------------------------------

    public function testDripParamsExposesOnlyTheFourTags()
    {
        $course = new \memberpress\courses\models\Course(1);
        $lesson = new \memberpress\courses\models\Lesson(10);
        $avail  = new \DateTimeImmutable('2026-06-01 09:00:00', new \DateTimeZone('UTC'));

        $params = cc_invoke(DripScanner::class, 'drip_params', [$course, $lesson, $avail]);

        $this->assertSame(
            ['drip_item_type', 'drip_item_name', 'drip_item_url', 'drip_available_date'],
            array_keys($params)
        );
    }

    public function testDripParamsEscapesValues()
    {
        $GLOBALS['__posts'][10]->post_title = '<b>Hi</b> & "you"';

        $course = new \memberpress\courses\models\Course(1);
        $lesson = new \memberpress\courses\models\Lesson(10);
        $avail  = new \DateTimeImmutable('2026-06-01 09:00:00', new \DateTimeZone('UTC'));

        $params = cc_invoke(DripScanner::class, 'drip_params', [$course, $lesson, $avail]);

        $this->assertSame('Lesson', $params['drip_item_type']);
        $this->assertSame('&lt;b&gt;Hi&lt;/b&gt; &amp; &quot;you&quot;', $params['drip_item_name']);
        $this->assertSame('https://example.test/lesson-ten', $params['drip_item_url']);
    }

    public function testDripParamsLabelsQuizByType()
    {
        $GLOBALS['__posts'][10]->post_type = 'mpcs-quiz';
        $GLOBALS['__post_type_objects']['mpcs-quiz'] = (object) ['labels' => (object) ['singular_name' => 'Quiz']];

        $course = new \memberpress\courses\models\Course(1);
        $lesson = new \memberpress\courses\models\Lesson(10);
        $avail  = new \DateTimeImmutable('2026-06-01 09:00:00', new \DateTimeZone('UTC'));

        $params = cc_invoke(DripScanner::class, 'drip_params', [$course, $lesson, $avail]);

        $this->assertSame('Quiz', $params['drip_item_type']);
        $this->assertArrayNotHasKey('quiz_name', $params);
        $this->assertArrayNotHasKey('quiz_url', $params);
    }

    // ---- item_type_label ---------------------------------------------------

    public function testItemTypeLabelUsesPostTypeObject()
    {
        $GLOBALS['__post_type_objects']['mpcs-assignment'] = (object) ['labels' => (object) ['singular_name' => 'Assignment']];

        $label = cc_invoke(DripScanner::class, 'item_type_label', ['mpcs-assignment']);
        $this->assertSame('Assignment', $label);
    }

    public function testItemTypeLabelFallsBackToHumanizedSlug()
    {
        // No registered post type object -> derive from the slug.
        $this->assertSame('Quiz', cc_invoke(DripScanner::class, 'item_type_label', ['mpcs-quiz']));
        $this->assertSame('Section Item', cc_invoke(DripScanner::class, 'item_type_label', ['mpcs-section-item']));
    }
}
