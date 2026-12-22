/**
 * One rule, for the scripts in bin/ and the tests of the screen: no name is
 * used that is not defined. Both are long files whose helpers are shared by
 * many checks, and a helper removed with one check while another still calls
 * it fails only when that other check runs.
 *
 *   npm run lint
 */
import globals from 'globals';

export default [
	{
		files: [ 'bin/**/*.mjs', 'tests/**/*.mjs', '*.mjs' ],
		// The scripts run in Node and hand functions to a page, so a name may be either's.
		languageOptions: { globals: { ...globals.node, ...globals.browser } },
		linterOptions: { reportUnusedDisableDirectives: 'off' },
		rules: { 'no-undef': 'error' },
	},
];
