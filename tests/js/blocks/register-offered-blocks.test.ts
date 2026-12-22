import { afterEach, describe, expect, test, vi } from 'vitest';

const LITE = [ 'yayloyalty/points-balance', 'yayloyalty/ways-to-earn', 'yayloyalty/ways-to-redeem', 'yayloyalty/redeem-card' ];
const PRO = [ 'yayloyalty/referral-link', 'yayloyalty/tier-progress' ];

async function registered( offered: string[] ): Promise<unknown[]> {
	vi.stubGlobal( 'window', { yayloyaltyBlockOptions: Object.fromEntries( offered.map( ( name ) => [ name, { title: 'Title' } ] ) ) } );
	const { registerBlockType } = await import( '@wordpress/blocks' );
	await import( '@/blocks/index' );

	return vi.mocked( registerBlockType ).mock.calls.map( ( [ name ] ) => name );
}

describe( '@P-28 the editor offers only the blocks PHP sent options for', () => {
	afterEach( () => {
		vi.unstubAllGlobals();
		vi.resetModules();
	} );

	test( 'Lite does not get the Pro blocks', async () => {
		expect( await registered( LITE ) ).toEqual( LITE );
	} );

	test( 'Pro gets all six', async () => {
		expect( await registered( [ ...LITE, ...PRO ] ) ).toEqual( [ ...LITE, ...PRO ] );
	} );
} );
