/**
 * Trusted publisher for screenshots produced in an unprivileged CI run.
 * The HTML report stays in Actions. Only referenced PNG files enter Git.
 */
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const { tmpdir } = require( 'node:os' );
const { join } = require( 'node:path' );

const START = '<!-- prc-capturas:inicio -->';
const END = '<!-- prc-capturas:fin -->';

/** Read a bounded regular file without following a link in its place. */
function read( file, limit ) {
	const status = fs.lstatSync( file );
	if ( ! status.isFile() || status.size > limit ) {
		throw new Error( 'Fichero de capturas inesperado o demasiado grande.' );
	}
	return fs.readFileSync( file );
}

/** Encode punctuation as entities so metadata cannot add Markdown or HTML. */
function plain( value ) {
	if ( typeof value !== 'string' || value.length > 500 || /[\p{C}\r\n]/u.test( value ) ) {
		throw new Error( 'Texto de captura inválido.' );
	}
	return value.replace( /[^\p{L}\p{N} ,.;:¿?¡!«»—–]/gu, ( c ) => '&#' + c.codePointAt( 0 ) + ';' );
}

/** Validate paths, sizes and PNG headers. This does not decode the pixels. */
function gallery( root, base, runUrl, sha ) {
	if ( ! fs.lstatSync( root ).isDirectory() || ! fs.lstatSync( join( root, 'img' ) ).isDirectory() ) {
		throw new Error( 'Faltan las carpetas de capturas.' );
	}
	const shots = JSON.parse( read( join( root, 'index.json' ), 1024 ** 2 ) );
	if ( ! Array.isArray( shots ) || ! shots.length || shots.length > 200 ) {
		throw new Error( 'Índice de capturas inválido.' );
	}
	const files = new Map();
	const scenes = new Map();
	let size = 0;
	for ( const { chapter, title, note, screen, img, ok, error } of shots ) {
		const match = typeof img === 'string' && /^img\/[0-9]{2,3}-(desktop|mobile)-[a-z0-9-]+\.png$/.exec( img );
		if ( ! match || match[ 1 ] !== screen || files.has( img ) || ok !== true || error !== '' ) {
			throw new Error( 'La captura no corresponde a una imagen completada.' );
		}
		const data = read( join( root, img ), 8 * 1024 ** 2 );
		size += data.length;
		if ( size > 100 * 1024 ** 2 || data.length < 45 ||
			data.subarray( 0, 16 ).toString( 'hex' ) !== '89504e470d0a1a0a0000000d49484452' ||
			! data.readUInt32BE( 16 ) || ! data.readUInt32BE( 20 ) ||
			data.subarray( -12 ).toString( 'hex' ) !== '0000000049454e44ae426082' ) {
			throw new Error( 'Tamaño o estructura PNG inesperados.' );
		}
		files.set( img, data );
		const key = plain( chapter ) + '|' + plain( title );
		if ( ! scenes.has( key ) ) {
			scenes.set( key, { chapter: plain( chapter ), title: plain( title ), note: plain( note ), images: [] } );
		}
		const mobile = screen === 'mobile';
		const url = base + img;
		scenes.get( key ).images.push( '**' + ( mobile ? 'Móvil' : 'Ordenador' ) + '**\n\n<a href="' + url + '"><img src="' + url + '" width="' + ( mobile ? 240 : 760 ) + '"></a>' );
	}

	let block = START + '\n## Capturas — `' + sha.slice( 0, 7 ) + '`\n\n';
	block += shots.length + ' capturas de ' + scenes.size + ' pantallas. El informe HTML está en el artefacto `capturas` de [esta ejecución](' + runUrl + ').\n';
	let previous;
	for ( const scene of scenes.values() ) {
		if ( scene.chapter !== previous ) {
			previous = scene.chapter;
			block += '\n### ' + previous + '\n';
		}
		block += '\n<details><summary><b>' + scene.title + '</b> — ' + scene.note + '</summary>\n\n' + scene.images.join( '\n\n' ) + '\n\n</details>\n';
	}
	return { files, block: block + '\n' + END };
}

