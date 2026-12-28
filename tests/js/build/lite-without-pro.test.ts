import { describe, expect, it, vi } from 'vitest';

import { liteWithoutPro } from '../../../apps/admin/vite.lite-without-pro';

const SRC = '/repo/apps/admin/src';
const plugin = liteWithoutPro( SRC ) as any;

/** Runs the check on one chunk holding these files, by path under src/ and size in bytes. Returns its error, if any. */
function errorFor( files: Record<string, number> ): string | undefined {
	const error = vi.fn();
	const modules = Object.fromEntries(
		Object.entries( files ).map( ( [ file, renderedLength ] ) => [ `${ SRC }/${ file }`, { renderedLength } ] )
	);
	plugin.generateBundle.call( { error }, {}, {
		'style.css': { type: 'asset' },
		'js/main.js': { type: 'chunk', modules },
	} );

	return error.mock.calls[ 0 ]?.[ 0 ];
}

describe( 'liteWithoutPro @P-48', () => {
	it( 'fails and names every src/pro file that still has code', () => {
		const message = errorFor( {
			'main.tsx': 10,
			'pro/rewards/RewardTable.tsx': 20,
			'pro/tiers/TierCatalog.tsx': 5,
			'pro/index.ts': 0,
		} );

		expect( message ).toContain( 'src/pro/rewards/RewardTable.tsx' );
		expect( message ).toContain( 'src/pro/tiers/TierCatalog.tsx' );
		expect( message ).not.toContain( 'src/pro/index.ts' );
		expect( message ).not.toContain( 'main.tsx' );
	} );

	it( 'passes when Pro files are empty and keeps the Lite upsell components', () => {
		expect( errorFor( { 'main.tsx': 10, 'pro/index.ts': 0, 'components/pro/ProGate.tsx': 30 } ) ).toBeUndefined();
	} );

	it( 'marks only src/pro files as free of side effects', () => {
		const { moduleSideEffects } = plugin.config().build.rollupOptions.treeshake;

		expect( moduleSideEffects( `${ SRC }/pro/rewards/RewardTable.tsx` ) ).toBe( false );
		expect( moduleSideEffects( `${ SRC }/components/pro/ProGate.tsx` ) ).toBe( true );
		expect( moduleSideEffects( `${ SRC }/main.tsx` ) ).toBe( true );
	} );

	it( 'does not run on the dev server', () => {
		expect( plugin.apply ).toBe( 'build' );
	} );
} );
