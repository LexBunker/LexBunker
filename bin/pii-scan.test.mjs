/**
 * The privacy scan, run as the hook runs it: against a small tree of its
 * own, so a real-looking case number, address, phone, SSN, email or token
 * trips it, and the invented shapes the fixtures use do not, without
 * touching the tracked tree this repository actually holds.
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import assert from 'node:assert/strict';

// Run with `node --test bin/*.test.mjs`: Node's own test runner, so the repo root needs
// no packages to check its privacy scan.
const SCAN_SCRIPT = path.join( import.meta.dirname, 'pii-scan.mjs' );

/**
 * A clean environment for every git or node process this test spawns.
 *
 * When this suite runs inside the pre-commit hook, the `git commit` that
 * triggered it has already exported GIT_DIR, GIT_INDEX_FILE and (sometimes)
 * GIT_WORK_TREE for its own hook, and a plain child process inherits them.
 * A `git init`/`git add` meant for a throwaway directory would then read and
 * write the real repository's index instead of the one it just created,
 * which is destructive. Stripping every GIT_* variable forces each child git
 * process back to discovering its repository from its own `cwd`.
 */
function cleanEnv() {
	const env = { ...process.env };
	for ( const key of Object.keys( env ) ) {
		if ( key.startsWith( 'GIT_' ) ) {
			delete env[ key ];
		}
	}
	return env;
}

/**
 * A throwaway git repo, seeded with one file per case, so `git ls-files`
 * (what the scan reads) sees exactly what a test hands it.
 */
function makeRepo( files ) {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'pii-scan-test-' ) );
	execFileSync( 'git', [ 'init', '-q' ], { cwd: dir, env: cleanEnv() } );
	for ( const [ name, contents ] of Object.entries( files ) ) {
		fs.writeFileSync( path.join( dir, name ), contents );
	}
	execFileSync( 'git', [ 'add', '-A' ], { cwd: dir, env: cleanEnv() } );
	return dir;
}

function runScan( dir ) {
	try {
		const stdout = execFileSync( 'node', [ SCAN_SCRIPT ], { cwd: dir, encoding: 'utf8', env: cleanEnv() } );
		return { status: 0, stdout };
	} catch ( error ) {
		return { status: error.status, stdout: error.stdout };
	}
}

test( 'a tree with nothing but invented shapes passes clean', () => {
	const dir = makeRepo( {
		'notes.txt': [
			'Case I2099000123, docket 3:31-cv-01234.',
			'SSN 123-45-6789, call (555) 867-5309, at 100 Example Lane.',
			'reach jane@roepoe.com about a March 2031 hearing.',
		].join( '\n' ),
	} );
	const { status, stdout } = runScan( dir );
	assert.equal( status, 0 );
	assert.match( stdout, /nothing to answer for/ );
} );

// A shape this scan should catch is, on purpose, not on the allow-list, so
// it can't be written whole in this file either: this file is itself part
// of the tracked tree the scan reads. Each value is built from parts a line
// of source never holds together, so `npm run scan:pii` reads past this
// file the same way it reads any other, while the value the nested scan
// actually sees, once the parts join, is an all-nines shape nobody's.
const UNALLOWED_INDEX_NUMBER = [ 'I', '9999999999' ].join( '' );
const UNALLOWED_SSN = [ '999-99', '9999' ].join( '-' );
const UNALLOWED_PHONE = [ '(999)', '999-9999' ].join( ' ' );

test( 'an unallowed index number and SSN fail the scan and name file and line', () => {
	const dir = makeRepo( {
		'notes.txt': [
			'first line, nothing here',
			`Filed under index number ${ UNALLOWED_INDEX_NUMBER }.`,
			`SSN on file: ${ UNALLOWED_SSN }.`,
		].join( '\n' ),
	} );
	const { status, stdout } = runScan( dir );
	assert.equal( status, 1 );
	assert.match( stdout, /notes\.txt:2/ );
	assert.match( stdout, /notes\.txt:3/ );
	// The report names the kind of thing found, never the value itself.
	assert.doesNotMatch( stdout, new RegExp( UNALLOWED_INDEX_NUMBER ) );
	assert.doesNotMatch( stdout, new RegExp( UNALLOWED_SSN ) );
} );

test( '--quiet reports counts without naming file and line', () => {
	const dir = makeRepo( { 'notes.txt': `call ${ UNALLOWED_PHONE } about the filing` } );
	let stdout;
	try {
		execFileSync( 'node', [ SCAN_SCRIPT, '--quiet' ], { cwd: dir, encoding: 'utf8', env: cleanEnv() } );
	} catch ( error ) {
		stdout = error.stdout;
	}
	assert.match( stdout, /telephone number/ );
	assert.doesNotMatch( stdout, /notes\.txt:/ );
} );

// Built from parts, like the values above, so this file does not trip the check it tests.
const BEACON = `<script data-cf-${ 'beacon' }='{}'></script>`;

test( 'web analytics fails the scan wherever it is', () => {
	const dir = makeRepo( { 'notes.txt': 'nothing here', 'page.html': BEACON } );
	const { status, stdout } = runScan( dir );
	assert.equal( status, 1 );
	assert.match( stdout, /web analytics: page\.html/ );
} );

test( 'a lock file is not read', () => {
	const dir = makeRepo( {
		'package-lock.json': `SSN ${ UNALLOWED_SSN }`,
	} );
	const { status, stdout } = runScan( dir );
	assert.equal( status, 0 );
	assert.match( stdout, /nothing to answer for/ );
} );
