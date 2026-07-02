<?php

namespace memberpress\courses\drip_notifications\tests;

use PHPUnit\Framework\TestCase;
use memberpress\courses\drip_notifications\Ledger;

/**
 * Tests the user-meta-backed dedupe ledger.
 */
class LedgerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        cc_reset_globals();
    }

    public function testMetaKeysUseExpectedPrefixes()
    {
        $this->assertSame('mpcs_drip_notified_10', Ledger::content_meta_key(10));
        $this->assertSame('mpcs_drip_notified_section_2', Ledger::section_meta_key(2));
    }

    public function testExistsReflectsRecordedMeta()
    {
        $this->assertFalse(Ledger::exists(5, 10));

        Ledger::record(5, 10, 0, new \DateTimeImmutable('2026-06-01 09:00:00', new \DateTimeZone('UTC')));

        $this->assertTrue(Ledger::exists(5, 10));
        $this->assertFalse(Ledger::exists(5, 11), 'unrelated content must be unaffected');
        $this->assertFalse(Ledger::exists(6, 10), 'unrelated user must be unaffected');
    }

    public function testRecordStoresAvailableDateAsValue()
    {
        Ledger::record(5, 10, 0, new \DateTimeImmutable('2026-06-01 09:00:00', new \DateTimeZone('UTC')));

        $this->assertSame('2026-06-01 09:00:00', $GLOBALS['__usermeta'][5]['mpcs_drip_notified_10']);
    }

    public function testRecordIsIdempotent()
    {
        Ledger::record(5, 10, 0, new \DateTimeImmutable('2026-06-01 09:00:00', new \DateTimeZone('UTC')));
        // A second record (e.g. a later scan) must not overwrite or duplicate.
        Ledger::record(5, 10, 0, new \DateTimeImmutable('2030-01-01 00:00:00', new \DateTimeZone('UTC')));

        $this->assertSame('2026-06-01 09:00:00', $GLOBALS['__usermeta'][5]['mpcs_drip_notified_10']);
    }

    public function testRecordWritesSectionMetaWhenSectionGiven()
    {
        Ledger::record(5, 10, 2, new \DateTimeImmutable('2026-06-01 09:00:00', new \DateTimeZone('UTC')));

        $this->assertTrue(Ledger::exists_for_section(5, 2));
        $this->assertArrayHasKey('mpcs_drip_notified_section_2', $GLOBALS['__usermeta'][5]);
    }

    public function testRecordSkipsSectionMetaWhenSectionZero()
    {
        Ledger::record(5, 10, 0, null);

        $this->assertArrayNotHasKey('mpcs_drip_notified_section_0', $GLOBALS['__usermeta'][5] ?? []);
    }

    public function testExistsForSectionShortCircuitsOnEmptySection()
    {
        $this->assertFalse(Ledger::exists_for_section(5, 0));
    }

    public function testRecordWithNullAvailableStoresTimestamp()
    {
        Ledger::record(5, 10, 0, null);

        $this->assertTrue(Ledger::exists(5, 10));
        $this->assertNotEmpty($GLOBALS['__usermeta'][5]['mpcs_drip_notified_10']);
    }
}
