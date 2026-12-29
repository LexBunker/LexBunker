<?php
/**
 * Runs when the plugin is deleted: ends the agent's application passwords.
 *
 * @package LexBunker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/connect.php';

lexbunker_end_agent_passwords();
