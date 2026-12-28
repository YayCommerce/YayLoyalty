import { balanceOf, emailOf, setBalance, userId } from '../fixtures/loyalty';
import { expect, test } from '../fixtures/test';

const LIMIT = 'Points must be at most 999,999,999 (or -999,999,999).';

test.describe( 'Adjust a customer’s points', { tag: '@flow-customer-adjust-points' }, () => {
	let customer: number;

	test.beforeAll( () => {
		customer = userId( 'customer' );
	} );

	test.beforeEach( () => {
		setBalance( customer, 100 );
	} );

	test.afterAll( () => {
		setBalance( customer, 0 );
	} );

	test( 'an added amount reaches the balance and the drawer', async ( { page } ) => {
		await page.goto( `/wp-admin/admin.php?page=yayloyalty#/customers/${ customer }` );
		await page.getByRole( 'button', { name: 'Adjust points' } ).click();

		const dialog = page.getByRole( 'dialog', { name: 'Adjust points' } );
		await dialog.getByLabel( 'Change points' ).fill( '25' );
		await dialog.getByLabel( 'Reason (internal)' ).fill( 'Goodwill for a late parcel' );
		await dialog.getByRole( 'button', { name: 'Add 25 points' } ).click();

		await expect( page.getByText( 'Adjusted points for Jane Smith.' ) ).toBeVisible();
		await expect( dialog ).toBeHidden();
		expect( balanceOf( customer ) ).toBe( 125 );
	} );

	test( 'nothing can be submitted until there is an amount', async ( { page } ) => {
		await page.goto( `/wp-admin/admin.php?page=yayloyalty#/customers/${ customer }` );
		await page.getByRole( 'button', { name: 'Adjust points' } ).click();

		const dialog = page.getByRole( 'dialog', { name: 'Adjust points' } );
		await dialog.getByLabel( 'Reason (internal)' ).fill( 'Correction' );

		await expect( dialog.getByRole( 'button', { name: 'Adjust points' } ) ).toBeDisabled();
		expect( balanceOf( customer ) ).toBe( 100 );
	} );

	test( 'an amount over 9 digits is refused as typed, and a smaller one saves', { tag: '@P-46' }, async ( { page } ) => {
		await page.goto( `/wp-admin/admin.php?page=yayloyalty#/customers/${ customer }` );
		await page.getByRole( 'button', { name: 'Adjust points' } ).click();

		const dialog = page.getByRole( 'dialog', { name: 'Adjust points' } );
		const amount = dialog.getByLabel( 'Change points' );
		await amount.fill( '9999999999' );
		await amount.blur();

		await expect( dialog.getByText( LIMIT ) ).toBeVisible();
		await expect( amount ).toHaveValue( '9999999999' );
		await expect( dialog.getByRole( 'button', { name: 'Add 9,999,999,999 points' } ) ).toBeDisabled();
		expect( balanceOf( customer ) ).toBe( 100 );

		await amount.fill( '25' );
		await expect( dialog.getByText( LIMIT ) ).toBeHidden();
		await dialog.getByRole( 'button', { name: 'Add 25 points' } ).click();

		await expect( dialog ).toBeHidden();
		expect( balanceOf( customer ) ).toBe( 125 );
	} );

	test( 'a bulk amount over 9 digits changes no customer', { tag: '@P-46' }, async ( { page } ) => {
		const admin = userId( 'admin' );
		setBalance( admin, 50 );

		await page.goto( '/wp-admin/admin.php?page=yayloyalty#/customers' );
		for ( const id of [ customer, admin ] ) {
			await page.getByRole( 'row' ).filter( { hasText: emailOf( id === customer ? 'customer' : 'admin' ) } ).getByRole( 'checkbox' ).click();
		}
		await page.getByRole( 'button', { name: 'Adjust points' } ).click();

		const dialog = page.getByRole( 'dialog', { name: 'Adjust points for 2 customers' } );
		const submit = dialog.getByRole( 'button', { name: /^Add .* points to 2 customers$/ } );
		await dialog.getByLabel( 'Change points' ).fill( '999999999' );
		await dialog.getByRole( 'checkbox', { name: /^I understand/ } ).click();
		await expect( submit ).toBeEnabled();

		await dialog.getByLabel( 'Change points' ).fill( '9999999999' );
		await dialog.getByRole( 'checkbox', { name: /^I understand/ } ).click();
		await expect( dialog.getByText( LIMIT ) ).toBeVisible();
		await expect( submit ).toBeDisabled();

		expect( balanceOf( customer ) ).toBe( 100 );
		expect( balanceOf( admin ) ).toBe( 50 );
		setBalance( admin, 0 );
	} );
} );
