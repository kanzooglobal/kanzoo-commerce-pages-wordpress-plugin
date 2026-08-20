/**
 * Captures design screenshots of the rendered preview pages.
 *
 * Usage: node tools/screenshot.mjs <html-dir> <png-dir> [label]
 *
 * Requires playwright-core and the preinstalled Chromium.
 */

import { chromium } from 'playwright-core';
import { readdir, mkdir } from 'node:fs/promises';
import { join, basename } from 'node:path';

const [ , , htmlDir, pngDir, label = '' ] = process.argv;

const WIDTHS = [ 375, 768, 1024, 1440 ];

await mkdir( pngDir, { recursive: true } );

const browser = await chromium.launch( {
	executablePath: process.env.KCP_CHROME || '/opt/pw-browsers/chromium-1194/chrome-linux/chrome',
	args: [ '--no-sandbox', '--disable-dev-shm-usage' ],
} );

const files = ( await readdir( htmlDir ) ).filter( ( f ) => f.endsWith( '.html' ) );
let count = 0;

for ( const file of files ) {
	const name = basename( file, '.html' );

	for ( const width of WIDTHS ) {
		const page = await browser.newPage( {
			viewport: { width, height: 900 },
			deviceScaleFactor: 1,
		} );

		await page.goto( 'file://' + join( htmlDir, file ), { waitUntil: 'load' } );
		await page.waitForTimeout( 120 );

		const out = join( pngDir, `${ name }-${ width }${ label ? '-' + label : '' }.png` );
		await page.screenshot( { path: out, fullPage: true } );
		await page.close();

		count += 1;
		process.stdout.write( `${ out }\n` );
	}
}

await browser.close();
process.stdout.write( `\n${ count } screenshot(s)\n` );
