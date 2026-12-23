<?php
namespace YayTests\Integration\Engine\Emails;

use WP_UnitTestCase;
use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Engine\Storefront\LauncherPayload;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Helpers\EmailsHelper;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Repositories\RewardRepository;

/**
 * What the Points earned email tells a customer.
 *
 * @group P-29
 */
final class PointsEarnedDesignTest extends WP_UnitTestCase {

    /** @var int */
    private $customer;

    public function set_up() {
        parent::set_up();
        SettingsHelper::update_settings( [ 'enabled' => true ] );
        $this->customer = self::factory()->user->create(
            [
                'role'         => 'customer',
                'first_name'   => 'Anna',
                'display_name' => 'anna-login',
            ]
        );
    }

    public function test_the_greeting_uses_the_first_name_only() {
        $this->assertSame( 'Hi Anna,', $this->values( 150 )['greeting'] );

        update_user_meta( $this->customer, 'first_name', '' );
        $values = $this->values( 150 );
        $this->assertSame( 'Hi there,', $values['greeting'] );
        $this->assertSame( 'anna-login', $values['greeting_name'], 'Saved designs keep the display name.' );
    }

    /** @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: string}> Minimum, step, balance, then the goal and the discount. */
    public static function balances(): array {
        return [
            'below the minimum'                => [ 500, 100, 224, 500, '5.00' ],
            'a minimum off the step'           => [ 250, 100, 0, 300, '3.00' ],
            'under one dollar is not a reward' => [ 10, 10, 50, 100, '1.00' ],
            'at the goal'                      => [ 500, 100, 500, 500, '5.00' ],
            'past the goal, it takes more off' => [ 500, 100, 1250, 500, '12.00' ],
        ];
    }

    /** @dataProvider balances */
    public function test_the_next_reward_follows_the_discount( int $min, int $step, int $balance, int $goal, string $off ) {
        $this->discount(
            [
                'min_points' => $min,
                'increment'  => $step,
            ]
        );

        $next = $this->values( $balance )['next_reward'];

        $this->assertSame( $balance, $next['balance'] );
        $this->assertSame( $goal, $next['goal'] );
        $this->assertStringContainsString( $off, wp_strip_all_tags( $next['off'] ) );
        $this->assertSame( $goal, LauncherPayload::for_user( DesignHelper::get_design(), $this->customer )['redeem']['unlock_points'] );
    }

    public function test_there_is_no_next_reward_while_the_discount_is_off() {
        $this->discount( [], Status::PAUSED );

        $this->assertNull( $this->values( 150 )['next_reward'] );
    }

    private function values( int $balance ): array {
        $email = clone EmailsHelper::registered_emails()[ PointsEarnedEmail::ID ];
        $entry = new LedgerEntry( null, $this->customer, 50, $balance, LedgerType::EARN, LedgerSource::ORDER );
        $send  = new \ReflectionMethod( $email, 'prepare' );
        $send->setAccessible( true );
        $send->invoke( $email, $entry );

        return $email->get_template_values();
    }

    /** The built-in points discount, at 100 points per 1.00. */
    private function discount( array $config, string $status = Status::ACTIVE ): void {
        $rewards = new RewardRepository();
        $reward  = $rewards->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG );
        $rewards->update(
            (int) $reward->get_id(),
            [
                'config' => wp_json_encode( array_merge( $reward->get_config(), $config ) ),
                'status' => $status,
            ],
            [ '%s', '%s' ]
        );
    }
}
