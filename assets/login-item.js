/**
 * "Start when this Mac starts", in the More menu, for an administrator of a
 * site run on their own Mac with PHP's built-in server
 * (includes/login-item.php). The item says whether the site starts at
 * login. Choosing it asks, in the page's own dialog, what will be written,
 * where, and what it runs, then writes it or takes it away. What it says is
 * read again each time the menu opens, so a change made with
 * `wp lexbunker login-item off` shows too.
 */
import { el } from './dom.js';
import { api, call } from './rest.js';
import { ask } from './ask.js';
import { speak } from './speak.js';

/** The item's name, before what it says of the login item. */
const NAME = 'Start when this Mac starts';

/** What the item says for each state lexbunker_login_item_state() gives. */
const SAYS = {
	off: 'Off',
	on: 'On',
	next: 'On',
	stale: 'Out of date',
	disabled: 'Turned off in macOS',
	skipped: 'Not loaded by macOS',
};

/** What to do about Apple Mail when the site is started this way, for a person who adds mail. */
const MAIL = 'Started this way, the site runs as PHP itself, not as Terminal: to add mail from Apple Mail, give the PHP named above Full Disk Access in System Settings, Privacy & Security.';

/** The question asked before writing the item, by the state it is in: what is there now, what will be written, what it runs, and where what it prints goes. */
const writing = ( status ) => {
	const before = {
		stale: `${ status.path } no longer matches how this site runs${ status.moved ? ': the PHP it starts is no longer there, as after an upgrade' : '' }. It runs ${ status.was }. LexBunker will write it again.`,
		disabled: `${ status.path } is in place, but macOS has it turned off. LexBunker will write it again and turn it on.`,
		skipped: `${ status.path } is in place, but macOS did not load it when this Mac last started. It may be turned off in System Settings, General, Login Items. LexBunker will write it again and turn it on.`,
	}[ status.state ] || `LexBunker will write ${ status.path }.`;
	return {
		title: 'stale' === status.state ? 'Write the login item again?' : 'Start this site when this Mac starts?',
		about: [
			before,
			`Each time you log in to this Mac, macOS will run ${ status.command }`,
			`What it prints goes to ${ status.log }. It starts the site at login and does not start it again if it stops. You can turn it off from this menu.`,
			...( api.canMail ? [ MAIL ] : [] ),
		],
		go: 'stale' === status.state ? 'Write it again' : 'Start it with the Mac',
		keep: 'Not now',
	};
};

/** The question asked before taking the item away. */
const removing = ( status ) => ( {
	title: 'Stop starting this site when this Mac starts?',
	about: `LexBunker will remove ${ status.path }. The site keeps running now. After this Mac restarts, you start it yourself, as before.`,
	go: 'Stop starting it',
} );

/**
 * The menu item, and what refreshes it; null where it is not offered.
 *
 * @return {{node: HTMLElement, refresh: Function}|null} The item, and what reads its state again.
 */
export function loginItem() {
	if ( ! api.loginItem ) {
		return null;
	}
	let status = api.loginItem;
	const node = el( 'button', { type: 'button', role: 'menuitem' } );
	const show = ( now ) => {
		status = now;
		node.textContent = `${ NAME }: ${ SAYS[ status.state ] || SAYS.off }`;
	};
	show( status );

	const refresh = async () => {
		try {
			show( await call( '/login-item' ) );
		} catch ( error ) {
			// What it said last stays; choosing it reads the state again before anything is written.
		}
	};

	const change = async ( on ) => {
		try {
			show( await call( '/login-item', { method: 'POST', body: JSON.stringify( { on } ) } ) );
			speak( on ? 'This site now starts when this Mac starts.' : 'This site no longer starts when this Mac starts.' );
		} catch ( error ) {
			if ( await ask( { title: 'The login item was not changed', about: error.message, go: 'Try again', keep: 'Close' } ) ) {
				change( on );
			}
		}
	};

	node.addEventListener( 'click', async () => {
		await refresh();
		const on = ! [ 'on', 'next' ].includes( status.state );
		if ( await ask( on ? writing( status ) : removing( status ) ) ) {
			change( on );
		}
	} );

	return { node, refresh };
}
