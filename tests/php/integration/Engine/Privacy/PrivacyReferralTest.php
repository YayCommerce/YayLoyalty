<?php
namespace YayTests\Integration\Engine\Privacy;

use YayLoyalty\Engine\Privacy\PersonalDataEraser;
use YayLoyalty\Pro\Enums\ReferralRejectReason;
use YayLoyalty\Pro\Enums\ReferralStatus;
use YayLoyalty\Pro\Referrals\ReferralPayout;
use YayLoyalty\Pro\Repositories\ReferralRepository;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\AnonymousId;
use YayTests\Integration\Pro\Referrals\ReferralTestCase;

require_once dirname( __DIR__, 3 ) . '/integration/Pro/Referrals/ReferralTestCase.php';

/**
 * Erasing the friend keeps a held referral, so the advocate is still paid; a referral still waiting for the friend's first order is rejected.
 *
 * @group P-14
 */
final class PrivacyReferralTest extends ReferralTestCase {

	public function set_up() {
		parent::set_up();
		( new LedgerService( new LedgerRepository(), new CustomerRepository(), new CampaignRepository() ) )->adjust( $this->friend_id, 10, 'grant', 1 );
	}

	public function test_a_held_referral_still_pays_the_advocate_after_the_friend_is_erased() {
		$this->complete_order( 60.0, 'friend@example.test', 'completed', HOUR_IN_SECONDS );
		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );
		$before = $this->balance( $this->advocate_id );

		PersonalDataEraser::erase( get_userdata( $this->friend_id )->user_email );

		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );
		$this->assertTrue( AnonymousId::is_anonymous( (int) $this->referral()->get_friend_user_id() ) );
		$this->assertSame( ReferralStatus::REWARDED, ( new ReferralPayout( new ReferralRepository() ) )->pay( $this->referral() ) );
		$this->assertSame( $before + 1000, $this->balance( $this->advocate_id ) );
	}

	public function test_a_pending_referral_is_rejected_when_the_friend_is_erased() {
		PersonalDataEraser::erase( get_userdata( $this->friend_id )->user_email );

		$this->assertSame( ReferralStatus::REJECTED, $this->referral()->get_status() );
		$this->assertSame( ReferralRejectReason::ERASED, $this->referral()->to_array()['reject_reason'] );
	}
}
