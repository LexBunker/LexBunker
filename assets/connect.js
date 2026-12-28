/**
 * "Connect an agent…": a dialog that makes the settings an agent's
 * app needs to read this site's cases, in one step. Pressing its button has WordPress
 * make an application password for the person signed in, and shows the
 * block to paste into that app's configuration, with a way to copy
 * it. WordPress keeps only a hash of the password, so the block is shown
 * this once and forgotten when the dialog closes.
 *
 * What the block runs is the bridge between the agent, which speaks MCP to a
 * program on the same computer, and this site's MCP address, which is
 * asked over HTTP (includes/tools.php). The page is told the address, who
 * is signed in and whether WordPress will make a password by
 * includes/connect.php.
 *
 * Making settings again ends the ones made before, since each password made
 * here removes the ones before it. The dialog says so beside the button, and
 * when settings were made here before, it asks first (WCAG 3.3.6).
 *
 * The dialog is named by its heading, opens with the keyboard on the one
 * thing to press, and says aloud what it writes beside its buttons.
 */
import { api, ask } from './rest.js';
import { ask as askFirst } from './ask.js';
import { el } from './dom.js';
import { voice, speak } from './speak.js';

/** The bridge the agent's app runs, at the version this plugin is checked against (bin/scorecard.mjs). */
const BRIDGE = '@automattic/mcp-wordpress-remote@0.5.5';
const site = api.connect;

/** The name the password goes by in WordPress, under Users, Profile, Application Passwords; the rest of `site.names` are the names it went by in earlier releases (LEXBUNKER_AGENT_PASSWORD_NAMES in includes/connect.php). */
const [ PASSWORD_NAME ] = site.names;
/** Whether a password is one made here, by the mark it carries or, made before the mark, by its name: lexbunker_is_agent_password() in includes/connect.php, which keeps it to the MCP server. */
const isAgents = ( one ) => one.app_id === site.app || site.names.includes( one.name );

const make = el( 'button', { className: 'lexbunker-button is-primary is-large', type: 'button', textContent: 'Make the settings for your agent' } );
const box = el( 'textarea', { className: 'lexbunker-settings-box', readOnly: true, wrap: 'off', spellcheck: false, ariaLabel: 'The settings for your agent', hidden: true } );
// Said before the settings are made as well as after, so the dialog is one size and nothing in it moves; with nothing to make, it is not said.
const where = el( 'p', { className: 'lexbunker-where', hidden: !! site.blocked, textContent: 'Paste the settings into your agent app’s MCP settings file (the mcpServers section), then restart the agent. The password in them is shown only this once.' } );
// Always there, so "Copied" and a refusal come and go without moving the buttons beside them.
const said = el( 'span', { className: 'lexbunker-said' } );
// Always in its place after Close, and pressed only once there are settings to copy; with nothing to make, it is not there.
const copy = el( 'button', { className: 'lexbunker-button is-primary', type: 'button', textContent: 'Copy', disabled: true, hidden: !! site.blocked } );
const close = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Close', onclick: () => connect.close() } );
const title = el( 'h2', { id: 'lexbunker-connect-title', textContent: 'Connect an agent' } );
// What making them does to settings made before is said before the button is pressed; with nothing to make, it is not.
const about = el( 'p', { id: 'lexbunker-connect-about', textContent: `An agent reads this site’s cases through these settings, over MCP (Model Context Protocol), and can only read.${ site.blocked ? '' : ' Making them again ends the ones made before.' }` } );

/** The dialog itself, for the explorer to place. */
export const connect = el( 'dialog', { className: 'lexbunker-dialog lexbunker-connect' }, [
	el( 'form', { method: 'dialog' }, [
		title,
		about,
		// One box of a fixed size holds the button, then the settings in its place; or, in place of both, what is in the way.
		el( 'div', { className: 'lexbunker-settings' }, site.blocked ? [ el( 'p', { textContent: site.blocked } ) ] : [ make, box ] ),
		where,
		el( 'div', { className: 'lexbunker-dialog-row' }, [
			said,
			close,
			copy,
		] ),
		voice(),
	] ),
] );
connect.setAttribute( 'aria-labelledby', title.id );
connect.setAttribute( 'aria-describedby', about.id );

/** Writes the line beside the buttons and says it aloud, a refusal at once. */
const say = ( text, failed = false ) => {
	said.textContent = text;
	said.classList.toggle( 'is-failed', failed );
	speak( text, failed );
};

