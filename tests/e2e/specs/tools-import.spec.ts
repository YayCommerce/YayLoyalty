import { readFileSync } from 'node:fs';

import { balanceOf, emailOf, setBalance, userId } from '../fixtures/loyalty';
import { expect, test, wp } from '../fixtures/test';

test.describe( 'Tools import', { tag: [ '@flow-tools-import', '@P-8' ] }, () => {
	let customer: number;
	let admin: number;

	test.beforeAll( () => {
		customer = userId( 'customer' );
		admin = userId( 'admin' );
	} );

	test.beforeEach( () => {
		// Earlier runs' import rows would flag these customers as imported from an earlier file.
		wp( 'db', 'query', `DELETE FROM wp_yayloyalty_ledger WHERE source = 'import' AND user_id IN (${ customer }, ${ admin })` );
		setBalance( customer, 0 );
		setBalance( admin, 0 );
	} );

	test.afterAll( () => {
		setBalance( customer, 0 );
		setBalance( admin, 0 );
	} );

	test( 'previews errors, applies the ready rows, and a re-upload applies nothing', async ( { page } ) => {
		// A note unique to this run gives the file its own import id, so an earlier run's rows don't count as imported.
		const csv = [
			'email,points,note',
			`${ emailOf( 'customer' ) },100,e2e ${ Date.now() }`,
			`${ emailOf( 'admin' ) },40,`,
			'nobody@example.invalid,10,',
		].join( '\n' );
		const file = { name: 'old-plugin.csv', mimeType: 'text/csv', buffer: Buffer.from( csv ) };

		await page.goto( '/wp-admin/admin.php?page=yayloyalty#/tools' );
		await page.getByLabel( 'Choose CSV file' ).setInputFiles( file );

		await expect( page.getByText( '2 ready · +140 points' ) ).toBeVisible();
		await expect( page.getByText( 'No customer with this email' ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Import 2 rows' } ).click();
		await page.getByRole( 'dialog' ).getByRole( 'button', { name: 'Import 2 rows' } ).click();

		await expect( page.getByText( 'Imported 2 rows (+140 points).' ) ).toBeVisible();
		expect( balanceOf( customer ) ).toBe( 100 );
		expect( balanceOf( admin ) ).toBe( 40 );

		await page.getByRole( 'button', { name: 'Done' } ).click();
		await page.getByLabel( 'Choose CSV file' ).setInputFiles( file );

		await expect( page.getByText( '0 ready · 0 points' ) ).toBeVisible();
		await expect( page.getByText( '2 already imported' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Import 0 rows' } ) ).toBeDisabled();
		expect( balanceOf( customer ) ).toBe( 100 );

		// An edited copy is a new import: both customers are flagged, and only a tick sends them again.
		await page.getByRole( 'button', { name: 'Choose another file' } ).click();
		await page.getByLabel( 'Choose CSV file' ).setInputFiles( { ...file, buffer: Buffer.from( csv.replace( ',40,', ',45,' ) ) } );

		await expect( page.getByText( '2 imported from an earlier file' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Import 0 rows' } ) ).toBeDisabled();
		await page.getByRole( 'checkbox' ).check();
		await expect( page.getByRole( 'button', { name: 'Import 2 rows' } ) ).toBeEnabled();
		expect( balanceOf( customer ) ).toBe( 100 );
	} );

	test( 'reads a semicolon file, and its errors file imports once fixed', { tag: '@P-51' }, async ( { page } ) => {
		const note = `Tết; tặng, thêm ${ Date.now() }`;
		const csv = [
			'\uFEFFemail;points;note',
			`${ emailOf( 'customer' ) };100;`,
			`${ emailOf( 'admin' ) };1.000;"${ note }"`,
			'',
		].join( '\r\n' );
		const upload = ( name: string, text: string ) =>
			page.getByLabel( 'Choose CSV file' ).setInputFiles( { name, mimeType: 'text/csv', buffer: Buffer.from( text ) } );

		await page.goto( '/wp-admin/admin.php?page=yayloyalty#/tools' );
		await upload( 'excel.csv', csv );
		await expect( page.getByText( '1 ready · +100 points' ) ).toBeVisible();

		const downloading = page.waitForEvent( 'download' );
		await page.getByRole( 'button', { name: 'Download errors CSV' } ).click();
		const errors = readFileSync( await ( await downloading ).path(), 'utf8' );
		expect( errors ).toContain( 'row;email;points;note;reason' );

		await page.getByRole( 'button', { name: 'Choose another file' } ).click();
		await upload( 'fixed.csv', errors.replace( ';1.000;', ';1000;' ) );
		await page.getByRole( 'button', { name: 'Import 1 row' } ).click();
		await page.getByRole( 'dialog' ).getByRole( 'button', { name: 'Import 1 row' } ).click();

		await expect( page.getByText( 'Imported 1 row' ) ).toBeVisible();
		expect( balanceOf( admin ) ).toBe( 1000 );
		expect( wp( 'db', 'query', `SELECT note FROM wp_yayloyalty_ledger WHERE source = 'import' AND user_id = ${ admin }`, '--skip-column-names' ) ).toContain( note );
	} );
} );
