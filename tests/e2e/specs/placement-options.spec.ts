import type { Locator, Page } from '@playwright/test';

import { emptyCart, setBalance, userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

const CARDS = [ 'Card one', 'Card two' ];

test.describe( 'Placed redeem cards', { tag: [ '@P-19', '@flow-placed-redeem-cards' ] }, () => {
	let customer: number;
	let product: string;
	let classicPage: string;
	let checkoutPage: string;
	let checkoutContent: string;

	test.beforeAll( () => {
		customer = userId( 'customer' );
		product = wp( 'post', 'list', '--post_type=product', '--name=e2e-simple-product', '--field=ID' );
		checkoutPage = wp( 'option', 'get', 'woocommerce_checkout_page_id' );
		checkoutContent = wp( 'post', 'get', checkoutPage, '--field=post_content' );
		classicPage = wp(
			'post',
			'create',
			'--post_type=page',
			'--post_status=publish',
			'--post_title=E2E placed cards',
			`--post_content=[yayloyalty_redeem title="${ CARDS[ 0 ] }"][woocommerce_cart][yayloyalty_redeem title="${ CARDS[ 1 ] }" show_balance="no"]`,
			'--porcelain'
		);
		wp(
			'post',
			'update',
			checkoutPage,
			`--post_content=<!-- wp:yayloyalty/redeem-card {"title":"${ CARDS[ 0 ] }"} /-->\n<!-- wp:yayloyalty/redeem-card {"title":"${ CARDS[ 1 ] }","show_balance":false} /-->\n${ checkoutContent }`
		);
	} );

	test.beforeEach( async ( { customerPage: page } ) => {
		setBalance( customer, 100 );
		emptyCart( customer );
		await page.goto( `/?add-to-cart=${ product }` );
	} );

	test.afterAll( () => {
		wp( 'post', 'update', checkoutPage, `--post_content=${ checkoutContent }` );
		wp( 'post', 'delete', classicPage, '--force' );
		emptyCart( customer );
		setBalance( customer, 0 );
	} );

	function placedCards( page: Page ): Locator {
		return page.locator( '[data-yl-redeem-placed] [data-yl-redeem]' );
	}

	async function apply( card: Locator ): Promise< void > {
		await card.getByRole( 'checkbox', { name: /Points discount/ } ).check();
		await card.getByRole( 'button', { name: 'Add rewards' } ).click();
	}

	/** Both placed cards show 100 points applied (or none), each still with its own options. */
	async function expectBoth( page: Page, isApplied: boolean ): Promise< void > {
		const placed = placedCards( page );
		await expect( placed ).toHaveCount( 2 );

		for ( const [ i, title ] of CARDS.entries() ) {
			const card = placed.nth( i );
			await expect( card.locator( '.yayloyalty-redeem__title' ) ).toHaveText( title );
			await expect( card.locator( '.yayloyalty-redeem__pill' ) ).toHaveCount( i === 0 ? 1 : 0 );
			await ( isApplied ? expect( card ) : expect( card ).not ).toHaveAttribute( 'data-applied', /.*/ );
			await expect( card.locator( '[data-yl-summary]' ) ).toHaveCount( isApplied ? 1 : 0 );
		}
	}

	for ( const acting of [ 0, 1 ] ) {
		test( `classic cart: points applied in ${ CARDS[ acting ] } show in both, and removing the coupon resets both`, async ( { customerPage: page } ) => {
			await page.goto( `/?page_id=${ classicPage }` );
			await expectBoth( page, false );
			await apply( placedCards( page ).nth( acting ) );

			await expect( page.locator( '.cart_totals tr.cart-discount' ) ).toHaveCount( 1 );
			await expect( page.locator( '.cart_totals .order-total' ) ).toContainText( '$9.00' );
			await expectBoth( page, true );

			await page.locator( '.cart_totals .woocommerce-remove-coupon' ).click();
			await expect( page.locator( '.cart_totals .order-total' ) ).toContainText( '$10.00' );
			await expectBoth( page, false );
		} );

		test( `block checkout: points applied in ${ CARDS[ acting ] } show in both, and removing the coupon resets both`, async ( { customerPage: page } ) => {
			await page.goto( '/checkout/' );
			const total = page.locator( '.wc-block-components-totals-footer-item' );
			await expect( total ).toContainText( '$10.00' );
			await apply( placedCards( page ).nth( acting ) );

			await expect( total ).toContainText( '$9.00' );
			await expect( page.locator( '.wc-block-components-totals-discount__coupon-list-item' ) ).toHaveCount( 1 );
			await expectBoth( page, true );

			await page.locator( '.wc-block-components-totals-discount__coupon-list-item button' ).click();
			await expect( total ).toContainText( '$10.00' );
			await expectBoth( page, false );
		} );
	}

	/** BL-56: the card was missing until the next page load. */
	test.describe( 'on a page opened with an empty cart', { tag: '@P-21' }, () => {
		const SHOPS = {
			'the classic shop button': '[products ids="{id}"]',
			'the product block button':
				'<!-- wp:woocommerce/single-product {"productId":{id}} --><div class="wp-block-woocommerce-single-product"><!-- wp:woocommerce/product-button {"isDescendentOfSingleProductBlock":true} /--></div><!-- /wp:woocommerce/single-product -->',
		};

		for ( const [ name, shop ] of Object.entries( SHOPS ) ) {
			test( `${ name } brings the card in without a reload`, async ( { customerPage: page } ) => {
				const id = wp(
					'post',
					'create',
					'--post_type=page',
					'--post_status=publish',
					'--post_title=E2E empty cart card',
					`--post_content=<!-- wp:yayloyalty/redeem-card /-->\n${ shop.replace( '{id}', product ) }`,
					'--porcelain'
				);

				try {
					emptyCart( customer );
					await page.goto( `/?page_id=${ id }` );
					let loads = 1;
					page.on( 'load', () => loads++ );
					await expect( page.locator( '[data-yl-redeem-placed]' ) ).toHaveCount( 1 );
					await expect( page.locator( '.wp-block-yayloyalty-redeem-card' ) ).toBeHidden();

					await page.locator( '.add_to_cart_button' ).first().click();

					await expect( placedCards( page ) ).toBeVisible();
					expect( loads ).toBe( 1 );
				} finally {
					wp( 'post', 'delete', id, '--force' );
				}
			} );
		}
	} );

	test( 'block checkout: points applied in the built-in card show in the placed ones', async ( { customerPage: page } ) => {
		await page.goto( '/checkout/' );
		await apply( page.locator( '[data-yl-redeem-blocks] [data-yl-redeem]' ) );

		await expect( page.locator( '.wc-block-components-totals-footer-item' ) ).toContainText( '$9.00' );
		await expectBoth( page, true );
	} );
} );
