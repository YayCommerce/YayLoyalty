<?php
namespace YayTests\Integration\Engine;

use WP_UnitTestCase;
use YayLoyalty\Database\Installer;
use YayLoyalty\Engine\Privacy\PersonalDataEraser;
use YayLoyalty\Repositories\CustomerMetaRepository;
use YayLoyalty\Repositories\CustomerRepository;

/**
 * Deleting a user from the whole network keeps their name and email on every site with their record where the
 * plugin is active. Runs only with WP_MULTISITE=1.
 *
 * @group B-23
 */
final class CustomerActivityListenerTest extends WP_UnitTestCase {

    private const EMAIL = 'network-gone@example.test';

    public function test_a_network_deletion_is_kept_on_every_active_site_with_a_record() {
        $this->skipWithoutMultisite();
        $user_id  = self::factory()->user->create(
            [
                'user_email'   => self::EMAIL,
                'display_name' => 'Network Gone',
            ]
        );
        $active   = $this->site_with_record( $user_id );
        $inactive = $this->site_with_record( $user_id );
        $network  = self::factory()->network->create(
            [
                'domain' => 'other.test',
                'path'   => '/',
            ]
        );
        $foreign  = $this->site_with_record(
            $user_id,
            [
                'domain'     => 'other.test',
                'path'       => '/',
                'network_id' => $network,
            ]
        );
        update_network_option( $network, 'active_sitewide_plugins', [ YAYLOYALTY_BASE_NAME => time() ] );
        self::factory()->blog->create();
        ( new CustomerRepository() )->ensure_row( $user_id );
        update_blog_option( $active, 'active_plugins', [ YAYLOYALTY_BASE_NAME ] );
        $this->assertFalse( is_user_member_of_blog( $user_id, $active ) );
        $here = get_current_blog_id();

        wpmu_delete_user( $user_id );

        $this->assertSame( $here, get_current_blog_id() );
        $meta     = new CustomerMetaRepository();
        $expected = [ $user_id ];
        $this->assertSame( $expected, $meta->user_ids_by_deleted_email( self::EMAIL ) );

        switch_to_blog( $inactive );
        $this->assertSame( [], $meta->user_ids_by_deleted_email( self::EMAIL ) );
        restore_current_blog();

        switch_to_blog( $foreign );
        $this->assertSame( $expected, $meta->user_ids_by_deleted_email( self::EMAIL ) );
        restore_current_blog();

        switch_to_blog( $active );
        $this->assertSame( $expected, $meta->user_ids_by_deleted_email( self::EMAIL ) );
        $erased = PersonalDataEraser::erase( self::EMAIL );
        $this->assertTrue( $erased['items_removed'] );
        $this->assertNull( ( new CustomerRepository() )->find_by_user_id( $user_id ) );
        restore_current_blog();
    }

    private function site_with_record( int $user_id, array $site = [] ): int {
        $blog_id = self::factory()->blog->create( $site );
        switch_to_blog( $blog_id );
        Installer::install();
        ( new CustomerRepository() )->ensure_row( $user_id );
        restore_current_blog();

        return $blog_id;
    }
}
