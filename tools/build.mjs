/**
 * Production asset build.
 *
 * Minifies the readable sources in public/ and admin/ into sibling .min files. The
 * readable sources stay in the package so the code can be reviewed and debugged; the
 * plugin prefers the .min build unless SCRIPT_DEBUG is on or the setting is disabled.
 *
 * Usage: npm run build
 */

import { build } from 'esbuild';
import { readdir } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );

const directories = [
	{ dir: join( root, 'public', 'css' ), loader: 'css' },
	{ dir: join( root, 'public', 'js' ), loader: 'js' },
	{ dir: join( root, 'admin', 'css' ), loader: 'css' },
	{ dir: join( root, 'admin', 'js' ), loader: 'js' },
];

const targets = [];

for ( const { dir, loader } of directories ) {
	let entries = [];

	try {
		entries = await readdir( dir );
	} catch {
		continue;
	}

	for ( const entry of entries ) {
		if ( ! entry.endsWith( `.${ loader }` ) || entry.includes( '.min.' ) ) {
			continue;
		}

		targets.push( {
			in: join( dir, entry ),
			out: join( dir, entry.replace( new RegExp( `\\.${ loader }$` ), `.min.${ loader }` ) ),
		} );
	}
}

let built = 0;

for ( const target of targets ) {
	await build( {
		entryPoints: [ target.in ],
		outfile: target.out,
		minify: true,
		legalComments: 'none',
		target: [ 'es2018', 'chrome80', 'firefox78', 'safari13', 'edge85' ],
		logLevel: 'warning',
	} );

	built += 1;
	process.stdout.write( `minified ${ target.out.replace( root + '/', '' ) }\n` );
}

process.stdout.write( `\n${ built } file(s) built.\n` );