/** Preserve every byte outside the two gallery markers. */
function replaceGallery( body, block ) {
	const start = body.indexOf( START );
	const end = body.indexOf( END );
	if ( start < 0 && end < 0 ) {
		return block ? body + '\n\n' + block + '\n' : body;
	}
	if ( start < 0 || end < start || start !== body.lastIndexOf( START ) || end !== body.lastIndexOf( END ) ) {
		throw new Error( 'Marcadores de galería incompletos o repetidos.' );
	}
	return body.slice( 0, start ) + block + body.slice( end + END.length );
}

/**
 * Create a single orphan commit with the other galleries left in the index.
 * Never check out the gallery branch. Retry against a fresh tree on a race.
 */
async function updateBranch( remote, number, files, current ) {
	const path = 'pr-' + number;
	const ref = 'refs/heads/capturas';
	for ( let attempt = 0; attempt < 3; attempt++ ) {
		const cwd = fs.mkdtempSync( join( tmpdir(), 'prc-gallery-' ) );
		const git = ( ...args ) => execFileSync( 'git', [ '-c', 'credential.helper=!gh auth git-credential', ...args ], { cwd, encoding: 'utf8' } ).trim();
		try {
			git( 'init', '-q' );
			let base = '';
			if ( git( 'ls-remote', '--heads', remote, ref ) ) {
				git( 'fetch', '-q', '--depth=1', remote, ref );
				base = git( 'rev-parse', 'FETCH_HEAD' );
				git( 'read-tree', base );
			}
			if ( ! files.size && ! git( 'ls-files', '--', path ) ) {
				return;
			}
			git( 'rm', '-qrf', '--cached', '--ignore-unmatch', '--', path );
			if ( files.size ) {
				fs.mkdirSync( join( cwd, path, 'img' ), { recursive: true } );
				for ( const [ file, data ] of files ) {
					fs.writeFileSync( join( cwd, path, file ), data );
				}
				git( 'add', '-f', '--', path );
			}
			const tree = git( 'write-tree' );
			const head = git( '-c', 'user.name=github-actions[bot]', '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com', 'commit-tree', tree, '-m', 'Capturas del PR #' + number );
			if ( ! await current() ) {
				return;
			}
			try {
				git( 'push', '-q', '--force-with-lease=' + ref + ':' + base, remote, head + ':' + ref );
				return;
			} catch ( error ) {
				if ( attempt === 2 ) {
					throw error;
				}
			}
		} finally {
			fs.rmSync( cwd, { recursive: true, force: true } );
		}
	}
}

/** Re-read the live PR before pushing images and again before editing its body. */
async function publish( github, context ) {
	const { payload, repo, serverUrl } = context;
	const run = payload.workflow_run;
	const slug = repo.owner + '/' + repo.repo;
	const number = payload.pull_request?.number ?? run?.pull_requests?.[ 0 ]?.number;
	if ( ! Number.isSafeInteger( number ) || number <= 0 ) {
		console.log( 'La ejecución no identifica un PR. No se toca la galería.' );
		return;
	}
	const request = { ...repo, pull_number: number };
	const get = async () => ( await github.rest.pulls.get( request ) ).data;
	const current = ( pr ) => pr.head.repo?.full_name === slug && ( run
		? pr.state === 'open' && pr.head.sha === run.head_sha && pr.head.ref === run.head_branch
		: pr.state === 'closed' );
	if ( ! current( await get() ) ) {
		return;
	}
	const remote = serverUrl + '/' + slug + '.git';
	const { files, block } = run ? gallery(
		join( process.env.RUNNER_TEMP, 'capturas' ),
		'https://raw.githubusercontent.com/' + slug + '/capturas/pr-' + number + '/',
		serverUrl + '/' + slug + '/actions/runs/' + run.id,
		run.head_sha
	) : { files: new Map(), block: '' };
	await updateBranch( remote, number, files, async () => current( await get() ) );
	const pr = await get();
	if ( current( pr ) ) {
		const body = replaceGallery( pr.body || '', block );
		if ( body !== ( pr.body || '' ) ) {
			await github.rest.pulls.update( { ...request, body } );
		}
	}
}

module.exports = { gallery, replaceGallery, updateBranch, publish };
