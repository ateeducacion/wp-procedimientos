/**
 * Exercise the trusted publisher against synthetic PRs and a local bare remote.
 * Neither GitHub credentials nor a running WordPress instance are required.
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const { tmpdir } = require( 'node:os' );
const { join } = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { test } = require( 'node:test' );
const { gallery, replaceGallery, publish } = require( '../../.github/gallery.cjs' );

/** Arrange one successful capture and an HTML report for the artifact only. */
function fixture( t ) {
	const root = fs.mkdtempSync( join( tmpdir(), 'prc-publish-' ) );
	t.after( () => fs.rmSync( root, { recursive: true, force: true } ) );
	const dir = join( root, 'capturas' );
	fs.mkdirSync( join( dir, 'img' ), { recursive: true } );
	const shot = { chapter: 'Gestión', title: 'Portada', note: 'Prueba', screen: 'desktop', img: 'img/01-desktop-portada.png', ok: true, error: '' };
	const index = ( entries ) => fs.writeFileSync( join( dir, 'index.json' ), JSON.stringify( entries ) );
	index( [ shot ] );
	fs.writeFileSync( join( dir, 'informe.html' ), 'Informe' );
	fs.writeFileSync( join( dir, shot.img ), Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64' ) );
	return { root, dir, shot, index };
}

test( 'retains only the referenced image and encodes metadata', ( t ) => {
	const { dir, shot, index } = fixture( t );
	index( [ { ...shot, title: '<title>', note: '[nota] @persona' } ] );
	const { files, block } = gallery( dir, 'base/', 'run/42', 'abcdef123' );
	assert.deepEqual( [ ...files.keys() ], [ shot.img ] );
	assert.doesNotMatch( block, /<title>|\[nota\]|@persona/ );
	assert.match( block, /run\/42/ );
	const source = 'Texto\n<!-- vista previa -->';
	const body = replaceGallery( source, block ) + 'Pie';
	assert.equal( replaceGallery( body, block ), body );
	assert.equal( replaceGallery( body, '' ), source + '\n\n\nPie' );
	assert.throws( () => replaceGallery( body + block, 'nuevo' ) );
} );

test( 'rejects incomplete results, repeated paths, missing images, links and invalid PNG headers', ( t ) => {
	const { dir, shot, index } = fixture( t );
	for ( const bad of [ [], [ shot, shot ], [ { ...shot, ok: false } ], [ { ...shot, img: 'img/02-desktop-otra.png' } ], [ { ...shot, img: '../01-desktop-fuera.png' } ] ] ) {
		index( bad );
		assert.throws( () => gallery( dir, '', '', 'abcdef' ) );
	}
	index( [ shot ] );
	const file = join( dir, shot.img );
	fs.writeFileSync( file, 'jpeg' );
	assert.throws( () => gallery( dir, '', '', 'abcdef' ) );
	fs.renameSync( file, join( dir, 'otra' ) );
	fs.symlinkSync( '../otra', file );
	assert.throws( () => gallery( dir, '', '', 'abcdef' ) );
} );

test( 'publishes a current head, skips stale runs and removes only the closed PR', async ( t ) => {
	const { root } = fixture( t );
	const original = process.env.RUNNER_TEMP;
	process.env.RUNNER_TEMP = root;
	t.after( () => {
		if ( original === undefined ) {
			delete process.env.RUNNER_TEMP;
		} else {
			process.env.RUNNER_TEMP = original;
		}
	} );
	const repo = { owner: 'demo', repo: 'app' };
	const remote = join( root, repo.owner, repo.repo + '.git' );
	execFileSync( 'git', [ 'init', '-q', '--bare', remote ] );
	const git = ( ...args ) => execFileSync( 'git', [ '-C', remote, ...args ], { encoding: 'utf8' } ).trim();
	const pr = { state: 'open', head: { repo: { full_name: 'demo/app' }, sha: '12345678', ref: 'branch' }, body: 'Título' };
	const run = { id: 17, head_sha: pr.head.sha, head_branch: pr.head.ref, pull_requests: [ { number: 10 } ] };
	const context = { repo, payload: { workflow_run: run }, serverUrl: root };
	const pulls = { get: async () => ( { data: pr } ), update: async ( { body } ) => { pr.body = body; } };
	const publishEvent = () => publish( { rest: { pulls } }, context );
	await publishEvent();
	assert.match( pr.body, /^Título[\s\S]*actions\/runs\/17/ );
	const first = git( 'rev-parse', 'capturas' );
	pr.head.sha = 'newhead';
	await publishEvent();
	assert.equal( git( 'rev-parse', 'capturas' ), first );
	pr.head.sha = run.head_sha;
	run.pull_requests[ 0 ].number = 11;
	pr.body = 'Otro PR';
	await publishEvent();
	assert.equal( git( 'rev-list', '--count', 'capturas' ), '1' );
	const images = () => git( 'ls-tree', '-r', '--name-only', 'capturas' ).split( '\n' );
	assert.equal( images().length, 2 );
	context.payload = { pull_request: { number: 11 } };
	pr.state = 'closed';
	await publishEvent();
	assert.deepEqual( images(), [ 'pr-10/img/01-desktop-portada.png' ] );
	assert.equal( pr.body.trim(), 'Otro PR' );
} );
