<?php
namespace YayTests\Unit\Utils;

use YayLoyalty\Utils\AnonymousId;
use YayTests\Unit\TestCase;

/**
 * @group P-14
 */
final class AnonymousIdTest extends TestCase {

    public function test_only_ids_from_the_base_up_are_anonymous() {
        $this->assertFalse( AnonymousId::is_anonymous( 1 ) );
        $this->assertFalse( AnonymousId::is_anonymous( AnonymousId::BASE - 1 ) );
        $this->assertTrue( AnonymousId::is_anonymous( AnonymousId::BASE ) );
        $this->assertTrue( AnonymousId::is_anonymous( AnonymousId::BASE + 1 ) );
    }

    public function test_the_range_stays_exact_in_javascript_numbers() {
        $this->assertLessThan( 2 ** 53 - 1_000_000_000, AnonymousId::BASE );
    }
}
