<?php
namespace YayTests\Unit\Utils;

use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Storefront\LauncherVisibility;
use YayLoyalty\Utils\Roles;
use YayTests\Unit\TestCase;

/**
 * @group P-56
 */
final class RolesTest extends TestCase {

    /** @return array<string, array{0: string[], 1: string[], 2: bool}> */
    public function lists(): array {
        return [
            'capitals'         => [ [ 'Wholesale_VIP' ], [ 'wholesale_vip' ], true ],
            'a space'          => [ [ 'Shop VIP' ], [ 'shopvip' ], true ],
            'a dot, unsanitized' => [ [ 'VIP.gold' ], [ 'vip.gold' ], true ],
            'one of several'   => [ [ 'customer', 'Wholesale_VIP' ], [ 'editor', 'wholesale_vip' ], true ],
            'another role'     => [ [ 'Wholesale_VIP' ], [ 'wholesale' ], false ],
            'nothing readable' => [ [ '' ], [ '', '***' ], false ],
            'a guest'          => [ [], [ 'wholesale_vip' ], false ],
        ];
    }

    /** @dataProvider lists */
    public function test_roles_match_whatever_their_case( array $roles, array $picked, bool $expected ) {
        $this->assertSame( $expected, Roles::intersects( $roles, $picked ) );
        $this->assertSame( ! $expected, LauncherVisibility::is_visible( [ 'hide_for_roles' => $picked ], false, 0, $roles ) );
    }

    public function test_an_excluded_role_with_capitals_is_outside_the_program() {
        $this->given_settings( [ 'excluded_roles' => [ 'wholesale_vip' ] ] );
        \Brain\Monkey\Functions\when( 'get_user_meta' )->justReturn( '' );

        $this->assertSame( ProgramGate::REASON_EXCLUDED_ROLE, ProgramGate::member_denial( 7, [ 'Wholesale_VIP' ] ) );
        $this->assertNull( ProgramGate::member_denial( 7, [ 'customer' ] ) );
    }
}
