import { type Page } from '@playwright/test';

import { setBalance, userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

/**
 * A held referral from the `customer` user: a fresh friend with a completed $60 first order, held for 5 days.
 *
 * @return The friend's email.
 */
function heldReferral( advocate: number ): string {
	const login = `e2e-held-${ Date.now() }-${ Math.floor( Math.random() * 1000 ) }`;
	const friend = wp( 'user', 'create', login, `${ login }@example.test`, '--role=customer', '--porcelain' );

	wp(
		'eval',
		`$r = new YayLoyalty\\Pro\\Repositories\\ReferralRepository();
		$id = $r->insert_pending( ${ advocate }, ${ friend }, 'E2EREF', [ 'advocate_points' => 1000 ], gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) );
		$o = wc_create_order( [ 'customer_id' => ${ friend } ] ); $o->set_total( '60' ); $o->set_status( 'completed' ); $o->save();
		$r->hold( $id, $o->get_id(), gmdate( 'Y-m-d H:i:s', time() + 5 * DAY_IN_SECONDS ) );`
	);

	return `${ login }@example.test`;
}

/** The Approvals row of the friend whose masked email starts with `e`. */
function rowOf( page: Page, email: string ) {
	return page.getByRole( 'row' ).filter( { hasText: `${ email[ 0 ] }•••@example.test` } );
}

test.describe( 'Referral approvals', { tag: [ '@P-5', '@flow-referral-approvals' ] }, () => {
	let advocate: number;
	let advocateName: string;

	test.beforeAll( () => {
		advocate = userId( 'customer' );
		advocateName = wp( 'user', 'get', String( advocate ), '--field=display_name' );
		wp( 'eval', "global $wpdb; $wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'yayloyalty_referrals' );" );
	} );

	test( 'approve pays the advocate and the referral shows Rewarded', async ( { page } ) => {
		heldReferral( advocate );
		await page.goto( '/wp-admin/admin.php?page=yayloyalty#/referral/approvals' );

		const row = page.getByRole( 'row' ).filter( { hasText: 'Hold ending' } ).first();
		await row.getByRole( 'button', { name: 'Approve' } ).click();

		await expect( page.getByText( `Paid 1,000 points to ${ advocateName }` ) ).toBeVisible();
		await expect( page.getByText( 'Nothing waiting. Held referrals appear here until their hold ends.' ) ).toBeVisible();

		await page.getByRole( 'link', { name: 'Referrals', exact: true } ).click();
		await expect( page.getByRole( 'row' ).filter( { hasText: 'Rewarded' } ) ).toHaveCount( 1 );
	} );

	test( 'reject with a reason shows Rejected with that reason and pays nothing', async ( { page } ) => {
		const email = heldReferral( advocate );
		const ledgerRows = () => wp( 'eval', "global $wpdb; echo $wpdb->get_var( \"SELECT COUNT(*) FROM {$wpdb->prefix}yayloyalty_ledger WHERE source = 'referral'\" );" );
		const before = ledgerRows();
		await page.goto( '/wp-admin/admin.php?page=yayloyalty#/referral/approvals' );

		await rowOf( page, email ).getByRole( 'button', { name: 'Reject' } ).click();
		await page.getByRole( 'combobox', { name: 'Reason' } ).click();
		await page.getByRole( 'option', { name: 'Not a genuine referral' } ).click();
		await page.getByRole( 'dialog' ).getByRole( 'button', { name: 'Reject' } ).click();

		await expect( page.getByText( 'Referral rejected' ) ).toBeVisible();

		await page.getByRole( 'link', { name: 'Referrals', exact: true } ).click();
		await expect( page.getByRole( 'row' ).filter( { hasText: 'Not a genuine referral' } ) ).toHaveCount( 1 );
		expect( ledgerRows() ).toBe( before );
	} );

	test( 'the advocate drawer lists their referrals and their link', async ( { page } ) => {
		await page.goto( `/wp-admin/admin.php?page=yayloyalty#/referral/referrals/${ advocate }` );

		await page.getByRole( 'tab', { name: /Referrals/ } ).click();

		await expect( page.getByRole( 'textbox', { name: 'Referral link' } ) ).toHaveValue( /\?yl_ref=[A-Z2-9]{8}$/ );
		await expect( page.getByText( 'Revenue referred' ) ).toBeVisible();
	} );

	test( 'approving two advocates updates the screens already seen, without a reload', { tag: '@P-52' }, async ( { page } ) => {
		const settings = wp( 'option', 'get', 'yayloyalty_settings', '--format=json' );
		wp( 'eval', '\\YayLoyalty\\Helpers\\SettingsHelper::update_settings( [ "tiers_enabled" => true ] );' );
		const names = [ 'Ada', 'Bea' ].map( ( name ) => `${ name } ${ Date.now() }` );
		const advocates = names.map( ( name ) => {
			const login = name.replace( ' ', '-' ).toLowerCase();
			return Number( wp( 'user', 'create', login, `${ login }@example.test`, '--role=customer', `--display_name=${ name }`, '--porcelain' ) );
		} );
		advocates.forEach( heldReferral );

		const menu = ( name: string ) => page.locator( '#yayloyalty' ).getByRole( 'link', { name } ).first();
		const drawer = page.getByRole( 'dialog' );
		const openDrawer = async ( name: string ) => {
			await page.getByRole( 'link', { name, exact: true } ).click();
			await drawer.getByRole( 'tab', { name: /Activity log/ } ).click();
		};
		const pointsIssued = async () => {
			await menu( 'Dashboard' ).click();
			const text = await page.getByText( /^Points issued$/ ).locator( 'xpath=ancestor::*[contains(., "/ day avg")][1]' ).innerText();
			return Number( text.match( /Points issued\s+([\d,]+)/ )![ 1 ].replace( /,/g, '' ) );
		};

		try {
			await page.goto( '/wp-admin/admin.php?page=yayloyalty#/dashboard' );
			const before = await pointsIssued();
			await menu( 'Referral' ).click();
			await page.getByRole( 'link', { name: /^Approvals/ } ).click();
			for ( const name of names ) {
				await openDrawer( name );
				await expect( drawer.getByText( 'Nothing recorded yet' ) ).toBeVisible();
				await expect( drawer.getByText( 'No tier' ) ).toBeVisible();
				await drawer.getByRole( 'tab', { name: /Points ledger/ } ).click();
				await expect( drawer.getByText( 'No points activity yet' ) ).toBeVisible();
				await page.keyboard.press( 'Escape' );
				await expect( drawer ).toBeHidden();
				await page.getByRole( 'row' ).filter( { hasText: name } ).getByRole( 'checkbox' ).click();
			}
			await page.evaluate( () => Object.assign( window, { notReloaded: true } ) );

			await page.getByRole( 'button', { name: 'Approve selected' } ).click();
			await expect( page.getByText( /Paid 2/ ) ).toBeVisible();

			await expect.poll( pointsIssued ).toBe( before + 2000 );
			await menu( 'Referral' ).click();
			await page.getByRole( 'link', { name: 'Referrals', exact: true } ).click();
			for ( const name of names ) {
				await openDrawer( name );
				await expect( drawer.getByText( 'Tier changed' ) ).toBeVisible();
				await expect( drawer.getByText( 'Silver tier' ) ).toBeVisible();
				await drawer.getByRole( 'tab', { name: /Points ledger/ } ).click();
				await expect( drawer.getByText( 'Earned from a referral' ) ).toBeVisible();
				await page.keyboard.press( 'Escape' );
				await expect( drawer ).toBeHidden();
			}
			expect( await page.evaluate( () => 'notReloaded' in window ) ).toBe( true );
		} finally {
			wp( 'option', 'update', 'yayloyalty_settings', settings, '--format=json' );
			// Customers lists the highest balances first, so these would push other specs' customers off its first page.
			advocates.forEach( ( id ) => setBalance( id, 0 ) );
		}
	} );
} );
