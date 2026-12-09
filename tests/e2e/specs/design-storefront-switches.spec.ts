import { balanceOf, emptyCart, setBalance, userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

/** Stores Design › Visibility switches as a save would; the rest stay at their defaults. */
function setSwitches( visibility: Record< string, unknown > ): void {
	wp( 'option', 'update', 'yayloyalty_design', JSON.stringify( { visibility } ), '--format=json' );
}

test.describe( 'Storefront display switches', { tag: [ '@P-18', '@flow-design-storefront-switches' ] }, () => {
	let customer: number;
	let product: string;
	let checkoutPage: string;
	let checkoutContent: string;

	test.beforeAll( () => {
		customer = userId( 'customer' );
		product = wp( 'post', 'list', '--post_type=product', '--name=e2e-simple-product', '--field=ID' );
		checkoutPage = wp( 'option', 'get', 'woocommerce_checkout_page_id' );
		checkoutContent = wp( 'post', 'get', checkoutPage, '--field=post_content' );
	} );

	test.beforeEach( () => {
		setBalance( customer, 500 );
		emptyCart( customer );
	} );

	test.afterEach( () => {
		wp( 'option', 'delete', 'yayloyalty_design' );
		wp( 'post', 'update', checkoutPage, `--post_content=${ checkoutContent }` );
	} );

	test.afterAll( () => {
		setBalance( customer, 0 );
	} );

	test( 'switches saved in the admin keep the launcher fields and hide the launcher, the checkout card and My Points', async ( {
		page,
		customerPage,
	} ) => {
		setSwitches( { hide_on_mobile: true } );
		await page.goto( '/wp-admin/admin.php?page=yayloyalty#/settings/design' );

		await page.getByRole( 'switch', { name: 'Show the rewards launcher' } ).click();
		await expect( page.getByRole( 'switch', { name: 'Hide on mobile' } ) ).toBeDisabled();
		await page.getByRole( 'switch', { name: 'Show the redeem card on the checkout page' } ).click();
		await page.getByRole( 'switch', { name: 'Show the My Points tab' } ).click();
		await expect( page.getByText( 'Customers lose their points history' ) ).toBeVisible();
		await expect( page.getByRole( 'switch', { name: 'Points history' } ) ).toBeDisabled();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Design saved.' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByRole( 'switch', { name: 'Show the rewards launcher' } ) ).not.toBeChecked();
		await expect( page.getByRole( 'switch', { name: 'Show the redeem card on the checkout page' } ) ).not.toBeChecked();
		await expect( page.getByRole( 'switch', { name: 'Show the redeem card on the cart page' } ) ).toBeChecked();
		await expect( page.getByRole( 'switch', { name: 'Show the My Points tab' } ) ).not.toBeChecked();
		await expect( page.getByRole( 'switch', { name: 'Hide on mobile' } ) ).toBeChecked();

		await customerPage.goto( '/shop/' );
		await expect( customerPage.locator( '.yayloyalty-launcher' ) ).toHaveCount( 0 );

		await customerPage.goto( `/?add-to-cart=${ product }` );
		await customerPage.goto( '/cart/' );
		await expect( customerPage.locator( '[data-yl-redeem]' ) ).toBeVisible();
		await customerPage.goto( '/checkout/' );
		await expect( customerPage.locator( '.wc-block-components-totals-footer-item' ) ).toContainText( '$10.00' );
		await expect( customerPage.locator( '[data-yl-redeem]' ) ).toHaveCount( 0 );

		const response = await customerPage.goto( '/my-account/my-points/' );
		expect( new URL( customerPage.url() ).pathname ).toBe( '/my-account/' );
		expect( response?.request().redirectedFrom() ).not.toBeNull();
		await expect( customerPage.getByRole( 'navigation' ).getByRole( 'link', { name: 'My Points' } ) ).toHaveCount( 0 );

		// The endpoint stays registered: turned back on, the tab opens with no permalink save.
		wp( 'option', 'delete', 'yayloyalty_design' );
		await customerPage.goto( '/my-account/my-points/' );
		await expect( customerPage ).toHaveURL( /my-points/ );
		await expect( customerPage.locator( '.yayloyalty-account__intro' ) ).toBeVisible();
		await customerPage.goto( '/shop/' );
		await expect( customerPage.locator( '.yayloyalty-launcher' ) ).toHaveCount( 1 );
	} );

	test( 'a Redeem card block on the checkout page applies points with the built-in card off and keeps the typed state', async ( {
		customerPage: page,
	} ) => {
		setSwitches( { show_redeem_checkout: false } );
		wp( 'post', 'update', checkoutPage, `--post_content=<!-- wp:yayloyalty/redeem-card /-->\n${ checkoutContent }` );

		await page.goto( `/?add-to-cart=${ product }` );
		await page.goto( '/checkout/' );
		const total = page.locator( '.wc-block-components-totals-footer-item' );
		const cards = page.locator( '[data-yl-redeem]' );
		await expect( total ).toContainText( '$10.00' );
		await expect( cards ).toHaveCount( 1 );

		await page.locator( '.wc-block-components-address-card__edit' ).first().click();
		const state = page.getByLabel( 'State', { exact: true } ).first();
		await state.selectOption( { label: 'Nevada' } );
		await cards.getByRole( 'checkbox', { name: /Points discount/ } ).check();
		await cards.getByRole( 'button', { name: 'Add rewards' } ).click();

		await expect( total ).toContainText( '$5.00' );
		await expect( state ).toHaveValue( 'NV' );

		await cards.getByRole( 'button', { name: 'Change' } ).click();
		await cards.getByRole( 'checkbox', { name: /Points discount/ } ).uncheck();
		await cards.getByRole( 'button', { name: /Update rewards|Remove/ } ).click();
		await expect( total ).toContainText( '$10.00' );

		await cards.getByRole( 'checkbox', { name: /Points discount/ } ).check();
		await cards.getByRole( 'button', { name: 'Add rewards' } ).click();
		await expect( total ).toContainText( '$5.00' );
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );
		expect( balanceOf( customer ) ).toBe( 0 );
	} );

	test( 'with both cards on, the placed card and the slot card both show and apply together', async ( { customerPage: page } ) => {
		wp( 'post', 'update', checkoutPage, `--post_content=<!-- wp:yayloyalty/redeem-card /-->\n${ checkoutContent }` );

		await page.goto( `/?add-to-cart=${ product }` );
		await page.goto( '/checkout/' );
		const cards = page.locator( '[data-yl-redeem]' );
		await expect( cards ).toHaveCount( 2 );

		await cards.first().getByRole( 'checkbox', { name: /Points discount/ } ).check();
		await cards.first().getByRole( 'button', { name: 'Add rewards' } ).click();

		await expect( page.locator( '.wc-block-components-totals-footer-item' ) ).toContainText( '$5.00' );
		await expect( page.locator( '[data-yl-redeem-blocks] [data-yl-redeem]' ) ).toHaveAttribute( 'data-applied', /.*/ );
	} );

	test( 'points applied on the cart stay with the checkout card off, and the coupon chip removes them', async ( {
		customerPage: page,
	} ) => {
		await page.goto( `/?add-to-cart=${ product }` );
		await page.goto( '/cart/' );
		const card = page.locator( '[data-yl-redeem]' );
		await card.getByRole( 'checkbox', { name: /Points discount/ } ).check();
		await card.getByRole( 'button', { name: 'Add rewards' } ).click();
		await expect( page.locator( '.wc-block-components-totals-footer-item' ) ).toContainText( '$5.00' );

		setSwitches( { show_redeem_cart: false, show_redeem_checkout: false } );
		await page.goto( '/checkout/' );
		const total = page.locator( '.wc-block-components-totals-footer-item' );
		await expect( page.locator( '[data-yl-redeem]' ) ).toHaveCount( 0 );
		await expect( total ).toContainText( '$5.00' );

		await page.getByRole( 'button', { name: /Remove coupon/ } ).click();
		await expect( total ).toContainText( '$10.00' );
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );
		expect( balanceOf( customer ) ).toBe( 500 );
	} );
} );
