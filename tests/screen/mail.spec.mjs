/**
 * The Mail dialog on the screen, by keys and by what a screen reader is told.
 *
 * Each test has a case of its own (site.mjs), so each can be run alone:
 *
 *   npm run screen -- mail --grep busy
 *
 * A test's body answers true, or a sentence saying what it found in place of
 * what was wanted, which is what a failure prints.
 */
import { test, expect, STEP_MS } from './site.mjs';
import { keysOf, onSelector, onText } from './keys.mjs';

/** The window the screen is measured in, and put back to after a narrower one. */
const WINDOW = { width: 1000, height: 560 };
/** The most presses of Tab that may be needed to reach a control of the dialog. */
const VIEWER_PRESSES = 24;
/** How long the page is watched after an answer for something it should not do. */
const QUIET_MS = 750;
const mailDialog = '.lexbunker-mail';

test( "By keys alone: the Mail button opens a named dialog on the address, finds the messages, ticks all and unticks them, walks them by the arrows and adds the one ticked with its PDF; the message is read in the PDF's place and removed again by a question of the page's own", async ( { page, roe }, testInfo ) => {
	const { on, pressTo, dialogName } = await keysOf( page );
	const mailNote = () => page.$eval( `${ mailDialog } .lexbunker-mail-note`, ( note ) => note.textContent );
	const countNow = () => page.$eval( '.lexbunker-count', ( count ) => count.textContent );
	const said = await ( async () => {
		// A key first, as by keys alone: a ring follows the keyboard, and focus moved by a script alone is not always the keyboard's.
		await page.keyboard.press( 'Shift' );
		await page.focus( '.lexbunker-mail-open' );
		await on( 'On the Mail button of the bar', 'Mail' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( `${ mailDialog }[open]` );
		const named = await dialogName( mailDialog );
		if ( named.role !== 'dialog' || named.name !== 'Mail for Jane Q Roe v. John Q Public' ) {
			return `The dialog is a ${ named.role } named "${ named.name }".`;
		}
		await on( 'With the dialog open', 'Address' );
		await page.keyboard.type( 'Sam@Poe-Law.example' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( ( selector ) => /^6 messages/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), mailDialog, { timeout: STEP_MS } );
		const rows = await page.$$eval( `${ mailDialog } .lexbunker-found-row`, ( nodes ) => nodes.map( ( row ) => `${ row.querySelector( 'input' ).disabled ? 'cannot' : 'can' } ${ row.querySelector( '.lexbunker-found-subject' ).textContent } [${ row.querySelector( '.lexbunker-found-flag' ).textContent }]` ) );
		const want = [
			'cannot Call me [not downloaded in Mail]',
			'can Exhibits for the hearing [2 attachments, not downloaded in Mail]',
			'can Adjournment []',
			'can Re: Hearing on the motion []',
			'can Hearing on the motion [2 attachments]',
			'can Retainer []',
		];
		if ( rows.join( ' | ' ) !== want.join( ' | ' ) ) {
			return `The messages found are listed as: ${ rows.join( ' | ' ) }.`;
		}
		if ( await page.$eval( `${ mailDialog } .is-primary`, ( button ) => `${ button.textContent } ${ button.disabled }` ) !== 'Add messages true' ) {
			return 'With nothing ticked, the dialog offers to add.';
		}
		// Beside the button that adds, and read out with it: who else can read a message once it is in the case.
		const reads = await page.$eval( `${ mailDialog } .is-primary`, ( button ) => {
			const said = document.getElementById( button.getAttribute( 'aria-describedby' ) );
			return said && said.getBoundingClientRect().height > 0 && said.compareDocumentPosition( button ) & Node.DOCUMENT_POSITION_FOLLOWING ? said.textContent : '';
		} );
		if ( ! /an agent/.test( reads ) || ! /hosted agent reads goes to the company that runs it/.test( reads ) || ! /your own lawyer/.test( reads ) ) {
			return `Above "Add messages" the dialog says of who can read them: "${ reads }".`;
		}
		// Before the list, one button ticks every message that can be added and then unticks them; the one not downloaded is left alone.
		const tickedNow = () => page.evaluate( ( selector ) => {
			const dialog = document.querySelector( selector );
			const boxes = [ ...dialog.querySelectorAll( '.lexbunker-found-row input' ) ];
			return `${ document.activeElement.textContent } | ${ dialog.querySelector( '.is-primary' ).textContent } ${ dialog.querySelector( '.is-primary' ).disabled } | ${ boxes.filter( ( box ) => box.checked ).length } ticked, the first ${ boxes[ 0 ].checked || ! boxes[ 0 ].disabled ? 'changed' : 'left' }`;
		}, mailDialog );
		await pressTo( 'Tab', onText, 'Tick all 5 messages listed that can be added', VIEWER_PRESSES );
		const tickAll = [ await tickedNow() ];
		for ( let press = 0; press < 2; press++ ) {
			await page.keyboard.press( 'Enter' );
			tickAll.push( await tickedNow() );
		}
		const wantAll = [
			'Tick all 5 messages listed that can be added | Add messages true | 0 ticked, the first left',
			'Untick all 5 messages | Add 5 messages false | 5 ticked, the first left',
			'Tick all 5 messages listed that can be added | Add messages true | 0 ticked, the first left',
		];
		if ( tickAll.join( ' / ' ) !== wantAll.join( ' / ' ) ) {
			return `The button above the list, before it is pressed, after once and after twice: ${ tickAll.join( ' / ' ) }.`;
		}
		// One stop for Tab in the list, on the first message that can be ticked; the arrows go on from there.
		await pressTo( 'Tab', onSelector, `${ mailDialog } .lexbunker-found input`, VIEWER_PRESSES );
		await on( 'Tabbed into the messages', /Exhibits for the hearing/ );
		for ( let down = 0; down < 3; down++ ) {
			await page.keyboard.press( 'ArrowDown' );
		}
		await on( 'Three messages down', /14:32\s*Sam Poe to Jane Q Roe\s*Hearing on the motion/ );
		await page.keyboard.press( 'Space' );
		// The dialog as it stands with one message ticked, in a wide window and a narrow one, kept to look at; in neither may it run off its own side.
		for ( const [ name, width, height ] of [ [ 'mail-dialog.png', 1280, 800 ], [ 'mail-dialog-narrow.png', 375, 700 ] ] ) {
			await page.setViewportSize( { width, height } );
			await page.screenshot( { path: testInfo.outputPath( name ) } );
			const over = await page.$eval( mailDialog, ( dialog ) => [ dialog, ...dialog.querySelectorAll( '.lexbunker-found, .lexbunker-found-row' ) ].filter( ( node ) => node.scrollWidth > node.clientWidth + 1 ).length );
			if ( over ) {
				await page.setViewportSize( WINDOW );
				return `In a window ${ width } wide, ${ over } of the dialog's parts run off their side.`;
			}
		}
		await page.setViewportSize( WINDOW );
		await pressTo( 'Tab', onText, 'Add 1 message' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( ( selector ) => /1 message added to this case/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), mailDialog, { timeout: STEP_MS } );
		const after = await page.$$eval( `${ mailDialog } .lexbunker-found-row`, ( nodes ) => nodes.filter( ( row ) => /in this case/.test( row.textContent ) ).map( ( row ) => row.querySelector( '.lexbunker-found-subject' ).textContent ).join( ', ' ) );
		if ( after !== 'Hearing on the motion' ) {
			return `After adding one, the dialog marks as in the case: ${ after || 'none' }; it says "${ await mailNote() }".`;
		}
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, mailDialog );
		await on( 'After Escape', /^Mail(, \d+ new messages?)?$/ );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-row.is-mail' ), undefined, { timeout: STEP_MS } );
		if ( ( await countNow() ) !== '12 files, 1 message' ) {
			return `With one message and its PDF added, the list counts "${ await countNow() }".`;
		}
		// The message is read where a PDF is, and its PDF opens from it.
		await page.click( '.lexbunker-row.is-mail' );
		await page.waitForFunction( () => /courthouse at nine/.test( document.querySelector( '.lexbunker-message-text' ).textContent ), undefined, { timeout: STEP_MS } );
		const read = await page.evaluate( () => {
			const message = document.querySelector( '.lexbunker-message' );
			const frame = document.querySelector( '.lexbunker-viewer' );
			return {
				row: document.querySelector( '.lexbunker-row.is-mail' ).ariaLabel,
				name: message.ariaLabel,
				subject: message.querySelector( 'h2' ).textContent,
				starts: message.querySelector( '.lexbunker-message-text' ).textContent.split( '\n' )[ 0 ],
				attached: [ ...message.querySelectorAll( '.lexbunker-message-attached li' ) ].map( ( item ) => item.textContent.trim() ).join( ' | ' ),
				frame: frame.offsetParent ? 'showing' : 'away',
				under: document.querySelector( '.lexbunker-opened' ).textContent,
			};
		} );
		const wanted = {
			row: 'Email from Sam Poe, Hearing on the motion, sent March 10, 2031',
			name: 'Email from Sam Poe to Jane Q Roe, March 10, 2031, re: Hearing on the motion',
			subject: 'Hearing on the motion',
			starts: 'From: Sam Poe <sam@poe-law.example>',
			attached: 'Proposed order.pdf | notes.docx not a PDF, so not kept',
			frame: 'away',
			under: 'Email from Sam Poe · 2031-03-10 · Hearing on the motion',
		};
		for ( const [ what, value ] of Object.entries( wanted ) ) {
			if ( read[ what ] !== value ) {
				return `Opened, the message's ${ what } is "${ read[ what ] }", not "${ value }".`;
			}
		}
		await page.click( '.lexbunker-message-attached button' );
		await page.waitForFunction( () => /\/file\/\d+/.test( document.querySelector( '.lexbunker-viewer' ).getAttribute( 'src' ) || '' ) && document.querySelector( '.lexbunker-message' ).hidden, undefined, { timeout: STEP_MS } );
		const pdf = await page.evaluate( () => document.getElementById( document.querySelector( '.lexbunker-list' ).getAttribute( 'aria-activedescendant' ) )?.ariaLabel || '' );
		if ( pdf !== 'Proposed order, attached to an email, 1 page' ) {
			return `Pressing the PDF's name chose the row "${ pdf }".`;
		}
		// What an agent holds is an application password: it reads the message added, and is refused the mailbox.
		const asked = await page.evaluate( async () => {
			const { rest, nonce, connect } = window.lexbunker;
			const signed = { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' };
			const made = await ( await fetch( connect.passwords, { method: 'POST', headers: signed, body: JSON.stringify( { name: 'scorecard mail' } ) } ) ).json();
			const basic = { Authorization: 'Basic ' + btoa( `${ connect.user }:${ made.password }` ), 'Content-Type': 'application/json' };
			const mark = rest.includes( '?' ) ? '&' : '?';
			const caseId = document.querySelector( '.lexbunker-case' ).value;
			const find = `${ rest }/mail/find${ mark }case=${ caseId }&address=sam@poe-law.example`;
			const as = async ( headers, url, options = {} ) => ( await fetch( url, { credentials: 'omit', headers, ...options } ) ).status;
			const said = {
				find: await as( basic, find ),
				add: await as( basic, `${ rest }/mail/add`, { method: 'POST', body: JSON.stringify( { case: Number( caseId ), ids: [ 1003 ] } ) } ),
				papers: await as( basic, `${ rest }/papers${ mark }case=${ caseId }` ),
				person: ( await fetch( find, { headers: signed } ) ).status,
			};
			await fetch( `${ connect.passwords }/${ made.uuid }`, { method: 'DELETE', headers: signed } );
			return said;
		} );
		if ( JSON.stringify( asked ) !== JSON.stringify( { find: 403, add: 403, papers: 200, person: 200 } ) ) {
			return `With an application password the mailbox answered ${ JSON.stringify( asked ) }.`;
		}
		await page.click( '.lexbunker-row.is-mail' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-message' ).hidden && /courthouse at nine/.test( document.querySelector( '.lexbunker-message-text' ).textContent ), undefined, { timeout: STEP_MS } );
		await page.screenshot( { path: testInfo.outputPath( 'mail.png' ) } );
		// Removed by keys alone. The question is asked in a dialog of the page's own, never the browser's: Escape keeps the message, and the second time "Remove it" takes it.
		let browserAsked = '';
		const browserAsks = ( box ) => {
			browserAsked = box.message();
			box.dismiss();
		};
		page.on( 'dialog', browserAsks );
		const question = () => page.evaluate( () => {
			const dialog = document.querySelector( '.lexbunker-ask' );
			const text = ( attribute ) => document.getElementById( dialog.getAttribute( attribute ) )?.textContent;
			return dialog.matches( ':modal' ) ? `${ text( 'aria-labelledby' ) } | ${ text( 'aria-describedby' ) } | ${ [ ...dialog.querySelectorAll( 'button' ) ].map( ( button ) => button.textContent ).join( ', ' ) }` : 'no question';
		} );
		const files = () => page.$eval( '.lexbunker-count', ( node ) => node.textContent );
		const held = await files();
		await pressTo( 'Tab', onText, 'Remove from this case', VIEWER_PRESSES );
		await page.keyboard.press( 'Enter' );
		const removal = await question();
		if ( removal !== 'Remove this message from the case? | The message and the PDF that came with it leave this case, and this site deletes its copies of them. Nothing in Apple Mail changes, so the message can be added again while it is still there. | Keep it, Remove it' ) {
			return `Enter on "Remove from this case" asked: ${ removal }.`;
		}
		await on( 'With the question asked', 'Keep it' );
		await page.screenshot( { path: testInfo.outputPath( 'mail-remove.png' ) } );
		await page.keyboard.press( 'Escape' );
		await on( 'After Escape on the question', 'Remove from this case' );
		const kept = `${ await question() }, ${ await files() }, ${ await page.$$eval( '.lexbunker-row.is-mail', ( rows ) => rows.length ) } message`;
		if ( kept !== `no question, ${ held }, 1 message` ) {
			return `After Escape on the question the screen shows: ${ kept }.`;
		}
		await page.keyboard.press( 'Enter' );
		await on( 'With the question asked again', 'Keep it' );
		await page.keyboard.press( 'Tab' );
		await on( 'One Tab past "Keep it"', 'Remove it' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-count' ).textContent === '11 files', undefined, { timeout: STEP_MS } );
		page.off( 'dialog', browserAsks );
		const left = await page.evaluate( () => ( {
			messages: document.querySelectorAll( '.lexbunker-row.is-mail' ).length,
			view: document.querySelector( '.lexbunker-message' ).hidden ? 'away' : 'still showing',
			on: document.activeElement.className,
			question: document.querySelector( '.lexbunker-ask' ).open ? 'open' : 'closed',
			said: [ ...document.querySelectorAll( '[role="status"]' ) ].some( ( place ) => ! place.closest( 'dialog' ) && place.textContent.includes( 'The message was removed from this case.' ) ),
		} ) );
		return left.messages === 0 && left.view === 'away' && left.on === 'lexbunker-list' && left.question === 'closed' && left.said && ! browserAsked
			? true
			: `Removed, the list holds ${ left.messages } messages, the message view is ${ left.view }, the keyboard is on ${ left.on }, the question is ${ left.question }, the removal was ${ left.said ? 'said' : 'not said' }${ browserAsked ? `, and the browser asked "${ browserAsked }"` : '' }.`;
	} )();
	expect( said ).toBe( true );
} );

test( "By keys alone: \"Kept addresses\" is a view of its own in the Mail dialog; two addresses at once are refused, a mistyped one is kept and said to match nothing, \"Update all\" says what each row came to, \"Stop keeping\" says the messages added stay, and the way back puts the keyboard on the button that led there", async ( { page, roe } ) => {
	const { on, pressTo, tree } = await keysOf( page );
	const said = await ( async () => {
		const MISTYPED = 'smm@poe-law.example';
		// An address looked for is kept: chosen again, the case is updated by the page itself, and what it added is what the view then says.
		await page.click( '.lexbunker-mail-open' );
		await page.waitForSelector( `${ mailDialog }[open]` );
		await page.keyboard.type( 'sam@poe-law.example' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( ( selector ) => /^6 messages/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), mailDialog, { timeout: STEP_MS } );
		await page.keyboard.press( 'Escape' );
		await roe.visit();
		await roe.pick();
		// Null when the status bar said it; otherwise what it says, which may be nothing at all, and that is a failure too.
		const auto = await page.waitForFunction( () => /^Mail: 5 added$/.test( document.querySelector( '.lexbunker-mailed' )?.textContent || '' ), undefined, { timeout: STEP_MS } ).then( () => null, async () => page.$eval( '.lexbunker-mailed', ( line ) => line.textContent ) );
		if ( null !== auto ) {
			return `Chosen, the case was not updated by itself: the status bar says "${ auto }", not "Mail: 5 added".`;
		}
		const noteIs = ( pattern ) => page.waitForFunction( ( [ selector, source ] ) => new RegExp( source ).test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), [ mailDialog, pattern.source ], { timeout: STEP_MS } ).catch( async () => {
			throw new Error( `The note under the dialog says "${ await page.$eval( `${ mailDialog } .lexbunker-mail-note`, ( note ) => note.textContent ) }", not ${ pattern }.` );
		} );
		/** What the dialog shows, by the parts that tell the two views apart, and the rows of the list. */
		const viewNow = () => page.evaluate( ( selector ) => {
			const dialog = document.querySelector( selector );
			const seen = ( part ) => !! dialog.querySelector( part )?.getClientRects().length;
			return {
				finding: [ '#lexbunker-mail-address', '.lexbunker-found', '.lexbunker-mail-reads', '.is-primary', '.lexbunker-mail-update' ].filter( seen ).length,
				kept: [ '.lexbunker-kept-title', '.lexbunker-kept-add', '.lexbunker-kept-list', '.lexbunker-kept-choices' ].filter( seen ).length,
				described: document.getElementById( dialog.getAttribute( 'aria-describedby' ) ).textContent,
				count: dialog.querySelector( '.lexbunker-kept-count' ).textContent,
				rows: [ ...dialog.querySelectorAll( '.lexbunker-kept-row' ) ].map( ( row ) => [ ...row.querySelector( '.lexbunker-kept-who' ).children ].map( ( line ) => line.textContent.trim() ).join( ' | ' ) ),
			};
		}, mailDialog );
		await page.keyboard.press( 'Shift' );
		await page.focus( '.lexbunker-mail-open' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( `${ mailDialog }[open]` );
		await pressTo( 'Tab', onText, 'Kept addresses', VIEWER_PRESSES );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( `${ mailDialog } .lexbunker-kept-row` );
		const entered = await on( 'With the kept addresses shown', 'Kept addresses' );
		if ( entered.role !== 'heading' ) {
			return `Shown, the keyboard is on a ${ entered.role }, not the view's heading.`;
		}
		const first = await viewNow();
		if ( first.finding || first.kept !== 4 || ! /stop keeping an address, the messages already added stay in this case/.test( first.described ) || ! /an agent, it can read every message added/.test( first.described ) ) {
			return `The view shows ${ first.finding } of the parts that find messages and ${ first.kept } of its own four, and the dialog is described as: "${ first.described }".`;
		}
		// Six in Mail and one of them not downloaded, so five were added and the row says one more is held there: it does not say the case is up to date.
		if ( first.rows.length !== 1 || ! /^sam@poe-law\.example \| 5 messages in this case, the newest from March \d+, 2031\. \| Mail held 6 on \w+ \d+, \d{4}, 1 more than this case holds\.$/.test( first.rows[ 0 ] ) || first.count !== '1 address.' ) {
			return `The list says "${ first.count }" and holds: ${ first.rows.join( ' / ' ) }.`;
		}
		// The first day is a date field named with the address; the browser gives it a button of its own that opens a calendar.
		const listed = ( await tree( `${ mailDialog } .lexbunker-kept-list` ) ).filter( ( node ) => [ 'list', 'listitem', 'checkbox', 'button', 'group', 'Date' ].includes( node.role ) ).map( ( node ) => `${ node.role } ${ node.name || '' }`.trim() );
		const wantListed = [ 'list Kept addresses', 'listitem', 'group Mail where it is sam@poe-law.example', 'checkbox From sam@poe-law.example', 'checkbox To sam@poe-law.example', 'checkbox Cc sam@poe-law.example', 'Date Since sam@poe-law.example', 'button Show date picker Show date picker', 'button Update sam@poe-law.example', 'button Stop keeping sam@poe-law.example' ];
		if ( listed.join( ' | ' ) !== wantListed.join( ' | ' ) ) {
			return `A screen reader finds in the list: ${ listed.join( ' | ' ) }.`;
		}
		// Two addresses at once: the site refuses, and the field says why and keeps the keyboard.
		await page.keyboard.press( 'Tab' );
		await on( 'One Tab on from the heading', 'Address to keep up to date' );
		const both = 'a@roe.example, b@roe.example';
		await page.keyboard.type( both );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( ( selector ) => document.querySelector( `${ selector } .lexbunker-kept-refused` ).textContent, mailDialog, { timeout: STEP_MS } );
		const refused = await page.evaluate( () => {
			const field = document.activeElement;
			return `${ field.id } ${ field.ariaInvalid } ${ document.getElementById( field.getAttribute( 'aria-describedby' ) )?.textContent }`;
		} );
		if ( refused !== 'lexbunker-kept-field true Give one address, or @ and a domain for everyone there.' ) {
			return `Two addresses typed, the field is: ${ refused }.`;
		}
		for ( let back = 0; back < both.length; back++ ) {
			await page.keyboard.press( 'Backspace' );
		}
		// One that is in nobody's mail, with "Add its mail now" ticked as it begins: kept, looked for, and said to match nothing.
		await page.keyboard.type( MISTYPED );
		await page.keyboard.press( 'Enter' );
		await noteIs( /^smm@poe-law\.example is kept\. Nothing new to add\.$/ );
		await page.waitForFunction( ( selector ) => /Check the spelling/.test( document.querySelector( `${ selector } .lexbunker-kept-list` ).textContent ), mailDialog, { timeout: STEP_MS } );
		const second = await viewNow();
		if ( second.count !== '2 addresses. Mail held nothing for 1 of them when it was last looked through.' || ! /^smm@poe-law\.example \| No message in this case\. \| Mail held nothing for it on \w+ \d+, \d{4}\. Check the spelling\. Nothing new to add\.$/.test( second.rows[ 1 ] || '' ) ) {
			return `With a mistyped address kept, the list says "${ second.count }" and holds: ${ second.rows.join( ' / ' ) }.`;
		}
		await on( 'With the address kept', 'Address to keep up to date' );
		// Every address at once: each row says what it came to, and the line under the list what they came to together.
		await pressTo( 'Tab', onText, 'Update all', 2 * VIEWER_PRESSES );
		await page.keyboard.press( 'Enter' );
		await noteIs( /^Added 0 new from 2 addresses\. Already in the case: 5\.$/ );
		await page.waitForFunction( ( selector ) => [ ...document.querySelectorAll( `${ selector } .lexbunker-kept-did` ) ].every( ( did ) => / Nothing new to add\.$|^Nothing new to add\.$/.test( did.textContent ) ), mailDialog, { timeout: STEP_MS } );
		const third = await viewNow();
		if ( ! /^sam@poe-law\.example \| 5 messages in this case, the newest from March \d+, 2031\. \| Mail held 6 on \w+ \d+, \d{4}, 1 more than this case holds\. Nothing new to add\.$/.test( third.rows[ 0 ] ) || ! / Nothing new to add\.$/.test( third.rows[ 1 ] ) ) {
			return `After "Update all" the rows say: ${ third.rows.join( ' / ' ) }.`;
		}
		await on( 'After "Update all"', 'Update all' );
		// A role is a property of its row: the box is named with the address, and unticking it leaves the keyboard on it.
		await pressTo( 'Shift+Tab', () => document.activeElement.value === 'cc' && document.activeElement.closest( '.lexbunker-kept-row' )?.textContent.startsWith( 'smm@' ), '', 2 * VIEWER_PRESSES );
		await on( 'Back on the mistyped address\'s roles', 'Cc smm@poe-law.example' );
		await page.keyboard.press( 'Space' );
		await noteIs( /^smm@poe-law\.example: mail where it is From or To is now kept up to date\.$/ );
		const unticked = await on( 'With Cc unticked', 'Cc smm@poe-law.example' );
		if ( await page.evaluate( () => document.activeElement.checked ) ) {
			return `Space left "${ unticked.name }" ticked.`;
		}
		await page.keyboard.press( 'Tab' );
		await on( 'One Tab on from the roles', 'Since smm@poe-law.example' );
		// The day's own parts each take a Tab.
		await pressTo( 'Tab', onText, 'Update', VIEWER_PRESSES );
		await on( 'Past the first day', 'Update smm@poe-law.example' );
		await page.keyboard.press( 'Tab' );
		await on( 'One Tab on from Update', 'Stop keeping smm@poe-law.example' );
		const stays = await page.evaluate( () => document.getElementById( document.activeElement.getAttribute( 'aria-describedby' ) )?.textContent || '' );
		if ( ! /the messages already added stay in this case/.test( stays ) ) {
			return `"Stop keeping" is described as: "${ stays }".`;
		}
		// It asks first, with the keyboard on "Keep it": Escape leaves the address kept and the keyboard on the button.
		const asking = () => page.evaluate( () => {
			const dialog = document.querySelector( '.lexbunker-ask' );
			const text = ( attribute ) => document.getElementById( dialog.getAttribute( attribute ) )?.textContent;
			return dialog.matches( ':modal' ) ? `${ text( 'aria-labelledby' ) } | ${ text( 'aria-describedby' ) } | ${ [ ...dialog.querySelectorAll( 'button' ) ].map( ( button ) => button.textContent ).join( ', ' ) }` : 'no question';
		} );
		const keptCount = () => page.$$eval( '.lexbunker-kept-row', ( rows ) => rows.length );
		const keptBefore = await keptCount();
		await page.keyboard.press( 'Enter' );
		const stopAsked = await asking();
		if ( stopAsked !== 'Stop keeping smm@poe-law.example up to date? | Nothing is deleted. The messages already added stay in this case. Later updates stop fetching mail for this address. | Keep it, Stop keeping it' ) {
			return `Enter on "Stop keeping" asked: ${ stopAsked }.`;
		}
		await on( 'With the question asked', 'Keep it' );
		await page.keyboard.press( 'Escape' );
		await on( 'After Escape on the question', 'Stop keeping smm@poe-law.example' );
		if ( await asking() !== 'no question' || await keptCount() !== keptBefore ) {
			return `After Escape on the question, ${ await keptCount() } of ${ keptBefore } addresses are kept.`;
		}
		await page.keyboard.press( 'Enter' );
		await on( 'With the question asked again', 'Keep it' );
		await page.keyboard.press( 'Tab' );
		await on( 'One Tab past "Keep it"', 'Stop keeping it' );
		await page.keyboard.press( 'Enter' );
		await noteIs( /^smm@poe-law\.example is no longer kept up to date\. Its messages already added stay in this case\.$/ );
		await on( 'With the address no longer kept', 'Stop keeping sam@poe-law.example' );
		if ( ( await viewNow() ).count !== '1 address.' ) {
			return `With one of two addresses no longer kept, the list says "${ ( await viewNow() ).count }".`;
		}
		// The way back: what finds messages is shown again, and the keyboard is on the button that led here.
		await pressTo( 'Tab', onText, 'Back to finding messages', VIEWER_PRESSES );
		await page.keyboard.press( 'Enter' );
		await on( 'Back where messages are found', 'Kept addresses' );
		const back = await viewNow();
		if ( back.finding !== 5 || back.kept || ! /^Find mail to or from an address/.test( back.described ) ) {
			return `Back, the dialog shows ${ back.finding } of the five parts that find messages and ${ back.kept } of the kept addresses', and is described as: "${ back.described }".`;
		}
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, mailDialog );
		await on( 'After Escape', /^Mail(, \d+ new messages?)?$/ );
		return true;
	} )();
	expect( said ).toBe( true );
} );

test( "By keys alone: an address is kept from a day, its mail from before that day is not added and not counted, and the day is changed on its row, where a day half typed is not taken", async ( { page, roe } ) => {
	const { on, pressTo } = await keysOf( page );
	const said = await ( async () => {
		const noteIs = ( pattern ) => page.waitForFunction( ( [ selector, source ] ) => new RegExp( source ).test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), [ mailDialog, pattern.source ], { timeout: STEP_MS } ).catch( async () => {
			throw new Error( `The note under the dialog says "${ await page.$eval( `${ mailDialog } .lexbunker-mail-note`, ( note ) => note.textContent ) }", not ${ pattern }.` );
		} );
		/** The one row's lines, its day and the messages the case holds, by the day each was sent. */
		const rowNow = () => page.evaluate( ( selector ) => {
			const row = document.querySelector( `${ selector } .lexbunker-kept-row` );
			return {
				lines: [ ...row.querySelector( '.lexbunker-kept-who' ).children ].map( ( line ) => line.textContent.trim() ).join( ' | ' ),
				since: row.querySelector( 'input[type="date"]' ).value,
			};
		}, mailDialog );
		await page.keyboard.press( 'Shift' );
		await page.focus( '.lexbunker-mail-open' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( `${ mailDialog }[open]` );
		await pressTo( 'Tab', onText, 'Kept addresses', VIEWER_PRESSES );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.press( 'Tab' );
		await on( 'One Tab on from the heading', 'Address to keep up to date' );
		await page.keyboard.type( 'sam@poe-law.example' );
		// Past the three roles to the day, which is typed as the field shows it: month, day and year.
		await pressTo( 'Tab', () => document.activeElement.id === 'lexbunker-kept-since', '', VIEWER_PRESSES );
		await on( 'On the first day', 'Since' );
		await page.keyboard.type( '03122031' );
		await pressTo( 'Tab', onText, 'Keep', VIEWER_PRESSES );
		await page.keyboard.press( 'Enter' );
		// Of its six messages in Mail, 1003 on the day and 1004 after it are added; 1006 after it is not on this Mac.
		await noteIs( /^sam@poe-law\.example is kept, its mail from March 12, 2031 on\. 2 messages added\./ );
		await page.waitForFunction( ( selector ) => / more than this case holds\./.test( document.querySelector( `${ selector } .lexbunker-kept-row` )?.textContent || '' ), mailDialog, { timeout: STEP_MS } );
		const kept = await rowNow();
		if ( kept.since !== '2031-03-12' || ! /^sam@poe-law\.example \| 2 messages in this case from March 12, 2031 on, the newest from March 15, 2031\. \| On \w+ \d+, \d{4} Mail held 3 from March 12, 2031 on, 1 more than this case holds\./.test( kept.lines ) ) {
			return `Kept from March 12, the row's day is "${ kept.since }" and it says: ${ kept.lines }.`;
		}
		// On the row, the day is named with the address; half a day typed and Enter keeps the day as it was.
		await page.focus( `${ mailDialog } .lexbunker-kept-row input[type="date"]` );
		await on( 'On the row\'s day', 'Since sam@poe-law.example' );
		await page.keyboard.press( 'Backspace' );
		await page.keyboard.press( 'Enter' );
		await noteIs( /^sam@poe-law\.example: give the whole day under Since, or clear it to keep all of its mail\.$/ );
		await page.keyboard.type( '03' );
		// A later day, and Enter: the day is written, and what was counted from the old one is forgotten.
		await page.keyboard.press( 'Shift+Tab' );
		await page.keyboard.type( '03162031' );
		await page.keyboard.press( 'Enter' );
		await noteIs( /^sam@poe-law\.example: its mail from March 16, 2031 on is now kept up to date\.$/ );
		await page.waitForFunction( ( selector ) => /No message in this case from March 16, 2031 on\./.test( document.querySelector( `${ selector } .lexbunker-kept-row` ).textContent ), mailDialog, { timeout: STEP_MS } );
		const later = await rowNow();
		if ( later.since !== '2031-03-16' || ! /\| Mail has not been looked through for it yet\./.test( later.lines ) ) {
			return `Kept from March 16, the row's day is "${ later.since }" and it says: ${ later.lines }.`;
		}
		await pressTo( 'Tab', onText, 'Update', VIEWER_PRESSES );
		await page.keyboard.press( 'Enter' );
		await noteIs( /^sam@poe-law\.example: Nothing new to add\.$/ );
		// The row is read again once the update ends.
		await page.waitForFunction( ( selector ) => /Mail held/.test( document.querySelector( `${ selector } .lexbunker-kept-row` ).textContent ), mailDialog, { timeout: STEP_MS } ).catch( () => null );
		const updated = await rowNow();
		const held = await page.$$eval( '.lexbunker-row.is-mail', ( rows ) => rows.length );
		if ( ! /\| On \w+ \d+, \d{4} Mail held 1 from March 16, 2031 on, 1 more than this case holds\./.test( updated.lines ) || held !== 2 ) {
			return `Updated from March 16, the row says: ${ updated.lines }, and the list holds ${ held } messages.`;
		}
		return true;
	} )();
	expect( said ).toBe( true );
} );

test( "While messages are being added no button of the Mail dialog begins other work and the messages go to the site once; closed meanwhile and opened for another case, the dialog is left as that case's when the answer comes", async ( { page, roe, addCase, quiet } ) => {
	const said = await ( async () => {
		// Another case to open the dialog for, and this test's own chosen again.
		const other = String( await addCase( 'pacer' ) );
		await roe.open( 11 );
		const first = String( roe.id );
		// The site's answer to an adding is kept back until it is let go, so the page can be looked at while it waits; what was sent is written down.
		await page.evaluate( () => {
			const ask = window.fetch;
			window.adding = { sent: [], letGo: null };
			window.fetch = async ( url, options ) => {
				const answer = await ask( url, options );
				if ( /\/mail\/add/.test( decodeURIComponent( String( url ) ) ) ) {
					window.adding.sent.push( JSON.parse( options.body ).case );
					await new Promise( ( letGo ) => ( window.adding.letGo = letGo ) );
				}
				return answer;
			};
		} );
		const buttons = () => page.evaluate( ( selector ) => {
			const dialog = document.querySelector( selector );
			const off = ( text ) => ( [ ...dialog.querySelectorAll( 'button' ) ].find( ( button ) => button.textContent.startsWith( text ) ).disabled ? 'waits' : 'can be pressed' );
			return `Find ${ off( 'Find messages' ) }, Add ${ off( 'Add' ) }, Update ${ off( 'Update' ) }, Kept addresses ${ off( 'Kept addresses' ) }`;
		}, mailDialog );
		await page.click( '.lexbunker-mail-open' );
		await page.waitForSelector( `${ mailDialog }[open]` );
		await page.keyboard.type( 'Sam@Poe-Law.example' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( ( selector ) => /^6 messages/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), mailDialog, { timeout: STEP_MS } );
		const tick = ( at ) => page.evaluate( ( [ selector, which ] ) => [ ...document.querySelectorAll( `${ selector } .lexbunker-found-row input:not(:disabled)` ) ][ which ].click(), [ mailDialog, at ] );
		await tick( 4 );
		await page.click( `${ mailDialog } .is-primary` );
		await page.waitForFunction( () => window.adding.sent.length === 1 && window.adding.letGo, undefined, { timeout: STEP_MS } );
		// Another message ticked while the first is added.
		await tick( 3 );
		const waiting = await buttons();
		if ( waiting !== 'Find waits, Add waits, Update waits, Kept addresses waits' ) {
			return `While a message is being added: ${ waiting }.`;
		}
		// Closed while it adds, and opened for another case.
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, mailDialog );
		await page.evaluate( ( to ) => {
			const select = document.querySelector( '.lexbunker-case' );
			document.querySelector( '.lexbunker-list' ).replaceChildren();
			select.value = to;
			select.dispatchEvent( new Event( 'change' ) );
		}, other );
		await page.waitForFunction( ( to ) => document.querySelector( '.lexbunker-case' ).value === to && document.querySelector( '.lexbunker-row' ), other, { timeout: STEP_MS } );
		await quiet();
		await page.click( '.lexbunker-mail-open' );
		await page.waitForSelector( `${ mailDialog }[open]` );
		// The dialog asks which addresses the case keeps and says so in its list; that answer is the dialog's own, so it is waited for here and not left to quiet(), which can look before the request has gone out.
		await page.waitForSelector( `${ mailDialog } .lexbunker-found > .lexbunker-empty`, { timeout: STEP_MS } );
		await quiet();
		// What the dialog shows is its text without its live region, which still holds what was said while the dialog was open for the first case and drops each line by itself ten seconds after it was said. What is said from now on is written down instead, so a line the late answer speaks is found, and a line that only runs out is not.
		const shown = () => page.evaluate( ( selector ) => [ ...document.querySelector( selector ).children ].filter( ( part ) => ! part.matches( '.lexbunker-hidden' ) ).map( ( part ) => part.innerText ).join( '\n' ), mailDialog );
		const before = await shown();
		await page.evaluate( ( selector ) => {
			window.said = [];
			new MutationObserver( ( changes ) => changes.forEach( ( change ) => change.addedNodes.forEach( ( node ) => window.said.push( node.textContent ) ) ) ).observe( document.querySelector( `${ selector } > .lexbunker-hidden` ), { childList: true, subtree: true } );
		}, mailDialog );
		// The one request the first case's answer makes when the page takes it in: the papers of that case are asked for again.
		const taken = page.waitForResponse( ( answer ) => new RegExp( `/papers[?&]case=${ first }(&|$)` ).test( decodeURIComponent( answer.url() ) ), { timeout: STEP_MS } );
		await page.evaluate( () => window.adding.letGo() );
		await taken;
		await quiet();
		await page.waitForTimeout( QUIET_MS );
		const after = await shown();
		const spoken = await page.evaluate( () => window.said );
		const sent = await page.evaluate( () => window.adding.sent.join( ',' ) );
		if ( sent !== first ) {
			return `The adding was sent for the cases ${ sent }, where one sending for case ${ first } was wanted.`;
		}
		if ( after !== before || spoken.length || ( await buttons() ) !== 'Find can be pressed, Add waits, Update can be pressed, Kept addresses can be pressed' ) {
			return `Opened for another case, the dialog changed when the first case's answer came, said something, or its buttons wait (${ await buttons() }). Before: ${ before.replace( /\s+/g, ' ' ) } After: ${ after.replace( /\s+/g, ' ' ) } Said: ${ spoken.join( ' | ' ) }`;
		}
		await page.keyboard.press( 'Escape' );
		return true;
	} )();
	expect( said ).toBe( true );
} );

test( 'Update says, apart from the messages added, how many messages already in the case were given attachments Mail downloaded since', async ( { page, roe } ) => {
	const said = await ( async () => {
		await roe.open( 11 );
		// Each answer to an update says one message already in the case was given its attachments, as the site says once Mail has downloaded them.
		await page.evaluate( () => {
			const ask = window.fetch;
			window.fetch = async ( url, options ) => {
				const answer = await ask( url, options );
				if ( ! /\/mail\/update/.test( decodeURIComponent( String( url ) ) ) || ! answer.ok ) {
					return answer;
				}
				const data = await answer.json();
				return new Response( JSON.stringify( { ...data, completed: 1 } ), { status: answer.status, headers: answer.headers } );
			};
		} );
		await page.click( '.lexbunker-mail-open' );
		await page.waitForSelector( `${ mailDialog }[open]` );
		await page.keyboard.type( 'Sam@Poe-Law.example' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( ( selector ) => /^6 messages/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), mailDialog, { timeout: STEP_MS } );
		await page.evaluate( ( selector ) => [ ...document.querySelectorAll( `${ selector } button` ) ].find( ( button ) => button.textContent === 'Update' && button.checkVisibility() ).click(), mailDialog );
		const note = await page.waitForFunction( ( selector ) => {
			const text = document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent;
			return /^Added \d+ new from 1 address\./.test( text ) && text;
		}, mailDialog, { timeout: STEP_MS } ).then( ( handle ) => handle.jsonValue() );
		if ( ! / Already in the case: \d+\. Missing attachments were added to 1 message already in the case\.$/.test( note ) ) {
			return `After Update the line under the list says: ${ note }`;
		}
		await page.keyboard.press( 'Escape' );
		return true;
	} )();
	expect( said ).toBe( true );
} );
