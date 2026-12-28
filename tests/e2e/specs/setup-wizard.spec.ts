import type { Page } from '@playwright/test';

import { expect, test, wp } from '../fixtures/test';

/** Languages WordPress finds: an empty core file for Vietnamese, and the plugin's two names. */
const INSTALL_VIETNAMESE = `
require_once ABSPATH . WPINC . '/pomo/mo.php';
wp_mkdir_p( WP_LANG_DIR . '/plugins' );
$core = new MO();
$core->set_header( 'Language', 'vi' );
$core->export_to_file( WP_LANG_DIR . '/vi.mo' );
$names = new MO();
foreach ( [ 'point' => 'điểm', 'points' => 'điểm thưởng' ] as $name => $translation ) {
	$names->add_entry( [ 'singular' => $name, 'translations' => [ $translation ] ] );
}
$names->export_to_file( WP_LANG_DIR . '/plugins/yayloyalty-vi.mo' );
`;

/** A separate command: WordPress refuses a site language it had not found when the command started. */
const USE_VIETNAMESE = `
update_option( 'WPLANG', 'vi' );
update_user_meta( get_user_by( 'login', 'admin' )->ID, 'locale', 'en_US' );
delete_option( 'yayloyalty_settings' );
delete_option( 'yayloyalty_setup_completed' );
`;

const REMOVE_VIETNAMESE = `
delete_option( 'yayloyalty_settings' );
delete_option( 'yayloyalty_design' );
update_option( 'yayloyalty_setup_completed', 1 );
update_option( 'WPLANG', '' );
delete_user_meta( get_user_by( 'login', 'admin' )->ID, 'locale' );
wp_delete_file( WP_LANG_DIR . '/vi.mo' );
wp_delete_file( WP_LANG_DIR . '/plugins/yayloyalty-vi.mo' );
`;

const storedSettings = () => JSON.parse( wp( 'option', 'get', 'yayloyalty_settings', '--format=json' ) );

/** Opens the wizard on its first step and returns it. */
async function openWizard( page: Page ) {
	await page.goto( '/wp-admin/admin.php?page=yayloyalty' );
	const wizard = page.getByRole( 'dialog', { name: 'YayLoyalty setup' } );
	await expect( wizard.getByText( 'What should we call your points?' ) ).toBeVisible();

	return wizard;
}

/** Takes every other suggestion, checks the names on the last step and turns the program on. */
async function finishWizard( page: Page, names: string ) {
	const wizard = page.getByRole( 'dialog', { name: 'YayLoyalty setup' } );
	for ( let step = 1; step < 5; step++ ) {
		await wizard.getByRole( 'button', { name: 'Continue' } ).click();
	}
	await expect( wizard.getByText( names, { exact: true } ) ).toBeVisible();
	await wizard.getByRole( 'button', { name: 'Turn on my program' } ).click();
	await expect( wizard ).toBeHidden();
}

// The wizard's suggested values are the ones the installer seeds, so finishing it leaves the built-in campaigns and reward as they were.
test.describe( 'Setup wizard on a Vietnamese site with an English admin', { tag: [ '@flow-setup-wizard', '@P-54' ] }, () => {
	test.beforeEach( () => {
		wp( 'eval', INSTALL_VIETNAMESE );
		wp( 'eval', USE_VIETNAMESE );
		expect( wp( 'option', 'get', 'WPLANG' ) ).toBe( 'vi' );
	} );

	test.afterEach( () => {
		wp( 'eval', REMOVE_VIETNAMESE );
	} );

	test( 'untouched names are not stored and follow the site language', async ( { page, customerPage } ) => {
		const wizard = await openWizard( page );
		await expect( wizard.getByLabel( 'One of them' ) ).toHaveValue( 'điểm' );
		await expect( wizard.getByLabel( 'More than one' ) ).toHaveValue( 'điểm thưởng' );
		await finishWizard( page, 'điểm · điểm thưởng' );

		const stored = storedSettings();
		expect( stored ).toMatchObject( { enabled: true } );
		expect( stored ).not.toHaveProperty( 'points_label_singular' );
		expect( stored ).not.toHaveProperty( 'points_label_plural' );

		await page.goto( '/wp-admin/admin.php?page=yayloyalty#/settings/general' );
		await page.reload();
		await expect( page.getByText( 'Points naming', { exact: true } ) ).toBeVisible();
		await expect( page.getByLabel( 'Singular' ) ).toHaveValue( 'điểm' );
		await expect( page.getByLabel( 'Plural' ) ).toHaveValue( 'điểm thưởng' );

		await customerPage.goto( '/my-account/my-points/' );
		await expect( customerPage.getByRole( 'heading', { name: 'Your điểm thưởng', exact: true } ) ).toBeVisible();
	} );

	test( 'typed names are stored and shown on the storefront', async ( { page, customerPage } ) => {
		const wizard = await openWizard( page );
		await wizard.getByLabel( 'One of them' ).fill( 'Star' );
		await wizard.getByLabel( 'More than one' ).fill( 'Stars' );
		await finishWizard( page, 'Star · Stars' );

		expect( storedSettings() ).toMatchObject( { points_label_singular: 'Star', points_label_plural: 'Stars' } );

		await customerPage.goto( '/my-account/my-points/' );
		await expect( customerPage.getByRole( 'heading', { name: 'Your Stars', exact: true } ) ).toBeVisible();
	} );
} );
