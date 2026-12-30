#!/usr/bin/env node
/**
 * Composes the share images from the site's own screenshot (site/img/case.webp,
 * the real screen over the made-up case that bin/site-shots.mjs takes):
 *
 *   node bin/site-card.mjs ../site     # the website's folder; build/site when none is given
 *
 * Writes site/og.png (1200 by 630, the link-preview card), site/img/github-social.png
 * (1280 by 640, the repository's social preview), and site/img/wporg/banner.png
 * (772 by 250) and icon.png (256 by 256) for the plugin directory, and the
 * site's favicons (favicon.svg, favicon.ico, favicon-32.png, apple-touch-icon.png). The card is
 * an HTML page in headless Chrome, so the headline is set in the site's own
 * system face (San Francisco on a Mac) and every colour is a site token.
 */
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';
import { chromePath } from './lib/playground-browser.mjs';

const here = dirname( fileURLToPath( import.meta.url ) );
// The website's folder: the one given, or build/site where site-shots.mjs writes by default.
const site = resolve( process.argv[ 2 ] || resolve( here, '../build/site' ) );
const shot = readFileSync( resolve( site, 'img/case.webp' ) ).toString( 'base64' );

/* The site's own tokens (site/site.css, DESIGN.md), which are the plugin's (assets/explorer.css): its face, its greys, its hairline and its blue. */
const FACE = '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif';
const TEXT = '#1D2327';
const TEXT_2 = '#4A5057';
const BAND = '#F6F7F7';
const GROUND = '#FFFFFF';
const HAIR = '#DFE2E5';
const ACCENT = '#0A4A7D';
const ACCENT_DARK = '#94C4F2';
const HEADLINE = 'Find any page of your case, and cite it';
const MARK = '<svg viewBox="34 96 192 192" xmlns="http://www.w3.org/2000/svg"><g fill="currentColor" fill-rule="evenodd" transform="translate(40,20)"><path d="M0,144 H36 V204 H180 V240 H0 Z"/><path d="M48,192 V144 L180,104 V192 Z M62,152 h26 v12 h-26 Z M98,141 h26 v12 h-26 Z M134,130 h26 v12 h-26 Z"/></g></svg>';

const base = `
*{box-sizing:border-box;margin:0}
body{font-family:${ FACE };color:${ TEXT };background:${ BAND };overflow:hidden}
.brand{display:flex;align-items:center;justify-content:center;gap:.4em;font-weight:600}
/* The mark beside the name in the ink, as the site's header and the plugin draw it; the icons below are in the blue. */
.brand .mark{display:block;color:${ TEXT }}
h1{font-weight:600;text-align:center;line-height:1.1}
p{text-align:center;color:${ TEXT_2 }}
/* The real screen at the plugin's one 6px corner, edged by one hairline ring: nothing is raised. */
img.shot{display:block;margin:0 auto;border-radius:6px;box-shadow:0 0 0 1px ${ HAIR };background:${ GROUND }}
`;

/** A card: the name, the headline and a line centred at the top, and the real screen below them, running off the foot. */
const card = ( { width, height, brand, title, line, shotTop, shotWidth } ) => `<style>${ base }
body{width:${ width }px;height:${ height }px;position:relative}
.text{position:absolute;left:0;right:0;top:${ Math.round( height * 0.08 ) }px}
.brand{font-size:${ brand }px}.brand .mark{width:${ brand * 1.2 }px;height:${ brand * 1.2 }px}
h1{margin-top:${ Math.round( brand * 0.7 ) }px;font-size:${ title }px}
p{margin-top:${ Math.round( title * 0.3 ) }px;font-size:${ line }px}
img.shot{position:absolute;left:${ Math.round( ( width - shotWidth ) / 2 ) }px;top:${ shotTop }px;width:${ shotWidth }px}
</style><div class="text"><div class="brand"><span class="mark">${ MARK }</span>LexBunker</div>
<h1>${ HEADLINE }</h1><p>A free, open source WordPress plugin.</p></div>
<img class="shot" src="data:image/webp;base64,${ shot }" alt="">`;

