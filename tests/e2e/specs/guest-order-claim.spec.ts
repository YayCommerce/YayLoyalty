import type { Page } from '@playwright/test';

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

/** Sends the order's waiting confirmation email, as the queue does, and returns the link in it. */
function confirmationLink( order: string ): string {
	const body = wp(
		'eval',
		`add_filter( "pre_wp_mail", function ( $sent, $mail ) { echo $mail["message"]; return true; }, 10, 2 ); do_action( "yayloyalty_guest_order_confirm_email", ${ order } );`
	);
	const link = body.match( /href="([^"]*yayloyalty_confirm=[^"]*)"/ );

	return ( link?.[ 1 ] ?? '' ).replace( /&#038;|&amp;/g, '&' );
}

test.describe( 'Guest order claim form', { tag: [ '@P-25', '@flow-guest-order-claim-form' ] }, () => {
	test( 'the form adds nothing until the emailed link is opened, even signed out', async ( { browser, baseURL } ) => {
		const email = `e2e-claim-${ Date.now() }@example.test`;
		const notice = 'Check your email. If the order matches your account, the link we sent will add it and its points.';
		const id = Number( wp( 'user', 'create', email, email, '--role=customer', `--user_pass=${ PASSWORD }`, '--porcelain' ) );
		const order = guestOrder( email );
		const myPoints = wp( 'eval', 'echo wc_get_endpoint_url( "my-points", "", wc_get_page_permalink( "myaccount" ) );' );
		const before = balanceOf( id );
		const newPage = async () => ( await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } ) ).newPage();
		const signIn = async ( page: Page ) => {
			await page.locator( '#username' ).fill( email );
			await page.locator( '#password' ).fill( PASSWORD );
			await page.locator( 'button[name="login"]' ).click();
		};

		const page = await newPage();
		await page.goto( myPoints );
		await signIn( page );

		for ( const number of [ '99999999', order.number ] ) {
			await page.getByPlaceholder( 'Order number' ).fill( number );
			await page.getByRole( 'button', { name: 'Claim points' } ).click();
			await expect( page.getByText( notice ) ).toBeVisible();
			await page.goto( myPoints );
		}
		expect( balanceOf( id ) ).toBe( before );

		const fresh = await newPage();
		await fresh.goto( confirmationLink( order.number ) );
		expect( balanceOf( id ) ).toBe( before );
		await signIn( fresh );
		await expect( fresh.getByText( `Order #${ order.number } is now in your account. You earned 10 points.` ) ).toBeVisible();
		await expect( fresh ).toHaveURL( /my-points\/?$/ );
		expect( balanceOf( id ) ).toBe( before + 10 );

		await page.context().close();
		await fresh.context().close();
	} );
} );
