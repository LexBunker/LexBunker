/**
 * The site asked as an agent's app asks it: over MCP.
 */
import { spawn } from 'node:child_process';

/** The MCP protocol version the tests speak, which is the one the scorecard speaks (MCP_PROTOCOL in bin/scorecard.mjs). */
const MCP_PROTOCOL = '2025-11-25';

/**
 * Asks the MCP endpoint the way a client does: over HTTP, signed in as the
 * page is, in one session.
 *
 * @param {import('@playwright/test').Page} page The page, signed in.
 * @param {Array[]}                         asks Each a `[ method, params ]`.
 * @return {Promise<Object[]>} What `initialize` got, then what each ask got: its `status` and `body`.
 */
export const mcp = ( page, asks ) => page.evaluate( async ( [ wanted, protocol ] ) => {
	const url = window.lexbunker.rest.replace( 'lexbunker/v1', 'lexbunker/mcp' );
	let session = '';
	const ask = async ( method, params ) => {
		const headers = { 'Content-Type': 'application/json', 'X-WP-Nonce': window.lexbunker.nonce };
		if ( session ) {
			headers[ 'Mcp-Session-Id' ] = session;
			headers[ 'MCP-Protocol-Version' ] = protocol;
		}
		const response = await fetch( url, { method: 'POST', headers, body: JSON.stringify( { jsonrpc: '2.0', id: 1, method, params } ) } );
		session = response.headers.get( 'Mcp-Session-Id' ) || session;
		return { status: response.status, body: await response.json() };
	};
	const answers = [ await ask( 'initialize', { protocolVersion: protocol, capabilities: {}, clientInfo: { name: 'screen tests', version: '1' } } ) ];
	for ( const [ method, params ] of wanted ) {
		answers.push( await ask( method, params ) );
	}
	return answers;
}, [ asks, MCP_PROTOCOL ] );

/** The ten tools the site offers an agent. */
export const TOOL_NAMES = [ 'case-status', 'cite', 'document', 'email-coverage', 'email-thread', 'emails', 'orders', 'search', 'timeline', 'trial' ].map( ( name ) => `lexbunker-${ name }` );

/** How long the bridge an agent's app runs may take to answer, and how long to wait to learn whether this machine is online. */
const BRIDGE_MS = 3 * 60 * 1000;
const ONLINE_MS = 5000;

/**
 * Runs a server as an agent's app runs one from its settings, as a child
 * process with the entry's command, arguments and environment, and speaks MCP
 * to it over stdio: `initialize`, then each `[ method, params ]`.
 *
 * @param {Object}  entry One server of an `mcpServers` section: its `command`, `args` and `env`.
 * @param {Array[]} asks  Each a `[ method, params ]`.
 * @return {Promise<Object>} The `answers`, why it stopped early in `failed` when it did, and what it wrote to stderr in `said`.
 */
export const overStdio = ( { command, args, env }, asks ) => new Promise( ( done ) => {
	const child = spawn( command, args, { env: { ...process.env, ...env }, stdio: [ 'pipe', 'pipe', 'pipe' ], detached: true } );
	const answers = [];
	const queue = [ ...asks ];
	let unread = '';
	let said = '';
	let id = 0;
	const finish = ( failed = '' ) => {
		clearTimeout( timer );
		// npx runs the bridge as its own child, so the whole group is stopped.
		try {
			process.kill( -child.pid );
		} catch ( e ) {}
		done( { answers, failed, said } );
	};
	const timer = setTimeout( () => finish( `It gave no answer within ${ BRIDGE_MS / 1000 } s.` ), BRIDGE_MS );
	const send = ( message ) => child.stdin.write( JSON.stringify( { jsonrpc: '2.0', ...message } ) + '\n' );
	child.stdout.on( 'data', ( chunk ) => {
		const lines = ( unread + chunk ).split( '\n' );
		unread = lines.pop();
		for ( const line of lines.filter( Boolean ) ) {
			let message;
			try {
				message = JSON.parse( line );
			} catch ( e ) {
				continue;
			}
			if ( message.id !== id ) {
				continue;
			}
			answers.push( message );
			if ( answers.length === 1 ) {
				send( { method: 'notifications/initialized' } );
			}
			const next = queue.shift();
			if ( ! next ) {
				return finish();
			}
			send( { id: ++id, method: next[ 0 ], params: next[ 1 ] } );
		}
	} );
	child.stderr.on( 'data', ( chunk ) => ( said += chunk ) );
	child.stdin.on( 'error', () => {} );
	child.on( 'error', ( e ) => finish( `It did not start: ${ e.message }` ) );
	child.on( 'exit', ( code ) => finish( `It stopped with ${ code } after ${ answers.length } answers.` ) );
	send( { id: ++id, method: 'initialize', params: { protocolVersion: MCP_PROTOCOL, capabilities: {}, clientInfo: { name: 'screen tests', version: '1' } } } );
} );

/** Whether npx can reach the registry it downloads the bridge from. */
export const online = async () => {
	try {
		await fetch( 'https://registry.npmjs.org/', { method: 'HEAD', signal: AbortSignal.timeout( ONLINE_MS ) } );
		return true;
	} catch ( e ) {
		return false;
	}
};
