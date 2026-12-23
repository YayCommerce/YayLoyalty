import { type Page } from '@playwright/test';

import { expect, test, wp } from '../fixtures/test';

const EARNED = 'yayloyalty_points_earned';
const BIRTHDAY = 'yayloyalty_birthday_points';

const storedLayouts = ( email: string ) =>
	wp( 'post', 'list', '--post_type=yaymail_template', '--meta_key=_yaymail_template', `--meta_value=${ email }`, '--format=ids' ).split( /\s+/ ).filter( Boolean );

/** Forgets the layouts YayMail stored, as on a store that never opened these emails. */
function forgetLayouts(): void {
	const ids = [ ...storedLayouts( EARNED ), ...storedLayouts( BIRTHDAY ) ];

	if ( ids.length ) {
		wp( 'post', 'delete', ...ids, '--force' );
	}
}

const elementsOf = ( id: string ) => wp( 'post', 'meta', 'get', id, '_yaymail_elements', '--format=json' );

async function openEditor( page: Page, email: string ): Promise< void > {
	await page.goto( 'about:blank' );
	await page.goto( `/wp-admin/admin.php?page=yaymail-settings#/customizer/?template=${ email }` );
}

/** The HTML the store sends the customer for a 50-point sign-up award. */
function earnedEmail(): string {
	return wp(
		'eval',
		`foreach ( WC()->mailer()->get_emails() as $e ) { if ( '${ EARNED }' === $e->id ) { break; } }` +
			"$entry = new YayLoyalty\\Models\\LedgerEntry( null, get_user_by( 'login', 'customer' )->ID, 50, 224, 'earn', 'signup' );" +
			"$prepare = new ReflectionMethod( $e, 'prepare' ); $prepare->setAccessible( true ); $prepare->invoke( $e, $entry );" +
			"$e->email_type = 'html'; echo $e->get_content();"
	);
}

test.describe( 'Ready email designs in YayMail', { tag: [ '@flow-yaymail-designs', '@P-29' ] }, () => {
	const products: string[] = [];

	test.beforeAll( () => {
		wp( 'plugin', 'activate', 'yaymail' );
		for ( let i = 1; i <= 4; i++ ) {
			products.push( wp( 'eval', `$p = new WC_Product_Simple(); $p->set_name( 'E2E pick ${ i }' ); $p->set_regular_price( '20' ); echo $p->save();` ) );
		}
	} );

	test.beforeEach( () => forgetLayouts() );

	test.afterAll( () => {
		forgetLayouts();
		wp( 'post', 'delete', ...products, '--force' );
		wp( 'plugin', 'deactivate', 'yaymail' );
	} );

	test( 'fresh emails open with their first design and the library lists two for each', async ( { page } ) => {
		for ( const [ email, text, designs ] of [
			[ EARNED, 'Explore rewards', [ 'Transactional', 'Points Summary' ] ],
			[ BIRTHDAY, 'Happy birthday!', [ 'Printed Card', 'Lavender Card' ] ],
		] as const ) {
			await openEditor( page, email );
			await expect( page.getByText( text ).first() ).toBeVisible( { timeout: 30_000 } );

			await page.locator( 'button:visible', { hasText: 'Templates' } ).first().click();
			const library = page.getByRole( 'dialog' );
			for ( const design of designs ) {
				await expect( library.getByText( design, { exact: true } ) ).toBeVisible();
			}
		}
	} );

	test( 'a picked and saved Points Summary shows its next reward in the editor and the email, and no products in the free YayMail', async ( { page } ) => {
		await openEditor( page, EARNED );
		await expect( page.getByText( 'Explore rewards' ).first() ).toBeVisible( { timeout: 30_000 } );

		await page.locator( 'button:visible', { hasText: 'Templates' } ).first().click();
		const dialog = page.getByRole( 'dialog' );
		await dialog.getByText( 'Points Summary', { exact: true } ).click();
		await dialog.getByRole( 'button', { name: 'Next' } ).click();

		// YayMail asks how to carry over the elements both designs have before it shows the last step.
		const apply = page.getByRole( 'button', { name: 'Apply Template' } );
		await expect( page.getByText( 'Map Your Content' ).or( apply ).first() ).toBeVisible();
		if ( ! ( await apply.isVisible() ) ) {
			await dialog.getByRole( 'button', { name: 'Next' } ).click();
		}
		await apply.click();
		await expect( dialog ).toBeHidden();

		await expect( page.getByText( '50 more points to your next reward' ).first() ).toBeVisible();
		const bar = page.getByText( '50 more points to your next reward' ).first().locator( 'xpath=ancestor::table[1]/preceding-sibling::table[1]//td[1]' );
		await expect( bar ).toHaveCSS( 'background-color', 'rgb(93, 25, 224)' );
		await expect( page.getByText( /E2E pick|Shop all rewards/ ) ).toHaveCount( 0 );
		// YayMail recolors every link when a design is applied; the footer's must stay light on dark.
		await expect( page.getByText( 'Unsubscribe', { exact: true } ).first() ).toHaveCSS( 'color', 'rgb(248, 246, 255)' );

		const saved = page.waitForResponse( ( r ) => r.request().method() !== 'GET' && decodeURIComponent( r.url() ).includes( '/yaymail/v1/templates' ) && r.ok() );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await saved;
		wp( 'post', 'meta', 'update', storedLayouts( EARNED )[ 0 ], '_yaymail_status', 'active' );

		// The label follows the setting after the design is stored.
		wp( 'eval', "YayLoyalty\\Helpers\\SettingsHelper::update_settings( [ 'points_label_plural' => 'Coins' ] );" );
		const renamed = earnedEmail();
		wp( 'eval', "YayLoyalty\\Helpers\\SettingsHelper::update_settings( [ 'points_label_plural' => 'points' ] );" );
		expect( renamed ).toContain( 'Coins in your account' );
		expect( renamed ).not.toContain( 'points in your account' );

		const html = earnedEmail();
		for ( const text of [ '76 more points to your next reward', '224 / 300', '+50 earned', 'Hi Jane,' ] ) {
			expect( html ).toContain( text );
		}
		for ( const text of [ '[yaymail_', 'Treat yourself with your', 'E2E pick', 'Shop all rewards' ] ) {
			expect( html ).not.toContain( text );
		}
	} );

	test( 'a layout stored before the update stays, and Reset gives the new default', async ( { page } ) => {
		await openEditor( page, EARNED );
		await expect( page.getByText( 'Explore rewards' ).first() ).toBeVisible( { timeout: 30_000 } );
		const [ id ] = storedLayouts( EARNED );
		wp(
			'eval',
			`update_post_meta( ${ id }, '_yaymail_elements', [ YayMail\\Elements\\Text::get_object_data( [ 'rich_text' => '<p>Our own old layout</p>' ] ) ] );`
		);
		const before = elementsOf( id );

		await openEditor( page, EARNED );
		await expect( page.getByText( 'Our own old layout' ).first() ).toBeVisible( { timeout: 30_000 } );
		expect( elementsOf( id ) ).toBe( before );

		await page.locator( 'button:visible', { has: page.locator( 'svg[viewBox="0 0 3 12"]' ) } ).click();
		await page.getByText( 'Reset', { exact: true } ).click();
		await page.getByRole( 'dialog' ).getByRole( 'button', { name: /reset|ok|yes/i } ).last().click();

		await expect( page.getByText( 'Explore rewards' ).first() ).toBeVisible( { timeout: 20_000 } );
		await expect( page.getByText( 'Our own old layout' ) ).toHaveCount( 0 );
	} );
} );
