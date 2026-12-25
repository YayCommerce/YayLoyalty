import type { FrameLocator, Page } from '@playwright/test';

import { balanceOf, setBalance, userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';
import { users } from '../fixtures/users';

const SAVE_MESSAGE = 'Session expired. Log in, then save again. Nothing was lost.';
const LOAD_MESSAGE = 'Session expired. Log in, then try again.';
const SETTINGS = '/wp-admin/admin.php?page=yayloyalty#/settings/general';

/** Only this test's browser: the shared admin session stays valid for the other specs. */
const logOut = ( page: Page ) => page.context().clearCookies();

/** Types with the mouse and the keyboard, as a dialog that holds the focus would block. */
async function logIn( page: Page, form: Page | FrameLocator ) {
	await form.locator( '#user_login' ).click();
	await page.keyboard.press( 'ControlOrMeta+A' );
	await page.keyboard.type( users.admin.username );
	await form.locator( '#user_pass' ).click();
	await page.keyboard.type( users.admin.password );
	await expect( form.locator( '#user_login' ) ).toHaveValue( users.admin.username );
	await expect( form.locator( '#user_pass' ) ).toHaveValue( users.admin.password );
	await form.locator( '#wp-submit' ).click();
}

const popupOf = ( page: Page ) => page.locator( '#wp-auth-check' );
const loginForm = ( page: Page ) => page.frameLocator( '#wp-auth-check-frame' );

/** A reload would drop this mark. */
const markPage = ( page: Page ) => page.evaluate( () => document.body.setAttribute( 'data-not-reloaded', '' ) );
const expectNotReloaded = ( page: Page ) => expect( page.locator( 'body[data-not-reloaded]' ) ).toHaveCount( 1 );

test.describe( 'An expired session', { tag: [ '@flow-session-expired', '@P-41' ] }, () => {
	test.describe( 'on the General settings', () => {
		test.afterEach( () => {
			wp( 'option', 'delete', 'yayloyalty_settings' );
		} );

		test( 'logged in again in another tab: Save works on the first click, with no message', async ( { page } ) => {
			await page.goto( SETTINGS );
			await page.getByLabel( 'Singular' ).fill( 'Star' );
			await markPage( page );

			// A new login makes the nonce this page holds invalid.
			await logOut( page );
			const other = await page.context().newPage();
			await other.goto( '/wp-login.php' );
			await expect( other.locator( '#user_login' ) ).toBeFocused();
			await logIn( other, other );
			await expect( other ).not.toHaveURL( /wp-login\.php/ );
			await other.close();

			const refused = page.waitForResponse( ( r ) => r.request().method() === 'POST' && r.status() === 403 );
			await page.getByRole( 'button', { name: 'Save changes' } ).click();
			await refused;

			await expect( page.getByText( 'General settings saved.' ) ).toBeVisible();
			await expect( page.getByText( SAVE_MESSAGE ) ).toHaveCount( 0 );
			await expectNotReloaded( page );
		} );

		test( 'logged out: Save opens the login popup, keeps the edits, and works after logging in there', async ( { page } ) => {
			const save = page.getByRole( 'button', { name: 'Save changes' } );
			await page.goto( SETTINGS );
			await page.getByLabel( 'Singular' ).fill( 'Star' );
			await markPage( page );
			await logOut( page );
			await save.click();

			await expect( popupOf( page ) ).toBeVisible();
			await expect( page.getByText( SAVE_MESSAGE ) ).toBeVisible();
			await logIn( page, loginForm( page ) );
			await expect( popupOf( page ) ).toBeHidden();

			await expect( page.getByLabel( 'Singular' ) ).toHaveValue( 'Star' );
			await expect( page.getByText( SAVE_MESSAGE ) ).toBeVisible();
			await save.click();
			await expect( page.getByText( 'General settings saved.' ) ).toBeVisible();
			await expect( page.getByText( SAVE_MESSAGE ) ).toHaveCount( 0 );
			await expectNotReloaded( page );
		} );

		test( 'a list that cannot load says so, without the popup, and loads after logging in', async ( { page } ) => {
			await page.goto( SETTINGS );
			await expect( page.getByLabel( 'Singular' ) ).toBeVisible();
			await logOut( page );
			await page.evaluate( () => ( window.location.hash = '#/customers' ) );

			await expect( page.getByText( LOAD_MESSAGE ) ).toBeVisible();
			await expect( popupOf( page ) ).toBeHidden();

			const login = page.context().waitForEvent( 'page' );
			await page.getByRole( 'link', { name: 'Log in' } ).click();
			const tab = await login;
			await expect( tab.locator( '#user_login' ) ).toBeFocused();
			await logIn( tab, tab );
			await expect( tab ).not.toHaveURL( /wp-login\.php/ );

			await page.bringToFront();
			await page.getByRole( 'button', { name: 'Try again' } ).click();
			await expect( page.getByRole( 'row', { name: /Jane Smith/ } ) ).toBeVisible();
		} );
	} );

	test.describe( 'over the Adjust points dialog', () => {
		let customer: number;

		test.beforeAll( () => {
			customer = userId( 'customer' );
		} );

		test.beforeEach( async ( { page } ) => {
			setBalance( customer, 100 );
			await page.goto( `/wp-admin/admin.php?page=yayloyalty#/customers/${ customer }` );
			await page.getByRole( 'button', { name: 'Adjust points' } ).click();

			const dialog = page.getByRole( 'dialog', { name: 'Adjust points' } );
			await dialog.getByLabel( 'Change points' ).fill( '25' );
			await dialog.getByLabel( 'Reason (internal)' ).fill( 'Goodwill' );
			await logOut( page );
			await dialog.getByRole( 'button', { name: 'Add 25 points' } ).click();
			await expect( popupOf( page ) ).toBeVisible();
		} );

		test.afterAll( () => {
			setBalance( customer, 0 );
		} );

		test( 'the popup takes the mouse and the keyboard, and the dialog keeps what was typed', async ( { page } ) => {
			const dialog = page.locator( '[role="dialog"]', { hasText: 'Reason (internal)' } );

			await expect( loginForm( page ).locator( '#user_login' ) ).toBeVisible();
			await expect( page.locator( '#wp-auth-check-wrap' ) ).not.toHaveAttribute( 'aria-hidden', 'true' );
			await logIn( page, loginForm( page ) );
			await expect( popupOf( page ) ).toBeHidden();

			await expect( dialog.getByLabel( 'Change points' ) ).toHaveValue( '25' );
			await expect( dialog.getByLabel( 'Reason (internal)' ) ).toHaveValue( 'Goodwill' );
			await dialog.getByRole( 'button', { name: 'Add 25 points' } ).click();
			await expect( page.getByText( 'Adjusted points for Jane Smith.' ) ).toBeVisible();
			expect( balanceOf( customer ) ).toBe( 125 );
		} );

		test( 'closing the popup keeps the dialog, and the message still opens the login page', async ( { page } ) => {
			const dialog = page.locator( '[role="dialog"]', { hasText: 'Reason (internal)' } );

			await page.keyboard.press( 'Escape' );
			await expect( dialog ).toBeVisible();
			await page.locator( '.wp-auth-check-close' ).click();
			await expect( popupOf( page ) ).toBeHidden();
			await expect( dialog.getByLabel( 'Reason (internal)' ) ).toHaveValue( 'Goodwill' );

			const login = page.context().waitForEvent( 'page' );
			await page.getByRole( 'link', { name: 'Log in' } ).click();
			await expect( ( await login ).locator( '#user_login' ) ).toBeVisible();
			await expect( dialog.getByLabel( 'Reason (internal)' ) ).toHaveValue( 'Goodwill' );
			expect( balanceOf( customer ) ).toBe( 100 );
		} );
	} );
} );
