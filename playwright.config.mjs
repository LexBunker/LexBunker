/**
 * The checks of the screen that run one at a time or side by side:
 *
 *   npm run screen                  # all of them
 *   npm run screen -- --grep busy   # the ones whose names say "busy"
 *
 * Each worker boots a throwaway WordPress of its own (tests/screen/site.mjs),
 * and each test adds a case of its own to it, so no test starts from what
 * another left. They run in the Google Chrome on this machine; nothing is
 * downloaded. What a failed test saw is kept in .screen/, as a trace to open
 * with `npx playwright show-trace`.
 */
import { defineConfig } from '@playwright/test';

export default defineConfig( {
	testDir: 'tests/screen',
	testMatch: '**/*.spec.mjs',
	outputDir: '.screen',
	// A throwaway WordPress answers slowly, and a test waits on it many times.
	timeout: 8 * 60 * 1000,
	// One WordPress at a time unless more are asked for: each worker boots its own.
	workers: Number( process.env.SCREEN_WORKERS ) || 1,
	// One more go for a test that failed, with its trace kept: a test that passes only the second time is reported as flaky, not as passed.
	retries: 1,
	reporter: 'list',
	use: {
		channel: 'chrome',
		// A laptop's window, as the scorecard measures the screen in.
		viewport: { width: 1000, height: 560 },
		// Days and hours are said the same wherever the tests run.
		locale: 'en-US',
		timezoneId: 'America/New_York',
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
} );
