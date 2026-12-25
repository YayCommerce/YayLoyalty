<?php
namespace YayTests\Unit\Engine\Points;

use YayLoyalty\Engine\Points\BaseCalculator;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Points\ContextLineItem;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\Status;
use YayLoyalty\Models\Campaign;
use YayTests\Unit\TestCase;

/**
 * What an award tells its later refunds about the lines it was worked out on.
 *
 * @group P-43
 */
final class AwardBasisTest extends TestCase {

	/** @dataProvider campaigns */
	public function test_names_what_the_campaign_counted( array $config, array $expected ) {
		$campaign = new Campaign( 1, 'Orders', 'orders', CampaignTrigger::PURCHASE, Status::ACTIVE, 0, $config );
		$lines    = [
			new ContextLineItem( 10, null, [ 3 ], 1, 50.0, 50.0, 0.0, 101 ),
			new ContextLineItem( 11, 12, [ 4 ], 1, 50.0, 50.0, 5.0, 102 ),
		];
		$ctx      = new Context( 7, '2026-12-25 00:00:00', 'USD', 1.0, $lines, 100.0, 0.0, [], [ 'customer' ] );

		$this->assertSame( $expected, BaseCalculator::basis( $campaign, $ctx ) );
	}

	public static function campaigns(): array {
		return [
			'nothing left out, no tax' => [ [], [ 'counted' => [ 101 => [ 'product' => 10, 'amount' => 50.0 ], 102 => [ 'product' => 11, 'amount' => 50.0 ] ], 'with_tax' => false ] ],
			'an exclusion not ordered' => [ [ 'excluded_product_ids' => [ 99 ] ], [ 'counted' => [ 101 => [ 'product' => 10, 'amount' => 50.0 ], 102 => [ 'product' => 11, 'amount' => 50.0 ] ], 'with_tax' => false ] ],
			'a product'                => [ [ 'excluded_product_ids' => [ 10 ] ], [ 'counted' => [ 102 => [ 'product' => 11, 'amount' => 50.0 ] ], 'with_tax' => false ] ],
			'a category'               => [ [ 'excluded_category_ids' => [ 4 ] ], [ 'counted' => [ 101 => [ 'product' => 10, 'amount' => 50.0 ] ], 'with_tax' => false ] ],
			'tax counted'              => [ [ 'include_tax' => true ], [ 'counted' => [ 101 => [ 'product' => 10, 'amount' => 50.0 ], 102 => [ 'product' => 11, 'amount' => 55.0 ] ], 'with_tax' => true ] ],
			'a product and tax'        => [ [ 'include_tax' => true, 'excluded_product_ids' => [ 10 ] ], [ 'counted' => [ 102 => [ 'product' => 11, 'amount' => 55.0 ] ], 'with_tax' => true ] ],
		];
	}
}
