<?php
namespace YayTests\Integration\Engine\Emails;

use WP_UnitTestCase;
use YayLoyalty\Engine\Emails\LoyaltyEmail;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\EmailsHelper;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Repositories\RewardRepository;

/** A customer called Anna, and a loyalty email about 50 points for them. */
abstract class ReadyEmailTestCase extends WP_UnitTestCase {

    /** @var int */
    protected $customer;

    public function set_up() {
        parent::set_up();
        SettingsHelper::update_settings(
            [
                'enabled'               => true,
                'points_label_singular' => 'Point',
                'points_label_plural'   => 'Points',
            ]
        );
        $this->customer = self::factory()->user->create(
            [
                'role'         => 'customer',
                'first_name'   => 'Anna',
                'display_name' => 'anna-login',
            ]
        );
    }

    protected function prepared( string $id, string $source, int $balance = 224, int $points = 50 ): LoyaltyEmail {
        $emails = EmailsHelper::registered_emails();

        if ( ! isset( $emails[ $id ] ) ) {
            $this->markTestSkipped( "$id is not registered: Pro is off." );
        }

        $email = clone $emails[ $id ];
        $send  = new \ReflectionMethod( $email, 'prepare' );
        $send->setAccessible( true );
        $send->invoke( $email, new LedgerEntry( null, $this->customer, $points, $balance, LedgerType::EARN, $source ) );

        return $email;
    }

    /** The built-in points discount, at 100 points per 1.00. */
    protected function discount( array $config, string $status = Status::ACTIVE ): void {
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
