<?php
namespace YayLoyalty\Integrations\YayWholesale;

use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Utils\SingletonTrait;
use YayWholesaleB2B\Helpers\CustomerHelper;
use YayWholesaleB2B\Helpers\PricingHelpers\ShopPricingHelper;

defined( 'ABSPATH' ) || exit;

/**
 * YayWholesale sets a wholesale customer's price only in the cart, so the product page's points estimate is given the
 * wholesale price that page shows. An order earns on the price paid and needs nothing here.
 */
final class YayWholesaleIntegration {

    use SingletonTrait;

    protected function __construct() {
        add_filter( ContextFactory::ESTIMATE_PRICE_FILTER, [ $this, 'estimate_price' ], 10, 3 );
    }

    /**
     * The wholesale price for the buyer's role, in the shopper's currency; $price for anyone else.
     *
     * @param float|string $price
     * @return float|string
     */
    public function estimate_price( $price, \WC_Product $product, int $user_id ) {
        // Checked when the price is asked for: YayWholesale may boot after YayLoyalty.
        if ( ! is_callable( [ CustomerHelper::class, 'get_wholesale_role' ] ) || ! is_callable( [ ShopPricingHelper::class, 'get_wholesale_price_for_display' ] ) ) {
            return $price;
        }

        $role = CustomerHelper::get_wholesale_role( get_userdata( $user_id ) );

        return null === $role ? $price : (float) ShopPricingHelper::get_wholesale_price_for_display( $product, $role );
    }
}
