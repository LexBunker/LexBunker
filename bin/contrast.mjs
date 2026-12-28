#!/usr/bin/env node
/**
 * The stylesheet's colour tokens against WCAG 2.2 Level AAA: text on its
 * ground at 7:1 (WCAG 1.4.6), and the edges of controls, the focus ring and
 * the accent as a user-interface part at 3:1 (WCAG 1.4.11), in the light and
 * the dark theme and in each of the colours a reader may choose (Text and
 * colours…, WCAG 1.4.8). Run on its own it prints every pair;
 * bin/scorecard.mjs calls contrastFailures().
 */
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

/** The lowest ratio of text to its ground at Level AAA. */
export const TEXT_CONTRAST = 7;
/** The lowest ratio of a control's edge, or the focus ring, to what it lies on. */
export const PART_CONTRAST = 3;

/** Each text token, with the grounds it is set on. */
export const TEXT_PAIRS = {
	ink: [ 'page', 'surface', 'hover', 'chosen', 'pressed', 'mark' ],
	quiet: [ 'page', 'surface', 'hover', 'chosen' ],
	flag: [ 'surface', 'hover', 'chosen' ],
	accent: [ 'surface', 'page' ],
	'on-accent': [ 'accent', 'accent-strong' ],
};

/**
 * Each token drawn as a part of the interface, with the grounds it lies on.
 * `rule` is not among them: it is the hairline between two rows inside a
 * pane, which bounds nothing that is pressed and is needed to tell nothing
 * apart (a row's own words do that), so WCAG 1.4.11 asks nothing of it.
 * Whatever is the edge of a control, a pane or a dialog is drawn in `line`.
 */
export const PART_PAIRS = {
	line: [ 'page', 'surface', 'hover', 'chosen' ],
	accent: [ 'page', 'surface', 'hover', 'chosen', 'pressed' ],
	'accent-strong': [ 'page', 'surface' ],
	agent: [ 'page', 'surface' ],
};

const sheetPath = resolve( dirname( fileURLToPath( import.meta.url ) ), '../assets/explorer.css' );

/** A colour's relative luminance, as WCAG 2 defines it. */
const luminance = ( colour ) => {
	const hex = colour.length === 4 ? colour.replace( /[0-9a-f]/gi, '$&$&' ) : colour;
	const [ red, green, blue ] = [ 1, 3, 5 ].map( ( at ) => parseInt( hex.slice( at, at + 2 ), 16 ) / 255 ).map( ( part ) => ( part <= 0.03928 ? part / 12.92 : ( ( part + 0.055 ) / 1.055 ) ** 2.4 ) );
	return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
};

/** The contrast ratio of two hex colours. */
export const ratio = ( a, b ) => {
	const [ lighter, darker ] = [ luminance( a ), luminance( b ) ].sort( ( x, y ) => y - x );
	return ( lighter + 0.05 ) / ( darker + 0.05 );
};

/** A reader's colours: the rule that sets each, named in its selector. */
const PALETTE = /\.lexbunker\[data-colours="([\w-]+)"\]\s*\{([^}]*)\}/g;

/**
 * The hex tokens of the light and the dark theme, and of each of a reader's
 * colours, read from the stylesheet. A reader's colours are whole themes, so
 * each is read on its own, over nothing: a colour a pair needs that a palette
 * does not set is named by check().
 */
export const themes = ( sheet = readFileSync( sheetPath, 'utf8' ) ) => {
	const { light, darkOwn, palettes } = parts( sheet );
	return { light, dark: { ...light, ...darkOwn }, ...palettes };
};

/** The hex tokens a stretch of the stylesheet sets. */
const tokens = ( css ) => Object.fromEntries( [ ...css.matchAll( /--lexbunker-([\w-]+):\s*(#[0-9a-f]{3,6})\s*;/gi ) ].map( ( [ , name, colour ] ) => [ name, colour ] ) );

/** The light theme's tokens, those the dark theme sets over them, and each palette's. */
const parts = ( sheet ) => {
	const dark = sheet.indexOf( '@media (prefers-color-scheme: dark)' );
	const darkEnd = sheet.indexOf( '\n}\n', dark );
	return {
		light: tokens( sheet.slice( 0, dark ) ),
		darkOwn: tokens( sheet.slice( dark, darkEnd ) ),
		palettes: Object.fromEntries( [ ...sheet.slice( darkEnd ).matchAll( PALETTE ) ].map( ( [ , name, body ] ) => [ name, tokens( body ) ] ) ),
	};
};

/** Each colour a theme changes that a palette leaves to the theme, which would show through it, as lines of words. */
export const leaks = ( sheet = readFileSync( sheetPath, 'utf8' ) ) => {
	const { darkOwn, palettes } = parts( sheet );
	return Object.entries( palettes ).flatMap( ( [ name, own ] ) => Object.keys( darkOwn ).filter( ( token ) => ! own[ token ] ).map( ( token ) => `${ name }: no --lexbunker-${ token } of its own, so the theme's shows through` ) );
};

/**
 * Every pair under its minimum, as lines of words; and every pair's ratio.
 *
 * @return {{ under: string[], all: string[] }} The failures and the full table.
 */
export const check = () => {
	const under = [ ...leaks() ];
	const all = [];
	for ( const [ theme, colours ] of Object.entries( themes() ) ) {
		for ( const [ pairs, minimum ] of [ [ TEXT_PAIRS, TEXT_CONTRAST ], [ PART_PAIRS, PART_CONTRAST ] ] ) {
			for ( const [ front, grounds ] of Object.entries( pairs ) ) {
				for ( const ground of grounds ) {
					if ( ! colours[ front ] || ! colours[ ground ] ) {
						under.push( `${ theme }: no --lexbunker-${ colours[ front ] ? ground : front }` );
						continue;
					}
					const got = ratio( colours[ front ], colours[ ground ] );
					const line = `${ theme } ${ front } on ${ ground } ${ got.toFixed( 2 ) } (needs ${ minimum })`;
					all.push( line );
					if ( got < minimum ) {
						under.push( line );
					}
				}
			}
		}
	}
	return { under, all };
};

if ( process.argv[ 1 ] === fileURLToPath( import.meta.url ) ) {
	const { under, all } = check();
	console.log( all.join( '\n' ) );
	console.log( under.length ? `\nUnder the minimum:\n${ under.join( '\n' ) }` : '\nEvery pair meets its minimum.' );
	process.exit( under.length ? 1 : 0 );
}
