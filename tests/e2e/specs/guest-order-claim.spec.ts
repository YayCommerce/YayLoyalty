import { balanceOf, userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

const PASSWORD = 'e2e-Guest-buyer-42!';

/** A completed $10 guest order, and the address of its order-received page. */
function guestOrder( email: string ): { number: string; url: string } {
	return JSON.parse(
		wp(
			'eval',
			`$o = wc_create_order( [ "customer_id" => 0 ] ); $o->add_product( wc_get_product( get_page_by_path( "e2e-simple-product", OBJECT, "product" )->ID ) ); $o->set_billing_email( "${ email }" ); $o->calculate_totals(); $o->save(); $o->update_status( "completed" ); echo wp_json_encode( [ "number" => $o->get_order_number(), "url" => $o->get_checkout_order_received_url() ] );`
		)
	);
}

test.describe( 'Guest order claim link', { tag: [ '@P-24', '@flow-guest-order-claim' ] }, () => {
	test.beforeAll( () => {
		wp( 'option', 'update', 'woocommerce_enable_myaccount_registration', 'yes' );
		wp( 'option', 'update', 'woocommerce_registration_generate_password', 'no' );
	} );

	test( 'a guest registers from the order page and lands on My Points with the points', async ( { browser, baseURL } ) => {
		const email = `e2e-guest-${ Date.now() }@example.test`;
		const order = guestOrder( email );
		const page = await ( await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } ) ).newPage();

		await page.goto( order.url );
		const invite = page.locator( '.yayloyalty-thankyou-points--guest' );
		await expect( invite ).toContainText( 'Sign in or create an account with this email to earn 10 points for this order.' );
		await invite.getByRole( 'link', { name: 'Get my points' } ).click();

		await page.locator( '#reg_email' ).fill( email );
		// Typed, not filled: the strength meter appears on keyup and moves the button, so it must be there before the click.
		await page.locator( '#reg_password' ).pressSequentially( PASSWORD );
		await expect( page.locator( '.woocommerce-password-strength' ) ).toHaveText( /Strong/ );
		await page.locator( 'button[name="register"]' ).click();

		await expect( page.getByText( `Order #${ order.number } is now in your account. You earned 10 points.` ) ).toBeVisible();
		await expect( page ).toHaveURL( /my-points\/?$/ );
		// 100 for signing up, 10 for the order.
		expect( balanceOf( Number( wp( 'user', 'get', email, '--field=ID' ) ) ) ).toBe( 110 );

		await page.context().close();
	} );

	test( 'a customer with another email is refused and earns nothing', async ( { customerPage } ) => {
		const order = guestOrder( `e2e-other-${ Date.now() }@example.test` );
		const before = balanceOf( userId( 'customer' ) );
		const key = new URL( order.url ).searchParams.get( 'key' );
		const myPoints = wp( 'eval', 'echo wc_get_endpoint_url( "my-points", "", wc_get_page_permalink( "myaccount" ) );' );

		await customerPage.goto( `${ myPoints }?yayloyalty_claim=${ key }` );

		await expect( customerPage.getByText( 'This link is for an order placed with another email address.' ) ).toBeVisible();
		expect( balanceOf( userId( 'customer' ) ) ).toBe( before );
	} );
} );
