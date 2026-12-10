import { emptyCart, setBalance, userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

const WIDGETS = [ 'points-balance', 'ways-to-earn', 'ways-to-redeem', 'redeem-card' ];
const TITLES = [ 'Points balance', 'Ways to earn', 'Ways to redeem', 'Redeem card' ];

function createPage( title: string, content = '' ): number {
	return Number( wp( 'post', 'create', '--post_type=page', '--post_status=publish', `--post_title=${ title }`, `--post_content=${ content }`, '--porcelain' ) );
}

function elementorData( settings: Record< string, Record< string, string > > = {} ): string {
	const widgets = WIDGETS.map( ( widget, i ) => ( {
		id: `e2e000${ i }`,
		elType: 'widget',
		widgetType: `yayloyalty-${ widget }`,
		settings: settings[ widget ] ?? {},
		elements: [],
	} ) );

	return JSON.stringify( [ { id: 'e2ec0n1', elType: 'container', settings: {}, elements: widgets } ] );
}

/** Turns a page into an Elementor page holding the four widgets with these settings. */
function buildWithElementor( id: number, settings: Record< string, Record< string, string > > = {} ): void {
	wp( 'post', 'meta', 'update', String( id ), '_elementor_edit_mode', 'builder' );
	wp( 'post', 'meta', 'update', String( id ), '_elementor_template_type', 'wp-page' );
	wp( 'post', 'meta', 'update', String( id ), '_elementor_data', elementorData( settings ) );
}

test.describe( 'Elementor widgets', { tag: [ '@flow-page-builder-elementor', '@P-2' ] }, () => {
	let customer: number;
	let builderPage: number;
	let shortcodePage: number;

	test.beforeAll( () => {
		wp( 'plugin', 'activate', 'elementor' );
		// Activation sends the next admin page to Elementor's onboarding wizard instead of the editor.
		wp( 'option', 'update', 'elementor_onboarded', '1' );
		wp( 'transient', 'delete', 'elementor_activation_redirect' );
		customer = userId( 'customer' );
		setBalance( customer, 500 );
		emptyCart( customer );

		builderPage = createPage( 'E2E Elementor placements' );
		buildWithElementor( builderPage );

		shortcodePage = createPage( 'E2E Shortcode placements', '[yayloyalty_balance][yayloyalty_ways_to_earn][yayloyalty_ways_to_redeem][yayloyalty_redeem]' );
	} );

	test.afterAll( () => {
		wp( 'post', 'delete', String( builderPage ), String( shortcodePage ), '--force' );
		setBalance( customer, 0 );
		wp( 'plugin', 'deactivate', 'elementor' );
	} );

	test( 'a customer sees on the Elementor page exactly what the shortcodes print', async ( { customerPage: page } ) => {
		await page.goto( `/?page_id=${ shortcodePage }` );
		const expected = await page.locator( '.yayloyalty-placement' ).allInnerTexts();
		expect( expected.length ).toBeGreaterThan( 0 );

		await page.goto( `/?page_id=${ builderPage }` );
		const placements = page.locator( '.elementor-widget .yayloyalty-placement' );

		await expect( placements.first() ).toContainText( '500' );
		expect( await placements.allInnerTexts() ).toEqual( expected );
		await expect( page.locator( '.yayloyalty-account__state' ) ).toHaveCount( 0 );
	} );

	test( 'the editor lists the four widgets and previews each one', async ( { page } ) => {
		await page.goto( `/wp-admin/post.php?post=${ builderPage }&action=elementor` );

		const preview = page.frameLocator( '#elementor-preview-iframe' );

		// The admin is in the program, so the balance is real; an empty cart leaves the redeem card a placeholder.
		await expect( preview.locator( '.elementor-widget-yayloyalty-points-balance .yayloyalty-placement' ) ).toBeVisible( { timeout: 30_000 } );
		const redeemCard = preview.locator( '.elementor-widget-yayloyalty-redeem-card .yayloyalty-account__state' );
		await expect( redeemCard.getByRole( 'heading', { name: 'Redeem card' } ) ).toBeVisible();
		await expect( redeemCard ).toContainText( 'Shows when the cart has items.' );

		const search = page.locator( '#elementor-panel-elements-search-input' );
		await search.fill( 'loyalty' );

		const panel = page.locator( '#elementor-panel-elements' );
		for ( const title of TITLES ) {
			await expect( panel.getByText( title, { exact: true } ) ).toBeVisible();
		}
	} );

	test( 'a title and parts turned off print what the shortcodes print with the same options', { tag: '@P-19' }, async ( { customerPage: page } ) => {
		const product = wp( 'post', 'list', '--post_type=product', '--name=e2e-simple-product', '--field=ID' );
		const title = 'Our perks';
		const optionsPage = createPage( 'E2E Elementor options' );
		const optionsShortcodes = createPage(
			'E2E Shortcode options',
			`[yayloyalty_balance title="${ title }" show_image="no" show_button="no"][yayloyalty_ways_to_earn show_title="no"][yayloyalty_ways_to_redeem title="${ title }"][yayloyalty_redeem title="${ title }" show_balance="no"]`
		);

		// Elementor stores '' for a switch turned off.
		buildWithElementor( optionsPage, {
			'points-balance': { title, show_image: '', show_button: '' },
			'ways-to-earn': { show_title: '' },
			'ways-to-redeem': { title },
			'redeem-card': { title, show_balance: '' },
		} );

		try {
			await page.goto( `/?add-to-cart=${ product }` );

			await page.goto( `/?page_id=${ optionsShortcodes }` );
			const placements = page.locator( '.yayloyalty-placement, [data-yl-redeem]' );
			await expect( placements ).toHaveCount( 4 );
			const expected = await placements.allInnerTexts();

			await page.goto( `/?page_id=${ optionsPage }` );
			await expect( placements ).toHaveCount( 4 );
			expect( await placements.allInnerTexts() ).toEqual( expected );
			await expect( page.getByRole( 'heading', { name: title } ) ).toHaveCount( 3 );
			await expect( page.locator( '.yayloyalty-placement .yayloyalty-account__art, .elementor-widget .yayloyalty-redeem__pill' ) ).toHaveCount( 0 );
			await expect( page.getByRole( 'heading', { name: 'Ways to earn' } ) ).toHaveCount( 0 );
		} finally {
			wp( 'post', 'delete', String( optionsPage ), String( optionsShortcodes ), '--force' );
			emptyCart( customer );
		}
	} );
} );
