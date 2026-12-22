import { userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

test.describe( 'Placed referral link and tier progress', { tag: [ '@P-28', '@flow-placed-referral-tier' ] }, () => {
	let pageId: string;
	let pageUrl: string;
	let settings: string;
	let tier: string;

	test.beforeAll( () => {
		const customer = userId( 'customer' );
		settings = wp( 'option', 'get', 'yayloyalty_settings', '--format=json' );
		wp( 'option', 'update', 'yayloyalty_referral_settings', '{"enabled":true}', '--format=json' );
		wp( 'eval', '\\YayLoyalty\\Helpers\\SettingsHelper::update_settings( [ "tiers_enabled" => true ] );' );
		tier = wp(
			'eval',
			`$c = new \\YayLoyalty\\Repositories\\CustomerRepository(); $t = ( new \\YayLoyalty\\Repositories\\TierRepository() )->live()[1]; $c->ensure_row( ${ customer } ); $c->set_tier_state( ${ customer }, [ "tier_id" => $t->get_id() ] ); echo $t->get_name();`
		);
		pageId = wp(
			'post',
			'create',
			'--post_type=page',
			'--post_status=publish',
			'--post_title=E2E placed link and tier',
			'--post_content=[yayloyalty_referral_link title="First link"]<!-- wp:yayloyalty/referral-link {"title":"Second link"} /--><!-- wp:yayloyalty/tier-progress /-->',
			'--porcelain'
		);
		pageUrl = wp( 'post', 'get', pageId, '--field=url' );
	} );

	test.afterAll( () => {
		wp( 'post', 'delete', pageId, '--force' );
		wp( 'eval', `( new \\YayLoyalty\\Repositories\\CustomerRepository() )->set_tier_state( ${ userId( 'customer' ) }, [ "tier_id" => null ] );` );
		wp( 'option', 'update', 'yayloyalty_settings', settings, '--format=json' );
		wp( 'option', 'update', 'yayloyalty_referral_settings', '{"enabled":false}', '--format=json' );
	} );

	test( 'each Copy link copies the link and says Copied on its own', async ( { customerPage: page } ) => {
		await page.context().grantPermissions( [ 'clipboard-read', 'clipboard-write' ] );
		await page.goto( pageUrl );

		await expect( page.getByRole( 'heading', { name: 'First link' } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Second link' } ) ).toBeVisible();
		await expect( page.getByText( `${ tier } tier` ).first() ).toBeVisible();

		const second = page.locator( '[data-yl-referral-link]' ).nth( 1 );
		await second.getByRole( 'button' ).click();

		await expect( second.getByRole( 'button' ) ).toHaveText( 'Copied' );
		await expect( page.locator( '[data-yl-referral-link]' ).first().getByRole( 'button' ) ).toHaveText( 'Copy link' );
		expect( await page.evaluate( () => navigator.clipboard.readText() ) ).toMatch( /\?yl_ref=[A-Z2-9]{8}$/ );
	} );

	test( 'at 375px nothing scrolls sideways', async ( { customerPage: page } ) => {
		await page.setViewportSize( { width: 375, height: 800 } );
		await page.goto( pageUrl );

		await expect( page.getByRole( 'button', { name: 'Copy link' } ).first() ).toBeVisible();
		expect( await page.evaluate( () => document.documentElement.scrollWidth <= document.documentElement.clientWidth ) ).toBe( true );
	} );
} );