/** The whole of a configuration that knows this site, written as an agent's app keeps it (the `mcpServers` form): one server, named after the site, that runs the bridge as this person. */
const settings = ( password ) => {
	const text = JSON.stringify;
	const [ command, ...args ] = [ 'npx', '-y', BRIDGE ];
	return `{
  "mcpServers": {
    ${ text( site.server ) }: {
      "command": ${ text( command ) },
      "args": [${ args.map( text ).join( ', ' ) }],
      "env": {
        "WP_API_URL": ${ text( site.address ) },
        "WP_API_USERNAME": ${ text( site.user ) },
        "WP_API_PASSWORD": ${ text( password ) }
      }
    }
  }
}`;
};

/** Whether this person has a password made here before, under its name now or an earlier one. Not known counts as yes, so the question is asked. */
const madeBefore = async () => {
	try {
		return ( await ask( site.passwords ) ).some( ( each ) => [ PASSWORD_NAME, ...PASSWORD_NAMES_BEFORE ].includes( each.name ) );
	} catch ( error ) {
		return true;
	}
};

/** Has WordPress make a password with the plugin's mark, which keeps it to the MCP server, then removes the ones made here before it, so they do not pile up. A new one is made first: a failure leaves the old one working. */
const makePassword = async () => {
	const made = await ask( site.passwords, { method: 'POST', body: JSON.stringify( { name: PASSWORD_NAME, app_id: site.app } ) } );
	try {
		const all = await ask( site.passwords );
		// One at a time: WordPress keeps a user's passwords in one field that each removal reads and writes whole, so removals sent together undo one another and leave passwords behind.
		for ( const one of all.filter( ( each ) => isAgents( each ) && each.uuid !== made.uuid ) ) {
			await ask( `${ site.passwords }/${ one.uuid }`, { method: 'DELETE' } );
		}
	} catch ( error ) {
		// An older password left behind does no harm, and is listed in the person's profile.
	}
	return made.password;
};

/** Whether a password is being made. One at a time: each removes the ones made before it, so two at once would each remove the other's. */
let making = false;
/** How many times the dialog has been closed, so that a password made for a dialog since closed is not shown in it. */
let closings = 0;

make.addEventListener( 'click', async () => {
	const at = closings;
	making = true;
	make.disabled = true;
	say( '' );
	// Settings made before stop working once these are made: asked first, with the old ones kept on "Keep them".
	const before = await madeBefore();
	// Closed meanwhile: nothing is asked or made, and the button is there for the next visit.
	if ( at !== closings ) {
		making = false;
		make.disabled = false;
		return;
	}
	if ( before && ! await askFirst( {
		title: 'End the settings you made before?',
		about: [ 'An agent that uses the settings made here before stops reading this site’s cases until you paste the new settings into its app.', 'Your cases are not changed.' ],
		go: 'Make new settings',
		keep: 'Keep them',
	} ) ) {
		making = false;
		make.disabled = false;
		if ( at === closings ) {
			make.focus( { preventScroll: true } );
		}
		return;
	}
	let password;
	try {
		password = await makePassword();
	} catch ( error ) {
		making = false;
		make.disabled = false;
		if ( at === closings ) {
			make.focus( { preventScroll: true } );
			say( error.message, true );
		}
		return;
	}
	making = false;
	// Closed meanwhile: the settings are forgotten as closing forgets them, and the button is there for the next visit, whose password removes this one.
	if ( at !== closings ) {
		make.disabled = false;
		return;
	}
	box.value = settings( password );
	make.hidden = true;
	box.hidden = false;
	box.scrollTop = 0;
	copy.disabled = false;
	copy.focus( { preventScroll: true } );
	speak( `The settings are made. ${ where.textContent }` );
} );

copy.addEventListener( 'click', async () => {
	try {
		await navigator.clipboard.writeText( box.value );
	} catch ( error ) {
		// A browser that keeps the clipboard from a page on plain http still copies what is selected.
		box.select();
		document.execCommand( 'copy' );
	}
	say( 'Copied' );
} );

// Closing forgets the settings: the next visit starts with the button again.
connect.addEventListener( 'close', () => {
	++closings;
	box.value = '';
	box.hidden = true;
	make.hidden = false;
	// A password still being made keeps the button waiting until it is.
	make.disabled = making;
	copy.disabled = true;
	say( '' );
} );

/** Opens the dialog over the explorer, with the keyboard on its one button, or on Close where there is nothing to make. When it closes the browser puts the keyboard back where it was. */
export const showConnect = () => {
	connect.showModal();
	( site.blocked ? close : make ).focus( { preventScroll: true } );
};
