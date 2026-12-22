/**
 * The site asked as an agent's app asks it: over MCP.
 */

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
