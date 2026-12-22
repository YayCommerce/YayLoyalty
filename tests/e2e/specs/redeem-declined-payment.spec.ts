import type { Page } from '@playwright/test';

import { balanceOf, emptyCart, setBalance, shortcodePage, userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

const REMOVED = 'You no longer have enough points for this discount, so it was removed. Check the new total.';

/** What the test gateway (mu-plugins/yayloyalty-e2e-gateway.php) answers from now on. */
function gateway( answer: 'decline' | 'approve' ): void {
	wp( 'option', 'update', 'yayloyalty_e2e_gateway', answer );
}

/** The amounts the gateway was asked to charge, oldest first. */
function charges(): string[] {
	return JSON.parse( wp( 'option', 'get', 'yayloyalty_e2e_charges', '--format=json' ) );
}

test.describe( 'A declined payment keeps the points discount for the retry', { tag: [ '@P-26', '@flow-redeem-declined-payment' ] }, () => {
	let customer: number;
	let product: string;

	test.beforeAll( () => {
		customer = userId( 'customer' );
		product = wp( 'post', 'list', '--post_type=product', '--name=e2e-simple-product', '--field=ID' );
		shortcodePage( 'e2e-classic-cart', 'woocommerce_cart' );
		shortcodePage( 'e2e-classic-checkout', 'woocommerce_checkout' );
	} );

	test.beforeEach( () => {
		setBalance( customer, 500 );
		emptyCart( customer );
		wp( 'option', 'update', 'yayloyalty_e2e_charges', '[]', '--format=json' );
		gateway( 'decline' );
	} );

	test.afterAll( () => {
		wp( 'option', 'delete', 'yayloyalty_e2e_gateway' );
		wp( 'option', 'delete', 'yayloyalty_e2e_charges' );
		setBalance( customer, 0 );
	} );

	/** A $10 cart with 500 points taking $5 off, on the cart page at `path`. */
	async function spendPoints( page: Page, path: string, total: string ): Promise< void > {
		await page.goto( `/?add-to-cart=${ product }` );
		await page.goto( path );
		const card = page.locator( '[data-yl-redeem]' );
		await expect( page.locator( total ) ).toContainText( '$10.00' );
		await card.getByRole( 'checkbox', { name: /Points discount/ } ).check();
		await card.getByRole( 'button', { name: 'Add rewards' } ).click();
		await expect( page.locator( total ) ).toContainText( '$5.00' );
	}

	test( 'classic checkout: two declines and a payment', async ( { customerPage: page } ) => {
		await spendPoints( page, '/e2e-classic-cart/', '.cart_totals .order-total' );
		await page.goto( '/e2e-classic-checkout/' );
		const total = page.locator( '#order_review .order-total' );
		const place = page.getByRole( 'button', { name: 'Place order' } );

		for ( const attempt of [ 1, 2 ] ) {
			await expect( total ).toContainText( '$5.00' );
			await place.click();
			await expect( page.getByText( 'Your card was declined.' ) ).toBeVisible();
			await expect.poll( () => charges().length ).toBe( attempt );
			expect( balanceOf( customer ) ).toBe( 500 );
			await page.reload();
		}

		gateway( 'approve' );
		await expect( total ).toContainText( '$5.00' );
		await place.click();
		await expect( page ).toHaveURL( /order-received/ );

		expect( charges() ).toEqual( [ '5.00', '5.00', '5.00' ] );
		expect( balanceOf( customer ) ).toBe( 0 );
	} );

	test( 'block checkout: two declines and a payment', async ( { customerPage: page } ) => {
		await spendPoints( page, '/cart/', '.wc-block-components-totals-footer-item' );
		await page.goto( '/checkout/' );
		const total = page.locator( '.wc-block-components-totals-footer-item' );
		const place = page.getByRole( 'button', { name: 'Place Order' } );

		for ( const attempt of [ 1, 2 ] ) {
			await expect( total ).toContainText( '$5.00' );
			await place.click();
			await expect.poll( () => charges().length ).toBe( attempt );
			await expect( page.locator( '.wc-block-components-notice-banner.is-error' ).first() ).toBeVisible();
			await expect( total ).toContainText( '$5.00' );
			expect( balanceOf( customer ) ).toBe( 500 );
		}

		gateway( 'approve' );
		await place.click();
		await expect( page ).toHaveURL( /order-received/ );

		expect( charges() ).toEqual( [ '5.00', '5.00', '5.00' ] );
		expect( balanceOf( customer ) ).toBe( 0 );
	} );

	test( 'block checkout: a retry with too few points shows the new total before any charge', async ( { customerPage: page } ) => {
		await spendPoints( page, '/cart/', '.wc-block-components-totals-footer-item' );
		await page.goto( '/checkout/' );
		const total = page.locator( '.wc-block-components-totals-footer-item' );
		const place = page.getByRole( 'button', { name: 'Place Order' } );
		await expect( total ).toContainText( '$5.00' );
		await place.click();
		await expect.poll( () => charges().length ).toBe( 1 );
		await expect( place ).toBeEnabled();

		setBalance( customer, 200 );
		gateway( 'approve' );
		await place.click();

		await expect( page.getByText( REMOVED ).first() ).toBeVisible();
		await expect( total ).toContainText( '$10.00' );
		expect( charges() ).toEqual( [ '5.00' ] );

		await place.click();
		await expect( page ).toHaveURL( /order-received/ );
		expect( charges() ).toEqual( [ '5.00', '10.00' ] );
		expect( balanceOf( customer ) ).toBe( 200 );
	} );

	test( 'My Account: paying a failed order with too few points shows the message and the higher total', async ( { customerPage: page } ) => {
		await spendPoints( page, '/e2e-classic-cart/', '.cart_totals .order-total' );
		await page.goto( '/e2e-classic-checkout/' );
		await page.getByRole( 'button', { name: 'Place order' } ).click();
		await expect( page.getByText( 'Your card was declined.' ) ).toBeVisible();
		setBalance( customer, 200 );
		gateway( 'approve' );

		await page.goto( '/my-account/orders/' );
		await page.getByRole( 'link', { name: /^Pay/ } ).first().click();
		await expect( page.locator( '#order_review tfoot' ) ).toContainText( '$5.00' );
		await page.getByRole( 'button', { name: 'Pay for order' } ).click();

		await expect( page.getByText( REMOVED ) ).toBeVisible();
		await expect( page.locator( '#order_review tfoot tr' ).filter( { hasText: 'Total:' } ).last() ).toContainText( '$10.00' );
		expect( charges() ).toEqual( [ '5.00' ] );
		expect( balanceOf( customer ) ).toBe( 200 );
	} );
} );
