import { type Browser, type Locator, type Page } from '@playwright/test';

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

/** The order's earn rows as "source points multiplier", e.g. [ "order 75 1.25" ]. */
function earnRows( order: string ): string[] {
	return wp( 'db', 'query', `SELECT source, points, IFNULL(tier_multiplier, '-') FROM wp_yayloyalty_ledger WHERE order_id = ${ order } AND type = 'earn' ORDER BY source`, '--skip-column-names' )
		.split( '\n' )
		.filter( Boolean )
		.map( ( line ) => line.split( '\t' ).join( ' ' ) );
}

// Runs only where WooCommerce Subscriptions is installed and active; it isn't in the repo or in CI.
test.describe( 'An early renewal from My Account earns at the tier held when it was placed', { tag: [ '@P-16', '@flow-order-tier-early-renewal' ] }, () => {
	let active = false;
	let product: string;
	let silver: string;
	let gold: string;
	const campaigns: string[] = [];

	test.beforeAll( () => {
		active = '1' === wp( 'eval', 'echo function_exists( "wcs_create_subscription" ) ? 1 : 0;' );
		if ( ! active ) {
			return;
		}
		wp( 'eval', 'YayLoyalty\\Helpers\\SettingsHelper::update_settings( [ "tiers_enabled" => true, "max_points_per_day" => null ] );' );
		silver = wp( 'db', 'query', "SELECT id FROM wp_yayloyalty_tiers WHERE name = 'Silver' AND deleted_at IS NULL", '--skip-column-names' );
		gold = wp( 'db', 'query', "SELECT id FROM wp_yayloyalty_tiers WHERE name = 'Gold' AND deleted_at IS NULL", '--skip-column-names' );
		product = wp(
			'eval',
			'$p = new WC_Product_Simple(); $p->set_name( "E2E renewal box" ); $p->set_regular_price( "60" ); $p->set_virtual( true ); $p->set_status( "publish" ); $p->save(); echo $p->get_id();'
		);
	} );

	test.afterAll( () => {
		if ( ! active ) {
			return;
		}
		wp( 'eval', 'YayLoyalty\\Helpers\\SettingsHelper::update_settings( [ "tiers_enabled" => false ] );' );
		for ( const id of campaigns ) {
			wp( 'db', 'query', `DELETE FROM wp_yayloyalty_campaigns WHERE id = ${ id }` );
		}
		wp( 'post', 'delete', product, '--force' );
	} );

	/** A Silver customer with an active manual subscription to the $60 box; logged in, on its page. */
	async function renewEarly( browser: Browser, baseURL: string | undefined ): Promise< { order: string; customer: number } > {
		const customer = newCustomer();
		wp( 'eval', `( new YayLoyalty\\Repositories\\CustomerRepository() )->ensure_row( ${ customer.id } ); ( new YayLoyalty\\Repositories\\CustomerRepository() )->set_tier_state( ${ customer.id }, [ 'tier_id' => ${ silver } ] );` );
		const subscription = wp(
			'eval',
			`$s = wcs_create_subscription( [ 'customer_id' => ${ customer.id }, 'billing_period' => 'month', 'billing_interval' => 1 ] );` +
				` $s->add_product( wc_get_product( ${ product } ), 1 ); $s->set_requires_manual_renewal( true ); $s->calculate_totals(); $s->save();` +
				` $s->update_dates( [ 'next_payment' => gmdate( 'Y-m-d H:i:s', strtotime( '+1 month' ) ) ] ); $s->update_status( 'active' ); echo $s->get_id();`
		);

		const page = await ( await browser.newContext( { baseURL } ) ).newPage();
		await page.goto( '/wp-login.php' );
		await page.locator( '#user_login' ).fill( customer.login );
		await page.locator( '#user_pass' ).fill( PASSWORD );
		await page.locator( '#wp-submit' ).click();
		await page.waitForURL( /wp-admin|my-account/ );

		await page.goto( `/my-account/view-subscription/${ subscription }/` );
		await page.getByRole( 'link', { name: 'Renew now' } ).click();
		await page.waitForURL( /checkout/ );
		await page.getByRole( 'button', { name: 'Renew subscription' } ).click();
		await expect( page ).toHaveURL( /order-received/ );

		return { order: new URL( page.url() ).pathname.split( '/' ).filter( Boolean ).pop() as string, customer: customer.id };
	}

	/** Completes the order on its admin screen and returns its order notes. */
	async function complete( page: Page, order: string ): Promise< Locator > {
		await page.goto( `/wp-admin/post.php?post=${ order }&action=edit` );
		await page.locator( '#order_status' ).selectOption( 'wc-completed', { force: true } );
		await page.locator( 'button[name="save"]' ).click();

		return page.locator( '#woocommerce-order-notes .note_content' );
	}

	test( 'a promotion before completing keeps the placed Silver tier', async ( { browser, baseURL, page } ) => {
		test.skip( ! active, 'WooCommerce Subscriptions is not active.' );
		const { order, customer } = await renewEarly( browser, baseURL );

		expect( wp( 'eval', `echo wcs_order_contains_renewal( ${ order } ) ? 'renewal' : 'not a renewal';` ) ).toBe( 'renewal' );
		wp( 'eval', `( new YayLoyalty\\Repositories\\CustomerRepository() )->set_tier_state( ${ customer }, [ 'tier_id' => ${ gold } ] );` );

		const notes = await complete( page, order );
		await expect( notes.filter( { hasText: 'Points for this order use the Silver tier (×1.25), the tier held when it was placed.' } ) ).toHaveCount( 1 );
		expect( earnRows( order ) ).toEqual( [ 'order 75 1.25' ] );
	} );

	test( 'a replacing renewal campaign whose conditions miss earns order points once, with the note', async ( { browser, baseURL, page } ) => {
		test.skip( ! active, 'WooCommerce Subscriptions is not active.' );
		campaigns.push(
			wp(
				'eval',
				'$now = YayLoyalty\\Utils\\Dates::now(); echo ( new YayLoyalty\\Repositories\\CampaignRepository() )->insert( new YayLoyalty\\Models\\Campaign( null, "E2E renewal", "e2e-renewal-" . wp_rand(), "renewal", "active", 0, [ "points" => 50, "replace_purchase" => true ], [ [ "type" => "user_role", "operator" => "in", "value" => [ "wholesale" ] ] ], null, null, false, null, $now, $now ) );'
			)
		);
		const { order } = await renewEarly( browser, baseURL );

		const notes = await complete( page, order );
		await expect( notes.filter( { hasText: 'No renewal campaign applied (its conditions or dates). This renewal earns order points instead.' } ) ).toHaveCount( 1 );
		expect( earnRows( order ) ).toEqual( [ 'order 75 1.25' ] );
	} );
} );
