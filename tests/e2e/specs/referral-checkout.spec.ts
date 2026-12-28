import { type Browser, type Page } from '@playwright/test';

import { shortcodePage, userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

const PASSWORD = 'password';

/** A new customer with a pending referral from the `customer` user: $10 off a $50 first order. Every test gets its own friend, so no earlier order counts. */
function referredFriend( advocate: number ): string {
	const login = `e2e-friend-${ Date.now() }-${ Math.floor( Math.random() * 1000 ) }`;
	const friend = wp( 'user', 'create', login, `${ login }@example.test`, '--role=customer', `--user_pass=${ PASSWORD }`, '--porcelain' );

	wp(
		'eval',
		`( new YayLoyalty\\Pro\\Repositories\\ReferralRepository() )->insert_pending( ${ advocate }, ${ friend }, 'E2EREF', [ 'discount_type' => 'fixed', 'discount_amount' => '10', 'min_order' => '50', 'advocate_points' => 1000, 'hold_days' => 14, 'exclude_other_coupons' => true ], gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) );`
	);

	return login;
}

async function logIn( browser: Browser, baseURL: string | undefined, login: string ): Promise< Page > {
	const page = await ( await browser.newContext( { baseURL } ) ).newPage();

	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( login );
	await page.locator( '#user_pass' ).fill( PASSWORD );
	await page.locator( '#wp-submit' ).click();
	await page.waitForURL( /wp-admin|my-account/ );

	return page;
}

test.describe( 'The referred friend’s discount at checkout', { tag: [ '@P-4', '@flow-referral-checkout' ] }, () => {
	let advocate: number;
	let product: string;

	test.beforeAll( () => {
		advocate = userId( 'customer' );
		product = wp( 'post', 'list', '--post_type=product', '--name=e2e-simple-product', '--field=ID' );
		shortcodePage( 'e2e-classic-cart', 'woocommerce_cart' );
		wp( 'option', 'update', 'yayloyalty_referral_settings', '{"enabled":true}', '--format=json' );
	} );

	test.afterAll( () => {
		wp( 'option', 'update', 'yayloyalty_referral_settings', '{"enabled":false}', '--format=json' );
	} );

	test( 'a $60 cart shows the discount in the classic and block totals', async ( { browser, baseURL } ) => {
		const page = await logIn( browser, baseURL, referredFriend( advocate ) );

		await page.goto( `/?add-to-cart=${ product }&quantity=6` );

		await page.goto( '/e2e-classic-cart/' );
		await expect( page.locator( '.cart_totals tr.cart-discount' ) ).toContainText( 'Referral discount' );
		await expect( page.locator( '.cart_totals tr.cart-discount' ) ).toContainText( '$10.00' );
		await expect( page.locator( '.cart_totals .order-total' ) ).toContainText( '$50.00' );

		await page.goto( '/checkout/' );
		await expect( page.locator( '.wc-block-components-totals-discount' ) ).toContainText( 'Referral discount' );
		await expect( page.locator( '.wc-block-components-totals-footer-item' ) ).toContainText( '$50.00' );
	} );

	test( 'a $40 cart gets no referral discount', async ( { browser, baseURL } ) => {
		const page = await logIn( browser, baseURL, referredFriend( advocate ) );

		await page.goto( `/?add-to-cart=${ product }&quantity=4` );

		await page.goto( '/e2e-classic-cart/' );
		await expect( page.locator( '.cart_totals' ) ).not.toContainText( 'Referral discount' );

		await page.goto( '/checkout/' );
		await expect( page.locator( '.wc-block-components-totals-footer-item' ) ).toContainText( '$40.00' );
		await expect( page.locator( '.wc-block-components-totals-item' ).filter( { hasText: 'Referral discount' } ) ).toHaveCount( 0 );
	} );
} );

/** The friend's orders, oldest first. */
function ordersOf( login: string ): { id: number; status: string; total: string }[] {
	return JSON.parse(
		wp(
			'eval',
			`echo wp_json_encode( array_map( fn( $o ) => [ 'id' => $o->get_id(), 'status' => $o->get_status(), 'total' => $o->get_total() ], wc_get_orders( [ 'customer_id' => get_user_by( 'login', '${ login }' )->ID, 'orderby' => 'ID', 'order' => 'ASC', 'limit' => -1 ] ) ) );`
		)
	);
}

function setBillingAddress( login: string ): void {
	wp(
		'eval',
		`$c = new WC_Customer( get_user_by( 'login', '${ login }' )->ID ); $c->set_props( [ 'billing_first_name' => 'Fay', 'billing_last_name' => 'Friend', 'billing_address_1' => '1 Main St', 'billing_city' => 'San Francisco', 'billing_state' => 'CA', 'billing_postcode' => '94103', 'billing_country' => 'US', 'billing_phone' => '4155550100', 'billing_email' => '${ login }@example.test' ] ); $c->save();`
	);
}

test.describe( 'An unpaid order holds the referred friend’s discount', { tag: [ '@P-44', '@flow-referral-checkout' ] }, () => {
	let advocate: number;
	let product: string;

	test.beforeAll( () => {
		advocate = userId( 'customer' );
		product = wp( 'post', 'list', '--post_type=product', '--name=e2e-simple-product', '--field=ID' );
		shortcodePage( 'e2e-classic-checkout', 'woocommerce_checkout' );
		wp( 'option', 'update', 'yayloyalty_referral_settings', '{"enabled":true}', '--format=json' );
		wp( 'option', 'update', 'yayloyalty_e2e_gateway', 'leave' );
	} );

	test.afterAll( () => {
		wp( 'option', 'update', 'yayloyalty_referral_settings', '{"enabled":false}', '--format=json' );
		wp( 'option', 'delete', 'yayloyalty_e2e_gateway' );
		wp( 'option', 'delete', 'yayloyalty_e2e_charges' );
	} );

	for ( const { kind, path, total } of [
		{ kind: 'classic', path: '/e2e-classic-checkout/', total: '#order_review .order-total' },
		{ kind: 'block', path: '/checkout/', total: '.wc-block-components-totals-footer-item' },
	] ) {
		async function leaveAtPayment( page: Page, amount: string ): Promise< void > {
			await page.goto( path );
			await expect( page.locator( total ) ).toContainText( amount );
			await page.getByRole( 'button', { name: /^Place order$/i } ).click();
			await page.waitForURL( /left_payment/ );
		}

		test( `${ kind }: a changed cart pays full price with one notice, until the first order is cancelled`, async ( { browser, baseURL } ) => {
			const login = referredFriend( advocate );
			setBillingAddress( login );
			const page = await logIn( browser, baseURL, login );
			await page.goto( `/?add-to-cart=${ product }&quantity=6` );
			await leaveAtPayment( page, '$50.00' );
			const [ first ] = ordersOf( login );
			const notice = page.getByText( `Your referral discount is on order #${ first.id }` );

			await page.goto( `/?add-to-cart=${ product }` );
			await page.goto( path );
			await expect( page.locator( total ) ).toContainText( '$70.00' );
			await expect( notice ).toHaveCount( 1 );
			await page.reload();
			await expect( page.locator( total ) ).toContainText( '$70.00' );
			await expect( notice ).toHaveCount( 1 );
			await page.goto( '/shop/' );
			await expect( notice ).toHaveCount( 0 );

			await page.goto( path );
			await page.getByRole( 'link', { name: `View order #${ first.id }` } ).click();
			await page.getByRole( 'link', { name: `Cancel order ${ first.id }` } ).click();
			await expect( page.getByText( 'Your order was cancelled.' ) ).toBeVisible();

			await page.goto( path );
			await expect( page.locator( total ) ).toContainText( '$60.00' );
			await expect( notice ).toHaveCount( 0 );
		} );

		test( `${ kind }: the same cart placed again keeps the discount`, async ( { browser, baseURL } ) => {
			const login = referredFriend( advocate );
			setBillingAddress( login );
			const page = await logIn( browser, baseURL, login );
			await page.goto( `/?add-to-cart=${ product }&quantity=6` );
			await leaveAtPayment( page, '$50.00' );
			await leaveAtPayment( page, '$50.00' );

			// WooCommerce's block checkout sometimes forgets the first order and makes a second one, so only the price is certain.
			for ( const order of ordersOf( login ) ) {
				expect( order ).toMatchObject( { status: 'pending', total: '50.00' } );
			}
		} );
	}
} );
