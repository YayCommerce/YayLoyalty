<?php
namespace YayTests\Integration\Engine\Earning;

use WP_UnitTestCase;
use YayLoyalty\Engine\Admin\ReviewPointsNote;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;

/**
 * A review's points follow its approval: taken back when it is unpublished, given back when it is approved again, never twice.
 *
 * @group B-14
 */
final class ReviewApprovedAgainTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	/** @var int */
	private $points;

	public function set_up() {
		parent::set_up();
		remove_all_actions( 'user_register' );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
		( new CustomerRepository() )->ensure_row( $this->user_id );
	}

	public function test_points_follow_every_approval() {
		$review = $this->paid_review();

		foreach ( [ 'hold', 'spam', 'trash' ] as $status ) {
			wp_set_comment_status( $review, $status );
			$this->assertSame( 0, $this->balance(), $status );

			wp_set_comment_status( $review, 'approve' );
			$this->assertSame( $this->points, $this->balance(), 'approved after ' . $status );
			$this->assertSame( $this->points, $this->customer()->get_lifetime_earned() );
			$this->assertSame( $this->points, ( new LedgerRepository() )->window_total( $this->user_id, '2000-01-01 00:00:00', Dates::now() ) );
		}

		$this->assertCount( 4, $this->rows( LedgerType::EARN ) );
		$this->assertCount( 3, $this->rows( LedgerType::REFUND_EARN ) );

		wp_delete_comment( $review, true );
		$this->assertSame( 0, $this->balance() );
	}

	public function test_an_approval_that_fires_twice_pays_once() {
		$review = $this->paid_review();
		wp_set_comment_status( $review, 'hold' );
		wp_set_comment_status( $review, 'approve' );

		do_action( 'transition_comment_status', 'approved', 'unapproved', get_comment( $review ) );
		do_action( 'transition_comment_status', 'approved', 'unapproved', get_comment( $review ) );

		$this->assertSame( $this->points, $this->balance() );
	}

	public function test_a_second_review_of_the_product_that_was_paid_meanwhile_stays_the_only_one_paid() {
		$first = $this->paid_review();
		wp_set_comment_status( $first, 'hold' );

		$this->review( (int) get_comment( $first )->comment_post_ID );
		$this->assertSame( $this->points, $this->balance() );

		wp_set_comment_status( $first, 'approve' );
		$this->assertSame( $this->points, $this->balance() );
	}

	public function test_points_given_back_are_not_earned_again_under_the_daily_limit() {
		$review = $this->paid_review();
		wp_set_comment_status( $review, 'hold' );
		wp_set_comment_status( $review, 'approve' );

		$this->assertSame( $this->points, ( new LedgerRepository() )->points_earned_on_site_day( $this->user_id, Dates::now(), null ) );
	}

	public function test_an_approved_review_holding_no_points_does_not_block_another_of_the_product() {
		$first = $this->paid_review();
		wp_set_comment_status( $first, 'hold' );
		$second = $this->review( (int) get_comment( $first )->comment_post_ID );
		wp_set_comment_status( $first, 'approve' );
		wp_set_comment_status( $second, 'hold' );
		$this->assertSame( 0, $this->balance() );

		wp_set_comment_status( $second, 'approve' );
		$this->assertSame( $this->points, $this->balance() );
	}

	public function test_the_reviews_screen_notes_the_points_only_while_they_are_taken_back() {
		$review = $this->paid_review();
		wp_set_comment_status( $review, 'hold' );
		$this->assertStringContainsString( (string) $this->points, ReviewPointsNote::append( '', get_comment( $review ) ) );

		wp_set_comment_status( $review, 'approve' );
		$this->assertSame( '', ReviewPointsNote::append( '', get_comment( $review ) ) );
	}

	private function paid_review(): int {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->save();

		$review       = $this->review( $product->get_id() );
		$this->points = $this->balance();
		$this->assertGreaterThan( 0, $this->points );

		return $review;
	}

	/** An approved review of the product by the shopper, as a verified buyer. */
	private function review( int $product_id ): int {
		$review = self::factory()->comment->create(
			[
				'comment_post_ID'  => $product_id,
				'user_id'          => $this->user_id,
				'comment_approved' => 0,
			]
		);
		update_comment_meta( $review, 'verified', 1 );
		wp_set_comment_status( $review, 'approve' );

		return $review;
	}

	private function customer() {
		return ( new CustomerRepository() )->find_by_user_id( $this->user_id );
	}

	private function balance(): int {
		return $this->customer()->get_balance();
	}

	private function rows( string $type ): array {
		return array_filter(
			( new LedgerRepository() )->latest_for_user( $this->user_id, 50 ),
			static fn( $row ) => $type === $row->get_type()
		);
	}
}
