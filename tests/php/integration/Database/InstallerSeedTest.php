<?php
namespace YayTests\Integration\Database;

use WP_UnitTestCase;
use YayLoyalty\Database\Installer;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\RewardRepository;
use YayLoyalty\Utils\Table;

/**
 * An upgrade runs before translations may load, so it must not translate the names of built-in rows it already has.
 *
 * @group B-18
 */
final class InstallerSeedTest extends WP_UnitTestCase {

    public function test_reinstall_translates_nothing() {
        Installer::install();
        $translated = [];
        add_filter(
            'gettext_yayloyalty',
            static function ( $translation, $text ) use ( &$translated ) {
                $translated[] = $text;
                return $translation;
            },
            10,
            2
        );

        Installer::install();

        $this->assertSame( [], $translated );
    }

    public function test_missing_built_in_rows_are_seeded_with_translated_names() {
        global $wpdb;
        $wpdb->delete( Table::name( 'campaigns' ), [ 'slug' => CampaignRepository::SIGNUP_SLUG ] );
        $wpdb->delete( Table::name( 'rewards' ), [ 'slug' => RewardRepository::FLEXIBLE_DISCOUNT_SLUG ] );

        add_filter( 'gettext_yayloyalty', static fn( $translation ) => 'XX ' . $translation );

        // Not install(): its table changes would commit the deletes for every later test.
        $seed = new \ReflectionMethod( Installer::class, 'seed_builtins' );
        $seed->setAccessible( true );
        $seed->invoke( null );

        $this->assertSame( 'XX Points for signing up', ( new CampaignRepository() )->find_by_slug( CampaignRepository::SIGNUP_SLUG )->get_name() );
        $this->assertSame( 'XX Points discount', ( new RewardRepository() )->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG )->get_name() );
    }

    /**
     * Creates no order: the upgrade's ALTERs commit whatever the test wrote.
     *
     * @group P-38
     */
    public function test_installing_again_keeps_one_unique_order_claim() {
        global $wpdb;

        Installer::install();
        Installer::install();

        $this->assertSame( [], Installer::verify() );
        $this->assertCount( 1, $wpdb->get_results( 'SHOW INDEX FROM `' . Table::name( 'ledger' ) . "` WHERE Column_name = 'order_claim' AND Non_unique = 0" ) );
    }
}
