<?php
/**
 * Checks includes/updates.php against a stand-in for the few WordPress
 * functions it calls, so it runs anywhere PHP does:
 *
 *   php bin/test-updates.php
 *
 * Exits 1 and names each case that failed.
 *
 * @package LexBunker
 */

// phpcs:ignoreFile -- a development script, outside the standard like the rest of bin/.

declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'LEXBUNKER_UPDATE_REPO', 'acme/lexbunker' );
define( 'LEXBUNKER_VERSION', '0.1.0' );
define( 'LEXBUNKER_FILE', '/var/www/wp-content/plugins/lexbunker/lexbunker.php' );

$GLOBALS['filters']  = array();
$GLOBALS['store']    = array();
$GLOBALS['requests'] = array();
$GLOBALS['answer']   = null;

class WP_Error {}

function add_filter( $name, $fn ) {
	$GLOBALS['filters'][ $name ] = $fn;
}
function apply_filters( $name, $value ) {
	return $value;
}
function get_transient( $key ) {
	return $GLOBALS['store'][ $key ]['value'] ?? false;
}
function set_transient( $key, $value, $seconds ) {
	$GLOBALS['store'][ $key ] = array( 'value' => $value, 'seconds' => $seconds );
	return true;
}
function wp_remote_get( $url, $args ) {
	$GLOBALS['requests'][] = array( $url, $args );
	return $GLOBALS['answer'];
}
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}
function wp_remote_retrieve_response_code( $answer ) {
	return $answer['code'];
}
function wp_remote_retrieve_body( $answer ) {
	return $answer['body'];
}
function plugin_basename( $file ) {
	return 'lexbunker/lexbunker.php';
}
function esc_html( $text ) {
	return htmlspecialchars( $text );
}
function esc_html__( $text ) {
	return $text;
}
function wpautop( $text ) {
	return '<p>' . $text . '</p>';
}

require __DIR__ . '/../includes/updates.php';

$failed = array();
$check  = static function ( string $name, bool $ok ) use ( &$failed ): void {
	if ( ! $ok ) {
		$failed[] = $name;
	}
};
$reset  = static function ( $answer ) {
	$GLOBALS['store']    = array();
	$GLOBALS['requests'] = array();
	$GLOBALS['answer']   = $answer;
};
$github = static function ( array $more = array() ): array {
	$release = array_merge(
		array(
			'tag_name' => 'v0.2.0',
			'body'     => 'Fixes <b>things</b>.',
			'assets'   => array(
				array(
					'name'                 => 'lexbunker-0.2.0.zip',
					'browser_download_url' => 'https://github.com/acme/lexbunker/releases/download/v0.2.0/lexbunker-0.2.0.zip',
				),
				array(
					'name'                 => 'lexbunker.zip',
					'browser_download_url' => 'https://github.com/acme/lexbunker/releases/download/v0.2.0/lexbunker.zip',
				),
			),
		),
		$more
	);
	return array( 'code' => 200, 'body' => json_encode( $release ) );
};
$checked = static fn() => (object) array( 'checked' => array( 'lexbunker/lexbunker.php' => '0.1.0' ), 'response' => array() );

$check( 'hooks are added', isset( $GLOBALS['filters']['pre_set_site_transient_update_plugins'], $GLOBALS['filters']['plugins_api'] ) );

// A newer release is offered with the zip of the stable name.
$reset( $github() );
$out = lexbunker_offer_update( $checked() );
$entry = $out->response['lexbunker/lexbunker.php'] ?? null;
$check( 'newer release offered', null !== $entry && '0.2.0' === $entry->new_version );
$check( 'stable zip is the package', null !== $entry && str_ends_with( $entry->package, '/v0.2.0/lexbunker.zip' ) );
$check( 'one request', 1 === count( $GLOBALS['requests'] ) );
$check( 'request names no site', 'LexBunker-update-check' === $GLOBALS['requests'][0][1]['user-agent'] && ! isset( $GLOBALS['requests'][0][1]['body'] ) );
$check( 'answer kept twelve hours', 12 * 3600 === $GLOBALS['store'][ LEXBUNKER_UPDATE_KEY ]['seconds'] );

// The kept answer is used: no second request.
lexbunker_offer_update( $checked() );
$check( 'kept answer is reused', 1 === count( $GLOBALS['requests'] ) );

// The same or an older release is not offered.
$reset( $github( array( 'tag_name' => 'v0.1.0' ) ) );
$check( 'same version not offered', array() === lexbunker_offer_update( $checked() )->response );

// A screen that did not check versions is left alone and asks nothing.
$reset( $github() );
$check( 'unchecked transient untouched', array() === lexbunker_offer_update( (object) array( 'response' => array() ) )->response && 0 === count( $GLOBALS['requests'] ) );

// Failure is silent and remembered for an hour.
foreach ( array( 'a transport error' => new WP_Error(), 'a 404' => array( 'code' => 404, 'body' => '' ), 'bad json' => array( 'code' => 200, 'body' => 'x' ) ) as $why => $answer ) {
	$reset( $answer );
	$check( "$why: no offer", array() === lexbunker_offer_update( $checked() )->response );
	$check( "$why: retried in an hour", 3600 === $GLOBALS['store'][ LEXBUNKER_UPDATE_KEY ]['seconds'] );
	lexbunker_offer_update( $checked() );
	$check( "$why: not asked again at once", 1 === count( $GLOBALS['requests'] ) );
}

// A release that cannot be trusted is not offered.
$bad = array(
	'draft'                  => $github( array( 'draft' => true ) ),
	'prerelease'             => $github( array( 'prerelease' => true ) ),
	'tag that is not a version' => $github( array( 'tag_name' => 'nightly' ) ),
	'no asset'               => $github( array( 'assets' => array() ) ),
	'asset from elsewhere'   => $github( array( 'assets' => array( array( 'name' => 'lexbunker.zip', 'browser_download_url' => 'https://example.com/lexbunker.zip' ) ) ) ),
	'asset from another repo' => $github( array( 'assets' => array( array( 'name' => 'lexbunker.zip', 'browser_download_url' => 'https://github.com/acme/lexbunker-evil/releases/download/v9/lexbunker.zip' ) ) ) ),
);
foreach ( $bad as $why => $answer ) {
	$reset( $answer );
	$check( "$why: not offered", array() === lexbunker_offer_update( $checked() )->response );
}

// View details answers for this plugin only, and escapes the notes.
$reset( $github() );
$info = lexbunker_describe_update( false, 'plugin_information', (object) array( 'slug' => 'lexbunker' ) );
$check( 'details answered', is_object( $info ) && '0.2.0' === $info->version );
$check( 'notes escaped', is_object( $info ) && str_contains( $info->sections['changelog'], '&lt;b&gt;' ) );
$check( 'other plugin left alone', false === lexbunker_describe_update( false, 'plugin_information', (object) array( 'slug' => 'other' ) ) );
$check( 'other action left alone', false === lexbunker_describe_update( false, 'query_plugins', (object) array( 'slug' => 'lexbunker' ) ) );

if ( $failed ) {
	fwrite( STDERR, "failed: " . implode( '; ', $failed ) . "\n" );
	exit( 1 );
}
echo "updates: all cases pass\n";