/** Each image: its size, and the page that is photographed. */
const IMAGES = [
	{ file: resolve( site, 'og.png' ), width: 1200, height: 630, html: card( { width: 1200, height: 630, brand: 26, title: 60, line: 26, shotTop: 300, shotWidth: 960 } ) },
	{ file: resolve( site, 'img/github-social.png' ), width: 1280, height: 640, html: card( { width: 1280, height: 640, brand: 26, title: 62, line: 26, shotTop: 306, shotWidth: 1000 } ) },
	{ file: resolve( site, 'img/wporg/banner.png' ), width: 772, height: 250, html: `<style>${ base }
body{width:772px;height:250px;position:relative}
.text{position:absolute;left:32px;top:40px;width:330px}
.brand{justify-content:flex-start;font-size:20px}.brand .mark{width:24px;height:24px}
h1{margin-top:18px;font-size:30px;text-align:left}
p{margin-top:10px;font-size:16px;text-align:left}
img.shot{position:absolute;left:390px;top:40px;width:640px;margin:0}
</style><div class="text"><div class="brand"><span class="mark">${ MARK }</span>LexBunker</div>
<h1>${ HEADLINE }</h1><p>Free and open source.</p></div>
<img class="shot" src="data:image/webp;base64,${ shot }" alt="">` },
	{ file: resolve( site, 'img/wporg/icon.png' ), width: 256, height: 256, html: `<style>${ base }
body{width:256px;height:256px;background:${ ACCENT };display:flex;align-items:center;justify-content:center}
.mark{width:168px;height:168px;color:${ GROUND }}
</style><div class="mark">${ MARK }</div>` },
];

/** The favicon sizes, and the one the .ico holds. */
const FAVICONS = [ { name: 'favicon-32.png', size: 32 }, { name: 'apple-touch-icon.png', size: 180 } ];
for ( const { name, size } of FAVICONS ) {
	IMAGES.push( {
		file: resolve( site, name ), width: size, height: size,
		html: `<style>${ base }
body{width:${ size }px;height:${ size }px;background:${ ACCENT };display:flex;align-items:center;justify-content:center}
.mark{width:${ Math.round( size * 0.66 ) }px;height:${ Math.round( size * 0.66 ) }px;color:${ GROUND }}
</style><div class="mark">${ MARK }</div>`,
	} );
}
// The tab icon follows the browser's appearance: the plugin's blue in light, its light blue in dark.
writeFileSync( resolve( site, 'favicon.svg' ), MARK.replace( '><g fill="currentColor"', `><style>g{fill:${ ACCENT }}@media (prefers-color-scheme:dark){g{fill:${ ACCENT_DARK }}}</style><g` ) + '\n' );

const browser = await puppeteer.launch( { executablePath: chromePath(), headless: 'new', args: [ '--no-sandbox' ] } );
try {
	for ( const image of IMAGES ) {
		mkdirSync( dirname( image.file ), { recursive: true } );
		const page = await browser.newPage();
		await page.setViewport( { width: image.width, height: image.height, deviceScaleFactor: 1 } );
		await page.setContent( image.html, { waitUntil: 'load' } );
		await page.evaluate( () => document.fonts.ready );
		await page.screenshot( { path: image.file, type: 'png' } );
		console.log( `wrote ${ image.file.replace( site + '/', '' ) }  ${ image.width } by ${ image.height }` );
		await page.close();
	}
} finally {
	await browser.close();
}

/** An .ico that holds the 32-pixel PNG as it is: a six-byte header and one sixteen-byte entry. */
const png = readFileSync( resolve( site, 'favicon-32.png' ) );
const ico = Buffer.alloc( 22 );
ico.writeUInt16LE( 1, 2 );
ico.writeUInt16LE( 1, 4 );
ico.writeUInt8( 32, 6 );
ico.writeUInt8( 32, 7 );
ico.writeUInt16LE( 1, 10 );
ico.writeUInt16LE( 32, 12 );
ico.writeUInt32LE( png.length, 14 );
ico.writeUInt32LE( 22, 18 );
writeFileSync( resolve( site, 'favicon.ico' ), Buffer.concat( [ ico, png ] ) );
