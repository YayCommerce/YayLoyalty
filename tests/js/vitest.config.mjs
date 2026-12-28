import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

// JS unit tests: run with yayh test run js. Use environment 'jsdom' (and add jsdom) for component tests.
export default defineConfig( {
	resolve: {
		alias: {
			'@': fileURLToPath( new URL( '../../apps/admin/src', import.meta.url ) ),
			// A dependency of apps/admin only, so tests outside it cannot resolve it by name.
			'@wordpress/date': fileURLToPath( new URL( '../../apps/admin/node_modules/@wordpress/date', import.meta.url ) ),
			'@wordpress/hooks': fileURLToPath( new URL( '../../apps/admin/node_modules/@wordpress/hooks', import.meta.url ) ),
			'@wordpress/i18n': fileURLToPath( new URL( '../../apps/admin/node_modules/@wordpress/i18n', import.meta.url ) ),
			'@tanstack/react-query': fileURLToPath( new URL( '../../apps/admin/node_modules/@tanstack/react-query', import.meta.url ) ),
			// WordPress's own globals, absent from node_modules.
			...Object.fromEntries( [ 'blocks', 'block-editor', 'components', 'server-side-render' ].map( ( name ) => [ `@wordpress/${ name }`, fileURLToPath( new URL( './stubs/wordpress-global.ts', import.meta.url ) ) ] ) ),
			react: fileURLToPath( new URL( '../../apps/admin/node_modules/react', import.meta.url ) ),
			'react-dom': fileURLToPath( new URL( '../../apps/admin/node_modules/react-dom', import.meta.url ) ),
			'react-router': fileURLToPath( new URL( '../../apps/admin/node_modules/react-router', import.meta.url ) ),
			sonner: fileURLToPath( new URL( '../../apps/admin/node_modules/sonner', import.meta.url ) ),
			'react-hook-form': fileURLToPath( new URL( '../../apps/admin/node_modules/react-hook-form', import.meta.url ) ),
		},
	},
	test: {
		root: fileURLToPath( new URL( '../../', import.meta.url ) ),
		include: [ 'tests/js/**/*.test.{js,jsx,ts,tsx}' ],
		environment: 'node',
	},
} );
