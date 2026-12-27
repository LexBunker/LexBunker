<?php
/**
 * A made-up Mac for the screen test of "Start when this Mac starts"
 * (tests/screen/login-item.spec.mjs). With the cookie set, the site shows
 * itself as a local php -S site on a Mac, with a long path to its PHP; its
 * LaunchAgents folder is one under the temporary folder named by the
 * cookie's value; and launchctl, plutil and sysctl are answered here, so the
 * test reaches no Mac's own login items. Loaded as a must-use plugin by
 * tests/screen/site.mjs.
 *
 * @package LexBunker
 */

$lexbunker_screen_login = preg_replace( '/\W/', '', (string) ( $_COOKIE['screen_login_item'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- letters and digits kept, the rest dropped.
if ( '' !== $lexbunker_screen_login ) {
	add_filter(
		'lexbunker_login_item_facts',
		static fn () => lexbunker_login_item_found(
			array(
				'os'          => 'Darwin',
				'sapi'        => 'cli-server',
				'environment' => 'local',
				'php'         => '/opt/example/Cellar/php/8.5.10/bin/php',
				'ini'         => '/opt/example/etc/php/8.5/php.ini',
				'host'        => 'localhost',
				'port'        => '8080',
				'root'        => '/Users/you/Sites/Roe v. Roe case papers',
				'script'      => '/Users/you/Sites/Roe v. Roe case papers/index.php',
				'included'    => '/Users/you/Sites/router.php',
				'workers'     => '',
				'wp_env'      => '',
				'uid'         => 501,
				'home'        => sys_get_temp_dir() . '/screen-login-' . $lexbunker_screen_login,
			)
		)
	);
	add_filter(
		'lexbunker_login_item_runner',
		static fn () => static fn ( array $argv ): array => array(
			'code' => 'print' === $argv[1] ? LEXBUNKER_LAUNCHCTL_UNKNOWN : 0,
			'out'  => 'kern.boottime' === ( $argv[2] ?? '' ) ? '{ sec = 0, usec = 0 }' : '',
		)
	);
}
