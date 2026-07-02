<?php

namespace memberpress\courses\drip_notifications\tests;

use PHPUnit\Framework\TestCase;
use memberpress\courses\drip_notifications\DripDateCalculator;

/**
 * Tests the gatekeeping logic in DripDateCalculator::available_date() — i.e.
 * when the add-on decides an item is/ is not drip-scheduled. The drip math
 * itself belongs to the parent plugin and is mocked here.
 */
class DripDateCalculatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        cc_reset_globals();
    }

    /**
     * Seed a happy-path lesson (id 10) in an enabled, dripping course (id 1).
     */
    private function seedHappyPath()
    {
        $GLOBALS['__posts'][10]   = new \WP_Post(['ID' => 10, 'post_type' => 'mpcs-lesson', 'post_title' => 'Lesson Ten']);
        $GLOBALS['__lessons'][10] = ['section_id' => 2, 'course_id' => 1];
        $GLOBALS['__courses'][1]  = ['dripping' => 'enabled', 'drip_frequency_type' => 'days', 'drip_type' => 'course_start'];
        $GLOBALS['__sections'][2] = ['id' => 2, 'title' => 'Module 2'];
        $GLOBALS['__drip_item_info'] = ['current_index' => 1];
        $GLOBALS['__drip_available'] = new \DateTimeImmutable('2026-06-01 09:00:00', new \DateTimeZone('UTC'));
    }

    public function testReturnsDateOnHappyPath()
    {
        $this->seedHappyPath();

        $result = DripDateCalculator::available_date(10, 5);

        $this->assertInstanceOf(\DateTimeImmutable::class, $result);
        $this->assertSame('2026-06-01 09:00:00', $result->format('Y-m-d H:i:s'));
    }

    public function testReturnsFalseWhenPostMissing()
    {
        $this->assertFalse(DripDateCalculator::available_date(999, 5));
    }

    public function testReturnsFalseForNonLessonPostType()
    {
        $this->seedHappyPath();
        $GLOBALS['__posts'][10]->post_type = 'page';

        $this->assertFalse(DripDateCalculator::available_date(10, 5));
    }

    public function testReturnsFalseWhenCourseMissing()
    {
        $this->seedHappyPath();
        $GLOBALS['__lessons'][10]['course_id'] = 0; // course() returns false

        $this->assertFalse(DripDateCalculator::available_date(10, 5));
    }

    public function testReturnsFalseWhenDrippingDisabled()
    {
        $this->seedHappyPath();
        $GLOBALS['__courses'][1]['dripping'] = 'disabled';

        $this->assertFalse(DripDateCalculator::available_date(10, 5));
    }

    public function testReturnsFalseForFirstItem()
    {
        $this->seedHappyPath();
        $GLOBALS['__drip_item_info'] = ['current_index' => 0]; // first item is never dripped

        $this->assertFalse(DripDateCalculator::available_date(10, 5));
    }

    public function testReturnsFalseWhenItemInfoHasNoIndex()
    {
        $this->seedHappyPath();
        $GLOBALS['__drip_item_info'] = ['something' => 'else'];

        $this->assertFalse(DripDateCalculator::available_date(10, 5));
    }

    public function testReturnsFalseWhenDripThrows()
    {
        $this->seedHappyPath();
        $GLOBALS['__drip_throw'] = true; // e.g. base date not resolvable yet

        $this->assertFalse(DripDateCalculator::available_date(10, 5));
    }

    public function testIsBypassedDelegatesToParent()
    {
        $this->seedHappyPath();

        $GLOBALS['__drip_bypassed'] = true;
        $this->assertTrue(DripDateCalculator::is_bypassed(new \stdClass(), 5, 10));

        $GLOBALS['__drip_bypassed'] = false;
        $this->assertFalse(DripDateCalculator::is_bypassed(new \stdClass(), 5, 10));
    }

    public function testIsBypassedReturnsFalseWhenPostMissing()
    {
        $GLOBALS['__drip_bypassed'] = true; // would be true, but post is missing
        $this->assertFalse(DripDateCalculator::is_bypassed(new \stdClass(), 5, 999));
    }
}
