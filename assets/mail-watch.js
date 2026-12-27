/**
 * Asks for the automatic update of a case's kept mail again while the
 * screen stays open and in view. When it is time is the site's to say
 * (includes/mail-keep.php): each answer says how many seconds to wait, and
 * this only waits that long, so the page keeps no clock that could disagree.
 * While the page is hidden nothing is asked; showing it again asks at once,
 * and the site answers "not yet" when it is not time.
 */

/** Seconds to wait after an ask that gave no answer, as the site's interval is long: a failure is not tried again sooner than a success would be. */
const RETRY_S = 600;
/** Milliseconds added to the site's wait, so the ask comes after its interval has run out and not just before. */
const SLACK_MS = 2000;

/**
 * Starts watching.
 *
 * @param {Function} ask Asks for the update of the open case, and answers with the seconds the site says to wait, or nothing when it could not be asked.
 * @return {Function} Asks now, as when the case changes; it starts the wait over from the answer.
 */
export const watchMail = ( ask ) => {
	let timer = 0;
	const again = async () => {
		clearTimeout( timer );
		if ( document.hidden ) {
			return;
		}
		const wait = await ask();
		clearTimeout( timer );
		timer = setTimeout( again, ( Number.isFinite( wait ) && wait > 0 ? wait : RETRY_S ) * 1000 + SLACK_MS );
	};
	document.addEventListener( 'visibilitychange', () => {
		if ( ! document.hidden ) {
			again();
		}
	} );
	return again;
};
