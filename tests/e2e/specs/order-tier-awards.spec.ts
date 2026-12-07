import { adjustPoints } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

const PASSWORD = 'password';

/** A new customer with a billing address, so the block checkout needs nothing typed. */
function newCustomer(): { id: number; login: string } {
	const login = `e2e-tier-${ Date.now() }-${ Math.floor( Math.random() * 1000 ) }`;
	const id = Number( wp( 'user', 'create', login, `${ login }@example.test`, '--role=customer', `--user_pass=${ PASSWORD }`, '--porcelain' ) );

	const billing: Record< string, string > = {
		first_name: 'Tia',
		last_name: 'Gold',
		address_1: '1 Market St',
		city: 'San Francisco',
		state: 'CA',
		postcode: '94105',
		country: 'US',
		email: `${ login }@example.test`,
		phone: '5555550100',
	};
	for ( const [ key, value ] of Object.entries( billing ) ) {
		wp( 'user', 'meta', 'update', String( id ), `billing_${ key }`, value );
	}

	return { id, login };
}

test.describe( 'Every award from one order uses the tier held when it was placed', { tag: [ '@P-16', '@flow-order-tier-awards' ] }, () => {
	let product: string;
	let milestone: string;
	let gold: string;

	test.beforeAll( () => {
		wp( 'eval', 'YayLoyalty\\Helpers\\SettingsHelper::update_settings( [ "tiers_enabled" => true, "max_points_per_day" => null ] );' );
		gold = wp( 'db', 'query', "SELECT id FROM wp_yayloyalty_tiers WHERE name = 'Gold' AND deleted_at IS NULL", '--skip-column-names' );
		product = wp(
			'eval',
			'$p = new WC_Product_Simple(); $p->set_name( "E2E tier box" ); $p->set_regular_price( "100" ); $p->set_virtual( true ); $p->set_status( "publish" ); $p->save(); echo $p->get_id();'
		);
		milestone = wp(
			'eval',
			'$now = YayLoyalty\\Utils\\Dates::now(); echo ( new YayLoyalty\\Repositories\\CampaignRepository() )->insert( new YayLoyalty\\Models\\Campaign( null, "E2E first order", "e2e-first-order-" . wp_rand(), "first_order", "active", 0, [ "points" => 200 ], [], null, null, false, null, $now, $now ) );'
		);
	} );

	test.afterAll( () => {
		wp( 'eval', 'YayLoyalty\\Helpers\\SettingsHelper::update_settings( [ "tiers_enabled" => false ] );' );
		wp( 'db', 'query', `DELETE FROM wp_yayloyalty_campaigns WHERE id = ${ milestone }` );
		wp( 'post', 'delete', product, '--force' );
	} );

	test( 'a Gold customer’s block-checkout order pays 150 and 300 at Gold, with the tier note', async ( { browser, baseURL, page } ) => {
		const customer = newCustomer();
		adjustPoints( customer.id, 2900 );
		wp( 'eval', `( new YayLoyalty\\Repositories\\CustomerRepository() )->set_tier_state( ${ customer.id }, [ 'tier_id' => ${ gold } ] );` );

		const shopper = await ( await browser.newContext( { baseURL } ) ).newPage();
		await shopper.goto( '/wp-login.php' );
		await shopper.locator( '#user_login' ).fill( customer.login );
		await shopper.locator( '#user_pass' ).fill( PASSWORD );
		await shopper.locator( '#wp-submit' ).click();
		await shopper.waitForURL( /wp-admin|my-account/ );

		await shopper.goto( `/?add-to-cart=${ product }` );
		await shopper.goto( '/checkout/' );
		await shopper.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( shopper ).toHaveURL( /order-received/ );
		const order = new URL( shopper.url() ).pathname.split( '/' ).filter( Boolean ).pop() as string;

		await page.goto( `/wp-admin/post.php?post=${ order }&action=edit` );
		await page.locator( '#order_status' ).selectOption( 'wc-completed', { force: true } );
		await page.locator( 'button[name="save"]' ).click();

		const notes = page.locator( '#woocommerce-order-notes .note_content' );
		await expect( notes.filter( { hasText: 'Points for this order use the Gold tier (×1.5), the tier held when it was placed.' } ) ).toHaveCount( 1 );
		await expect( notes.filter( { hasText: /Earned 150 points/ } ) ).toHaveCount( 1 );
		await expect( notes.filter( { hasText: /Earned 300 points \(campaign: E2E first order\)/ } ) ).toHaveCount( 1 );
	} );
} );
