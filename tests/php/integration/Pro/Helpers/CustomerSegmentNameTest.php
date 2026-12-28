<?php
namespace YayTests\Integration\Pro\Helpers;

use WP_UnitTestCase;
use YayLoyalty\Pro\Helpers\CustomerSegmentsHelper;
use YayLoyalty\Pro\YayLoyaltyPro;

/**
 * A segment name keeps its first 60 letters in any language, and the segment is always stored.
 *
 * @group P-50
 */
final class CustomerSegmentNameTest extends WP_UnitTestCase {

    private const LONG     = 'Khách hàng thân thiết ở Đà Nẵng có hơn năm trăm điểm thưởng còn hiệu lực';
    private const FIRST_60 = 'Khách hàng thân thiết ở Đà Nẵng có hơn năm trăm điểm thưởng ';

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( YayLoyaltyPro::class ) ) {
            $this->markTestSkipped( 'Pro is not booted on this site.' );
        }

        delete_option( CustomerSegmentsHelper::OPTION_SEGMENTS );
    }

    public function test_a_long_vietnamese_name_is_stored_next_to_the_earlier_segments() {
        $this->save( 'High balance' );
        $this->save( self::LONG );

        $this->assertSame( [ 'High balance', rtrim( self::FIRST_60 ) ], $this->stored_names() );
    }

    public function test_a_name_with_its_accents_stored_apart_keeps_60_whole_letters() {
        $letter = "e\u{0302}\u{0301}";

        $this->save( str_repeat( $letter, 72 ) );

        $this->assertSame( [ str_repeat( $letter, 60 ) ], $this->stored_names() );
    }

    public function test_a_hindi_name_is_counted_as_the_field_does() {
        $this->save( str_repeat( 'क्षि', 40 ) );

        $this->assertSame( [ str_repeat( 'क्षि', 30 ) ], $this->stored_names() );
    }

    public function test_a_chinese_name_of_60_characters_is_stored_whole_and_can_be_removed() {
        $name = str_repeat( '客戶忠誠度計劃會員卡', 6 );

        $this->save( $name );
        $this->assertSame( [ $name ], $this->stored_names() );

        $this->assertSame( [], CustomerSegmentsHelper::remove_segment( CustomerSegmentsHelper::sanitize_name( $name ) ) );
        $this->assertSame( [], $this->stored_names() );
    }

    public function test_names_that_differ_after_40_letters_both_save_and_a_real_duplicate_is_refused() {
        $start = str_repeat( 'Đ', 40 );

        $this->save( $start . ' một' );
        $this->save( $start . ' hai' );

        $this->assertSame( [ $start . ' một', $start . ' hai' ], $this->stored_names() );
        $this->assertSame( 'duplicate', CustomerSegmentsHelper::rejection_reason( str_repeat( 'đ', 40 ) . ' HAI' ) );
    }

    /** Saves as the REST controller does. */
    private function save( string $name ): void {
        $name = CustomerSegmentsHelper::sanitize_name( $name );

        $this->assertNull( CustomerSegmentsHelper::rejection_reason( $name ) );
        CustomerSegmentsHelper::append_segment( $name, [] );
    }

    /** @return string[] Read from the database, not the options cache. */
    private function stored_names(): array {
        wp_cache_flush();

        return array_column( CustomerSegmentsHelper::get_segments(), 'name' );
    }
}
