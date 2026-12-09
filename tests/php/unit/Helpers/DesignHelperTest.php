<?php
namespace YayTests\Unit\Helpers;

use Brain\Monkey\Functions;
use YayLoyalty\Helpers\DesignHelper;
use YayTests\Unit\TestCase;

/**
 * The storefront display switches read as on for a store upgraded from 1.1.0, and a saved value survives.
 *
 * @group P-18
 */
final class DesignHelperTest extends TestCase {

    private const SWITCHES = [
        'show_launcher',
        'show_new_points_notice',
        'show_redeem_cart',
        'show_redeem_checkout',
        'show_my_points',
        'show_section_tier',
        'show_section_earn',
        'show_section_redeem',
        'show_section_claim',
        'show_section_history',
    ];

    /** @var array<string, mixed> */
    private $stored = [];

    protected function set_up() {
        parent::set_up();
        $this->given_settings( [] );
        Functions\when( 'sanitize_hex_color' )->returnArg();
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return DesignHelper::OPTION_DESIGN === $name ? $this->stored : $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->stored = $value;
                return true;
            }
        );
    }

    public function test_a_design_stored_by_1_1_0_reads_every_switch_as_on_and_keeps_its_values() {
        $this->stored = [
            'visibility'     => [
                'hide_on_mobile'       => true,
                'show_product_message' => false,
            ],
            'schema_version' => 1,
        ];

        $visibility = DesignHelper::get_design()['visibility'];

        foreach ( self::SWITCHES as $flag ) {
            $this->assertTrue( $visibility[ $flag ], $flag );
        }
        $this->assertTrue( $visibility['hide_on_mobile'] );
        $this->assertFalse( $visibility['show_product_message'] );
    }

    public function test_a_saved_false_stays_false_after_another_save_without_the_switch() {
        DesignHelper::update_design(
            [
                'visibility' => [
                    'show_launcher'     => false,
                    'show_section_tier' => false,
                ],
            ]
        );
        DesignHelper::update_design( [ 'visibility' => [ 'hide_on_mobile' => true ] ] );

        $visibility = DesignHelper::get_design()['visibility'];

        $this->assertFalse( $visibility['show_launcher'] );
        $this->assertFalse( $visibility['show_section_tier'] );
        $this->assertTrue( $visibility['hide_on_mobile'] );
        $this->assertTrue( $visibility['show_my_points'] );
    }

    /**
     * @dataProvider stored_values
     *
     * @param mixed $value Stored switch value.
     */
    public function test_a_stored_value_reads_through_rest_sanitize_boolean( $value, bool $expected ) {
        $this->stored = [ 'visibility' => [ 'show_redeem_cart' => $value ] ];

        $this->assertSame( $expected, DesignHelper::get_design()['visibility']['show_redeem_cart'] );
    }

    public function stored_values(): array {
        return [
            'string false'           => [ 'false', false ],
            'string zero'            => [ '0', false ],
            'int zero'               => [ 0, false ],
            'null keeps the default' => [ null, true ],
            'string yes'             => [ 'yes', true ],
        ];
    }

    public function test_reset_turns_every_switch_back_on() {
        Functions\when( 'delete_option' )->alias(
            function () {
                $this->stored = [];
                return true;
            }
        );
        Functions\when( 'get_current_user_id' )->justReturn( 1 );
        DesignHelper::update_design( [ 'visibility' => array_fill_keys( self::SWITCHES, false ) ] );

        $visibility = DesignHelper::reset()['visibility'];

        foreach ( self::SWITCHES as $flag ) {
            $this->assertTrue( $visibility[ $flag ], $flag );
        }
    }

    public function test_a_null_in_a_save_keeps_the_stored_value() {
        DesignHelper::update_design( [ 'visibility' => [ 'show_my_points' => false ] ] );
        DesignHelper::update_design( [ 'visibility' => [ 'show_my_points' => null ] ] );

        $this->assertFalse( DesignHelper::get_design()['visibility']['show_my_points'] );
    }
}
