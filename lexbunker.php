<?php
/**
 * Plugin Name:       LexBunker
 * Plugin URI:        https://lexbunker.org/
 * Author:            LexBunker
 * Author URI:        https://lexbunker.org/
 * Description:       A court case's papers in one place: browse the files, search every page, scans included, and let an agent read them over MCP.
 * Version:           0.7.2
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Requires Plugins:  presence-api
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lexbunker
 *
 * The whole plugin does two things. It keeps a record of the PDFs in a case
 * folder (includes/record.php, read.php, kind.php, nyscef.php, pacer.php, list.php,
 * transcript.php, import.php, ocr.php, words.php) and of the mail a person
 * adds to the case from Apple Mail (includes/mail.php, mail-store.php,
 * mime.php), and it shows that record
 * two ways: to a person as a file explorer (includes/explorer.php) and to
 * an agent as MCP tools (includes/tools.php, mail-tools.php, orders.php, trial.php), which
 * includes/connect.php helps an agent reach and includes/reads.php keeps a
 * line of, so a person sees what the agent has read, and includes/presence.php
 * keeps in the Presence API plugin whether it is reading right now. The
 * command line asks the same questions the tools answer (includes/class-lexbunker-cli.php,
 * `wp lexbunker`), and includes/doctor.php says what the host can do. A
 * feature that serves none of these does not belong here.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The plugin's version, which the MCP server also gives as its own. */
const LEXBUNKER_VERSION = '0.7.2';

/** The plugin's main file, from which its folder and the addresses of its assets are found. */
const LEXBUNKER_FILE = __FILE__;

if ( is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

require_once __DIR__ . '/includes/record.php';
require_once __DIR__ . '/includes/read.php';
require_once __DIR__ . '/includes/kind.php';
require_once __DIR__ . '/includes/nyscef.php';
require_once __DIR__ . '/includes/pacer.php';
require_once __DIR__ . '/includes/list.php';
require_once __DIR__ . '/includes/transcript.php';
require_once __DIR__ . '/includes/import.php';
require_once __DIR__ . '/includes/downloads.php';
require_once __DIR__ . '/includes/ocr.php';
require_once __DIR__ . '/includes/words.php';
require_once __DIR__ . '/includes/mime.php';
require_once __DIR__ . '/includes/mail-store.php';
require_once __DIR__ . '/includes/mailbox.php';
require_once __DIR__ . '/includes/mail.php';
require_once __DIR__ . '/includes/mail-headers.php';
require_once __DIR__ . '/includes/mail-threads.php';
require_once __DIR__ . '/includes/mail-index.php';
require_once __DIR__ . '/includes/mail-coverage.php';
require_once __DIR__ . '/includes/mail-never.php';
require_once __DIR__ . '/includes/mail-keep.php';
require_once __DIR__ . '/includes/mail-update.php';
require_once __DIR__ . '/includes/mail-tools.php';
require_once __DIR__ . '/includes/missing.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/trial.php';
require_once __DIR__ . '/includes/exhibits.php';
require_once __DIR__ . '/includes/pdf-write.php';
require_once __DIR__ . '/includes/mail-export.php';
require_once __DIR__ . '/includes/search.php';
require_once __DIR__ . '/includes/tools.php';
require_once __DIR__ . '/includes/reads.php';
require_once __DIR__ . '/includes/presence.php';
require_once __DIR__ . '/includes/connect.php';
require_once __DIR__ . '/includes/login-item.php';
require_once __DIR__ . '/includes/explorer.php';
require_once __DIR__ . '/includes/doctor.php';
require_once __DIR__ . '/includes/updates.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/class-lexbunker-cli.php';
}

register_activation_hook( __FILE__, 'lexbunker_install' );
register_deactivation_hook( __FILE__, 'lexbunker_end_agent_passwords' );
