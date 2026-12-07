import { expect, test, wp } from '../fixtures/test';

const SAFE = '.yayloyalty-launcher { outline: 3px solid rgb(255, 0, 0); }';
const IMPORT = '@import url(https://fonts.example.test/x.css);';
const OUTSIDE = '.yayloyalty-launcher { background: url(https://cdn.example.test/bg.png); }';

test.describe( 'Design custom CSS', { tag: [ '@P-15', '@flow-design-custom-css' ] }, () => {
	test.afterEach( () => {
		wp( 'option', 'delete', 'yayloyalty_design' );
	} );

	test( 'save lists what was removed for safety, keeps the rest, and the storefront applies it', async ( { page, customerPage } ) => {
		await page.goto( '/wp-admin/admin.php?page=yayloyalty#/settings/design' );

		const box = page.getByLabel( 'Custom CSS', { exact: true } );
		await box.fill( [ IMPORT, SAFE, OUTSIDE ].join( '\n' ) );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Design saved.' ) ).toBeVisible();

		const notice = page.getByRole( 'alert' ).filter( { hasText: 'Removed for safety:' } );
		await expect( notice ).toContainText( IMPORT );
		await expect( notice ).toContainText( 'background: url(https://cdn.example.test/bg.png);' );
		await expect( box ).toHaveValue( new RegExp( 'outline: 3px solid' ) );
		await expect( box ).not.toHaveValue( /@import|cdn\.example\.test/ );

		await page.reload();
		await expect( page.getByText( 'Removed for safety:' ) ).toHaveCount( 0 );

		await customerPage.goto( '/shop/' );
		await expect( customerPage.locator( '.yayloyalty-launcher' ) ).toHaveCSS( 'outline-color', 'rgb(255, 0, 0)' );
	} );
} );
