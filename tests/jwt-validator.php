#!/usr/bin/env php
<?php
/**
 * Regression tests for ICC_GG_Sign_In_OpenID_Connect_JWT_Validator JWKS handling.
 *
 * Covers:
 * - skipping JWKS keys that can't verify signatures (EC P-521, encryption keys);
 * - rejecting malformed JWKS entries without a PHP error and keeping the last good keys;
 * - keeping the last good keys when the JWKS endpoint fails, and backing off;
 * - retrying after a minute while no keys are stored;
 * - a failed fetch not overwriting keys stored meanwhile by another request;
 * - refetching JWKS for an unknown kid, at most once per interval;
 * - migrating the legacy transient;
 * - honoring Cache-Control max-age;
 * - resetting retry waits when settings are saved;
 * - rejecting HS256 algorithm-confusion and `alg: none` tokens.
 *
 * Runs without WordPress: the handful of core functions used by the validator
 * are stubbed below.
 *
 * Usage: php tests/jwt-validator.php
 *
 * @package ICC_GG_Sign_In_OpenID_Connect
 */

// phpcs:disable

require_once __DIR__ . '/../vendor/autoload.php';

use Firebase\JWT\JWT;

$GLOBALS['failures'] = 0;
$GLOBALS['icc_test_options'] = array();
$GLOBALS['icc_test_cache'] = array();
$GLOBALS['icc_test_transients'] = array();
$GLOBALS['icc_test_http_queue'] = array();
$GLOBALS['icc_test_http_requests'] = 0;

/**
 * Report a strict comparison.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  Assertion description.
 *
 * @return void
 */
function assert_same( $expected, $actual, $message ) {
	global $failures;

	if ( $expected === $actual ) {
		echo "  ok   {$message}\n";
		return;
	}

	++$failures;
	echo "  FAIL {$message}\n";
	echo '       expected: ' . var_export( $expected, true ) . "\n";
	echo '       actual:   ' . var_export( $actual, true ) . "\n";
}

/**
 * Report a truthy condition.
 *
 * @param bool   $condition Condition.
 * @param string $message   Assertion description.
 *
 * @return void
 */
function assert_true( $condition, $message ) {
	assert_same( true, (bool) $condition, $message );
}

/**
 * Report a substring.
 *
 * @param string $needle   Needle.
 * @param string $haystack Haystack.
 * @param string $message  Assertion description.
 *
 * @return void
 */
function assert_contains( $needle, $haystack, $message ) {
	assert_true( false !== strpos( (string) $haystack, $needle ), $message );
}

// phpcs:disable WordPress.Functions -- Test doubles for the WordPress APIs.

class WP_Error {
	/** @var string */
	private $code;
	/** @var string */
	private $message;
	/** @var mixed */
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code = $code;
		$this->message = $message;
		$this->data = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function wp_strip_all_tags( $text ) {
	return strip_tags( $text );
}

function wp_json_encode( $value ) {
	return json_encode( $value );
}

function wp_date( $format, $timestamp ) {
	return gmdate( $format, $timestamp );
}

function get_option( $option, $default = false ) {
	$cache = &$GLOBALS['icc_test_cache']['options'];
	if ( isset( $cache[ $option ] ) ) {
		return $cache[ $option ];
	}

	$notoptions = &$GLOBALS['icc_test_cache']['options']['notoptions'];
	if ( is_array( $notoptions ) && isset( $notoptions[ $option ] ) ) {
		return $default;
	}

	if ( array_key_exists( $option, $GLOBALS['icc_test_options'] ) ) {
		$cache[ $option ] = $GLOBALS['icc_test_options'][ $option ];
		return $cache[ $option ];
	}

	if ( ! is_array( $notoptions ) ) {
		$notoptions = array();
	}
	$notoptions[ $option ] = true;
	$cache['notoptions'] = $notoptions;

	return $default;
}

function update_option( $option, $value, $autoload = null ) {
	$GLOBALS['icc_test_options'][ $option ] = $value;
	$GLOBALS['icc_test_cache']['options'][ $option ] = $value;
	if ( isset( $GLOBALS['icc_test_cache']['options']['notoptions'][ $option ] ) ) {
		unset( $GLOBALS['icc_test_cache']['options']['notoptions'][ $option ] );
	}
	return true;
}

function delete_option( $option ) {
	unset( $GLOBALS['icc_test_options'][ $option ], $GLOBALS['icc_test_cache']['options'][ $option ] );
	return true;
}

function wp_cache_get( $key, $group = '' ) {
	return $GLOBALS['icc_test_cache'][ $group ][ $key ] ?? false;
}

function wp_cache_set( $key, $value, $group = '' ) {
	$GLOBALS['icc_test_cache'][ $group ][ $key ] = $value;
	return true;
}

function wp_cache_delete( $key, $group = '' ) {
	unset( $GLOBALS['icc_test_cache'][ $group ][ $key ] );
	return true;
}

function get_transient( $name ) {
	return array_key_exists( $name, $GLOBALS['icc_test_transients'] ) ? $GLOBALS['icc_test_transients'][ $name ] : false;
}

function set_transient( $name, $value, $ttl = 0 ) {
	$GLOBALS['icc_test_transients'][ $name ] = $value;
	return true;
}

function delete_transient( $name ) {
	unset( $GLOBALS['icc_test_transients'][ $name ] );
	return true;
}

function wp_safe_remote_get( $url, $args = array() ) {
	return wp_remote_get( $url, $args );
}

function wp_remote_get( $url, $args = array() ) {
	++$GLOBALS['icc_test_http_requests'];
	$queue = $GLOBALS['icc_test_http_queue'];
	if ( empty( $queue ) ) {
		return new WP_Error( 'http_request_failed', 'No response queued' );
	}
	if ( count( $queue ) > 1 ) {
		return array_shift( $GLOBALS['icc_test_http_queue'] );
	}
	return $queue[0];
}

function wp_remote_retrieve_response_code( $response ) {
	return $response['response']['code'] ?? 0;
}

function wp_remote_retrieve_body( $response ) {
	return $response['body'] ?? '';
}

function wp_remote_retrieve_header( $response, $header ) {
	foreach ( $response['headers'] ?? array() as $name => $value ) {
		if ( 0 === strcasecmp( $name, $header ) ) {
			return $value;
		}
	}
	return '';
}

class ICC_GG_Sign_In_OpenID_Connect_Option_Logger {
	public $entries = array();

	public function log( $data, $type = null ) {
		$this->entries[] = array( $data, $type );
		return true;
	}
}

// phpcs:enable WordPress.Functions

require_once __DIR__ . '/../includes/icc-gg-sign-in-openid-connect-jwt-validator.php';

/**
 * Encode bytes as base64url.
 *
 * @param string $data Data.
 *
 * @return string
 */
function icc_b64url( $data ) {
	return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
}

/**
 * Reset all test storage between assertions.
 *
 * @return void
 */
function reset_storage() {
	$GLOBALS['icc_test_options'] = array();
	$GLOBALS['icc_test_cache'] = array();
	$GLOBALS['icc_test_transients'] = array();
	$GLOBALS['icc_test_http_queue'] = array();
	$GLOBALS['icc_test_http_requests'] = 0;
}

/**
 * Build an HTTP response array.
 *
 * @param array|string $body    Body array or raw string.
 * @param int          $code    Status code.
 * @param array        $headers Headers.
 *
 * @return array
 */
function make_response( $body, $code = 200, $headers = array() ) {
	return array(
		'headers' => $headers,
		'body' => is_array( $body ) ? json_encode( $body ) : $body,
		'response' => array( 'code' => $code, 'message' => '' ),
		'cookies' => array(),
	);
}

/**
 * Queue JWKS HTTP responses.
 *
 * @param array $responses Responses.
 *
 * @return void
 */
function queue_http( $responses ) {
	$GLOBALS['icc_test_http_queue'] = $responses;
}

$key_res = openssl_pkey_new(
	array(
		'private_key_bits' => 2048,
		'private_key_type' => OPENSSL_KEYTYPE_RSA,
	)
);
openssl_pkey_export( $key_res, $private_pem );
$key_details = openssl_pkey_get_details( $key_res );
$public_pem = $key_details['key'];
$rsa_n = icc_b64url( $key_details['rsa']['n'] );
$rsa_e = icc_b64url( $key_details['rsa']['e'] );

/**
 * Build a JWKS array.
 *
 * @param bool   $include_alg Include alg in the key.
 * @param string $kid         Key ID.
 *
 * @return array
 */
function make_jwks( $include_alg = true, $kid = 'test-key-id' ) {
	global $rsa_n, $rsa_e;
	$key = array(
		'kty' => 'RSA',
		'use' => 'sig',
		'kid' => $kid,
		'n' => $rsa_n,
		'e' => $rsa_e,
	);
	if ( $include_alg ) {
		$key['alg'] = 'RS256';
	}
	return array( 'keys' => array( $key ) );
}

/**
 * P-521 JWK unsupported by firebase/php-jwt.
 *
 * @param string $kid Key ID.
 *
 * @return array
 */
function p521_jwk( $kid ) {
	return array(
		'kty' => 'EC',
		'crv' => 'P-521',
		'alg' => 'ES512',
		'use' => 'sig',
		'kid' => $kid,
		'x' => 'AHKZLLOsCOzz5cY97ewNUajB957y-C-U88c3v13nmGZx6sYl_oJXu9A5RkTKqjqvjyekWF-7ytDyRXYgCF5cj0Kt',
		'y' => 'AdymlHvOiLxXkEhayXQnNCvDX4h9htZaCJN34kfmC6pV5OhQHiraVySsUdaQkAgDPrwQrJmbnX9cwlGfP-HqHZR1',
	);
}

/**
 * Build a valid payload.
 *
 * @return array
 */
function make_payload() {
	$now = time();
	return array(
		'iss' => 'https://example.com',
		'sub' => 'user123',
		'aud' => 'test-client-id',
		'exp' => $now + 3600,
		'iat' => $now,
	);
}

/**
 * Build a signed token.
 *
 * @param string      $alg Algorithm.
 * @param string|null $kid Key ID.
 *
 * @return string
 */
function make_token( $alg = 'RS256', $kid = 'test-key-id' ) {
	global $private_pem;
	return JWT::encode( make_payload(), $private_pem, $alg, $kid );
}

/**
 * Build a valid back-channel logout token payload.
 *
 * @param array $overrides Claims to replace or add.
 *
 * @return array
 */
function make_logout_payload( $overrides = array() ) {
	$now = time();
	return array_merge(
		array(
			'iss'    => 'https://example.com',
			'sub'    => 'user123',
			'aud'    => 'test-client-id',
			'iat'    => $now,
			'exp'    => $now + 300,
			'jti'    => 'logout-jti-' . uniqid(),
			'events' => array( 'http://schemas.openid.net/event/backchannel-logout' => new stdClass() ),
		),
		$overrides
	);
}

/**
 * Build a signed back-channel logout token.
 *
 * @param array       $overrides Claims to replace or add.
 * @param string      $alg       Algorithm.
 * @param string|null $kid       Key ID.
 *
 * @return string
 */
function make_logout_token( $overrides = array(), $alg = 'RS256', $kid = 'test-key-id' ) {
	global $private_pem;
	return JWT::encode( make_logout_payload( $overrides ), $private_pem, $alg, $kid );
}

/**
 * Create a validator.
 *
 * @param string $jwks_uri  JWKS URI.
 * @param int    $cache_ttl Cache TTL.
 * @param object $logger    Logger.
 *
 * @return ICC_GG_Sign_In_OpenID_Connect_JWT_Validator
 */
function make_validator( $jwks_uri = 'https://example.com/jwks', $cache_ttl = 3600, $logger = null ) {
	if ( null === $logger ) {
		$logger = new ICC_GG_Sign_In_OpenID_Connect_Option_Logger();
	}
	return new ICC_GG_Sign_In_OpenID_Connect_JWT_Validator( $jwks_uri, 'test-client-id', 'https://example.com', $cache_ttl, false, $logger );
}

/**
 * Option name for a JWKS state.
 *
 * @param string $jwks_uri JWKS URI.
 *
 * @return string
 */
function state_option( $jwks_uri = 'https://example.com/jwks' ) {
	return 'openid_connect_generic_jwks_' . md5( $jwks_uri );
}

echo "JWKS validator:\n";

// 1. Unusable keys elsewhere in the set are skipped.
reset_storage();
$jwks = make_jwks();
$jwks['keys'][] = p521_jwk( 'p521-key' );
$enc_key = make_jwks()['keys'][0];
$enc_key['use'] = 'enc';
$enc_key['kid'] = 'enc-key';
$jwks['keys'][] = $enc_key;
queue_http( array( make_response( $jwks ) ) );
$result = make_validator()->validate_id_token( make_token() );
assert_same( 'user123', $result['sub'] ?? null, 'unusable keys are skipped and a valid token verifies' );

// 2. A token naming an unusable key reports why.
reset_storage();
queue_http( array( make_response( $jwks ) ) );
$result = make_validator()->validate_id_token( make_token( 'RS256', 'enc-key' ) );
assert_true( $result instanceof WP_Error, 'token with encryption-key kid fails' );
assert_same( 'jwt-verification-failed', $result->get_error_code(), 'encryption-key kid error code' );
assert_contains( 'enc-key', $result->get_error_message(), 'error names the skipped key' );
assert_contains( 'not a signature key', $result->get_error_message(), 'error gives the reason' );

reset_storage();
queue_http( array( make_response( $jwks ) ) );
$result = make_validator()->validate_id_token( make_token( 'RS256', 'p521-key' ) );
assert_true( $result instanceof WP_Error, 'token with P-521 kid fails' );
assert_contains( 'p521-key', $result->get_error_message(), 'error names the P-521 key' );
assert_contains( 'unsupported key type or curve', $result->get_error_message(), 'P-521 reason is reported' );

// 3. A token without kid verifies when only one usable key remains.
reset_storage();
queue_http( array( make_response( $jwks ) ) );
$result = make_validator()->validate_id_token( make_token( 'RS256', null ) );
assert_same( 'user123', $result['sub'] ?? null, 'token without kid uses the only usable key' );

// 4. Malformed JWKS entries count as a failed fetch and keep last good keys.
$malformed_bodies = array(
	'string entry' => array( 'keys' => array( 'x' ) ),
	'number entry' => array( 'keys' => array( 5 ) ),
	'RSA modulus array' => array(
		'keys' => array(
			array( 'kty' => 'RSA', 'kid' => 'odd', 'n' => array( 'a' ), 'e' => 'AQAB' ),
		),
	),
);
foreach ( $malformed_bodies as $label => $body ) {
	reset_storage();
	queue_http( array( make_response( make_jwks() ), make_response( $body ) ) );
	$validator = make_validator();
	$first = $validator->validate_id_token( make_token() );
	assert_true( is_array( $first ), "initial good JWKS verifies ({$label})" );
	$state = get_option( state_option() );
	$state['expires'] = time() - 1;
	update_option( state_option(), $state, false );
	$second = $validator->validate_id_token( make_token() );
	assert_true( is_array( $second ), "malformed {$label} keeps last good keys" );
	assert_same( 2, $GLOBALS['icc_test_http_requests'], "malformed {$label} triggers one refresh" );
	$state = get_option( state_option() );
	assert_same( 'test-key-id', $state['jwks']['keys'][0]['kid'], "malformed {$label} does not replace keys" );
	assert_same( 1, $state['failures'], "malformed {$label} counts as a failure" );
}

// 5. Last good keys keep working after a 403, and backoff uses RETRY_MIN_DELAY.
reset_storage();
queue_http( array( make_response( make_jwks() ), make_response( 'Forbidden', 403 ) ) );
$validator = make_validator();
assert_true( is_array( $validator->validate_id_token( make_token() ) ), 'initial fetch caches keys' );
$state = get_option( state_option() );
$state['expires'] = time() - 1;
update_option( state_option(), $state, false );
assert_true( is_array( $validator->validate_id_token( make_token() ) ), '403 refresh keeps last good keys' );
$retry_at = get_option( state_option() )['retry_at'];
assert_true( abs( $retry_at - ( time() + ICC_GG_Sign_In_OpenID_Connect_JWT_Validator::RETRY_MIN_DELAY ) ) <= 5, 'backoff with stored keys uses RETRY_MIN_DELAY' );
assert_true( is_array( $validator->validate_id_token( make_token() ) ), 'cached keys work during backoff' );
assert_same( 2, $GLOBALS['icc_test_http_requests'], 'no fetch during backoff' );

// 6. Without stored keys, retry after a minute and log the next retry.
reset_storage();
$logger = new ICC_GG_Sign_In_OpenID_Connect_Option_Logger();
queue_http( array( make_response( 'Forbidden', 403 ) ) );
$validator = make_validator( 'https://example.com/jwks', 3600, $logger );
$first = $validator->validate_id_token( make_token() );
$second = $validator->validate_id_token( make_token() );
assert_same( 'jwks-fetch-failed', $first->get_error_code(), 'failed fetch without keys returns error' );
assert_same( 'jwks-fetch-failed', $second->get_error_code(), 'second login during backoff fails' );
assert_same( 1, $GLOBALS['icc_test_http_requests'], 'backoff without keys makes one request' );
$retry_at = get_option( state_option() )['retry_at'];
assert_true( abs( $retry_at - ( time() + ICC_GG_Sign_In_OpenID_Connect_JWT_Validator::NO_KEYS_RETRY_DELAY ) ) <= 5, 'no-keys retry delay is 60 seconds' );
assert_contains( 'JWKS unavailable, next retry at', $logger->entries[1][0], 'backoff log includes next retry time' );

// 7. A failed fetch does not overwrite keys stored meanwhile by another request.
reset_storage();
$jwks = make_jwks();
$option_name = state_option();
queue_http( array( make_response( 'Forbidden', 403 ) ) );
// Prime the notoptions cache entry as get_option() does for a missing option,
// then model another process storing the keys directly while this fetch fails.
get_option( $option_name );
$GLOBALS['icc_test_options'][ $option_name ] = array(
	'jwks' => $jwks,
	'fetched' => time(),
	'expires' => time() + 3600,
	'failures' => 0,
	'retry_at' => 0,
);
$result = make_validator()->validate_id_token( make_token() );
assert_true( is_array( $result ), 'keys stored by another request verify the token' );
$state = get_option( $option_name );
assert_same( 0, $state['failures'], 'failed fetch keeps failures from the other request' );
assert_same( 0, $state['retry_at'], 'failed fetch keeps retry_at from the other request' );

// 8. An unknown kid refetches the JWKS once per interval.
reset_storage();
$old_jwks = make_jwks( true, 'old-key-id' );
$new_jwks = make_jwks();
queue_http( array( make_response( $old_jwks ), make_response( $new_jwks ), make_response( $new_jwks ) ) );
$validator = make_validator();
$first = $validator->validate_id_token( make_token( 'RS256', 'old-key-id' ) );
assert_true( is_array( $first ), 'old key verifies before rotation' );
$state = get_option( state_option() );
$state['fetched'] -= ICC_GG_Sign_In_OpenID_Connect_JWT_Validator::REFRESH_MIN_INTERVAL;
update_option( state_option(), $state, false );
$rotated = $validator->validate_id_token( make_token( 'RS256', 'test-key-id' ) );
assert_true( is_array( $rotated ), 'unknown kid triggers a refetch and verifies rotated key' );
assert_same( 2, $GLOBALS['icc_test_http_requests'], 'rotation fetch happened once' );
$unknown = $validator->validate_id_token( make_token( 'RS256', 'unknown-key-id' ) );
assert_same( 'jwt-verification-failed', $unknown->get_error_code(), 'unknown kid fails after rotation' );
assert_same( 2, $GLOBALS['icc_test_http_requests'], 'unknown kid does not refetch again within interval' );

// 9. Legacy transient keys are migrated as expired and used when a fetch fails.
reset_storage();
$transient_name = 'openid_connect_jwks_' . md5( 'https://example.com/jwks' );
set_transient( $transient_name, make_jwks(), 3600 );
queue_http( array( make_response( 'Forbidden', 403 ) ) );
$result = make_validator()->validate_id_token( make_token() );
assert_true( is_array( $result ), 'migrated transient keys verify token when fetch fails' );
assert_same( 1, $GLOBALS['icc_test_http_requests'], 'migrated keys still try a fresh fetch' );
assert_same( false, get_transient( $transient_name ), 'legacy transient is deleted' );
assert_same( 'test-key-id', get_option( state_option() )['jwks']['keys'][0]['kid'], 'migrated keys are stored in the option' );

// 10. Cache-Control max-age within bounds wins over the TTL setting.
reset_storage();
queue_http( array( make_response( make_jwks(), 200, array( 'Cache-Control' => 'public, max-age=7200, must-revalidate' ) ) ) );
$validator = make_validator();
assert_true( is_array( $validator->validate_id_token( make_token() ) ), 'max-age response verifies' );
assert_true( is_array( $validator->validate_id_token( make_token() ) ), 'second token uses cache' );
assert_same( 1, $GLOBALS['icc_test_http_requests'], 'max-age response fetched once' );
$expires = get_option( state_option() )['expires'];
assert_true( abs( $expires - ( time() + 7200 ) ) <= 5, 'max-age sets cache expiration' );

// 11. Saving settings resets retry waits but keeps stored keys.
reset_storage();
$name = state_option();
update_option(
	$name,
	array(
		'jwks' => make_jwks(),
		'fetched' => time() - 7200,
		'expires' => time() - 3600,
		'failures' => 3,
		'retry_at' => time() + 1200,
	),
	false
);
$GLOBALS['wpdb'] = new class() {
	public $options = 'wp_options';

	public function prepare( $query, $value ) {
		return $query;
	}

	public function esc_like( $value ) {
		return $value;
	}

	public function get_col( $query ) {
		global $icc_test_options;
		return array_values(
			array_filter(
				array_keys( $icc_test_options ),
				function ( $name ) {
					return 0 === strpos( $name, 'openid_connect_generic_jwks_' );
				}
			)
		);
	}
};
ICC_GG_Sign_In_OpenID_Connect_JWT_Validator::reset_retry_waits();
$state = get_option( $name );
assert_same( 0, $state['failures'], 'settings save resets failures' );
assert_same( 0, $state['retry_at'], 'settings save resets retry_at' );
assert_same( 'test-key-id', $state['jwks']['keys'][0]['kid'], 'settings save keeps stored keys' );

// 12. Algorithm confusion and alg:none tokens are rejected; alg-less RSA keys still work.
reset_storage();
$jwks_no_alg = make_jwks( false );
$validator = make_validator();
queue_http( array( make_response( $jwks_no_alg ) ) );
assert_true( is_array( $validator->validate_id_token( make_token() ) ), 'RS256 token verifies with alg-less RSA JWK' );

$hs_with_kid = JWT::encode( make_payload(), $public_pem, 'HS256', 'test-key-id' );
$hs_no_kid = JWT::encode( make_payload(), $public_pem, 'HS256', null );
$none_header = icc_b64url( json_encode( array( 'alg' => 'none', 'kid' => 'test-key-id' ) ) );
$none_no_kid_header = icc_b64url( json_encode( array( 'alg' => 'none' ) ) );
$none_payload = icc_b64url( json_encode( make_payload() ) );
$none_with_kid = $none_header . '.' . $none_payload . '.';
$none_no_kid = $none_no_kid_header . '.' . $none_payload . '.';

foreach ( array(
	'HS256 with kid' => $hs_with_kid,
	'HS256 without kid' => $hs_no_kid,
	'alg none with kid' => $none_with_kid,
	'alg none without kid' => $none_no_kid,
) as $label => $forged ) {
	reset_storage();
	queue_http( array( make_response( $jwks_no_alg ) ) );
	$result = make_validator()->validate_id_token( $forged );
	assert_true( $result instanceof WP_Error, "forged {$label} is rejected" );
	assert_same( 'jwt-verification-failed', $result->get_error_code(), "forged {$label} error code" );
}

// 13. Failed response logging keeps multibyte text intact and bounded.
$multibyte_bodies = array(
	'2 bytes, split after 1'     => array( 1023, 'é', 1023 ),
	'3 bytes, split after 2'     => array( 1022, '…', 1022 ),
	'4 bytes, split after 3'     => array( 1021, '😀', 1021 ),
	'3 bytes, ends at the limit' => array( 1021, '…', 1024 ),
	'4 bytes, ends at the limit' => array( 1020, '😀', 1024 ),
);
foreach ( $multibyte_bodies as $label => $case ) {
	reset_storage();
	$logger = new ICC_GG_Sign_In_OpenID_Connect_Option_Logger();
	queue_http( array( make_response( str_repeat( 'a', $case[0] ) . $case[1] . 'bbb', 403 ) ) );
	make_validator( 'https://example.com/jwks', 3600, $logger )->validate_id_token( make_token() );
	$logged_body = $logger->entries[0][0]['body'] ?? '';
	assert_same( $case[2], strlen( $logged_body ), "logged body length is correct ({$label})" );
	assert_true( 1 === preg_match( '//u', $logged_body ), "logged body is valid UTF-8 ({$label})" );
	assert_true( strlen( $logged_body ) <= ICC_GG_Sign_In_OpenID_Connect_JWT_Validator::LOGGED_BODY_LENGTH, "logged body is bounded ({$label})" );
}

// 14. Back-channel logout tokens are verified and their spec claims are enforced.
reset_storage();
queue_http( array( make_response( make_jwks() ) ) );
$logout = make_validator()->validate_logout_token( make_logout_token() );
assert_true( is_array( $logout ), 'valid logout token verifies' );
assert_same( 'user123', $logout['sub'] ?? null, 'valid logout token returns claims' );

$logout_rules = array(
	'missing-logout-event' => array( 'events' => array( 'other' => new stdClass() ) ),
	'missing-sub-and-sid' => array( 'sub' => null, 'sid' => null ),
	'unexpected-nonce'     => array( 'nonce' => 'n-1' ),
	'missing-jti'          => array( 'jti' => '' ),
	'invalid-sid'          => array( 'sid' => array( 'not-a-string' ) ),
	'invalid-sub'          => array( 'sub' => array( 'not-a-string' ) ),
);
foreach ( $logout_rules as $expected_code => $overrides ) {
	reset_storage();
	queue_http( array( make_response( make_jwks() ) ) );
	$result = make_validator()->validate_logout_token( make_logout_token( $overrides ) );
	assert_true( $result instanceof WP_Error, "logout token rule {$expected_code} fails" );
	assert_same( $expected_code, $result->get_error_code(), "logout token rule {$expected_code} error code" );
}

// A logout token with only a sid and no sub is valid.
reset_storage();
queue_http( array( make_response( make_jwks() ) ) );
$sid_only = make_validator()->validate_logout_token( make_logout_token( array( 'sub' => null, 'sid' => 'sid-1' ) ) );
assert_same( 'sid-1', $sid_only['sid'] ?? null, 'logout token with only a sid verifies' );

// A value that isn't a signed JWT is refused before fetching keys.
reset_storage();
$before = $GLOBALS['icc_test_http_requests'];
$result = make_validator()->validate_logout_token( 'not-a-jwt' );
assert_same( 'invalid-logout-token', $result->get_error_code(), 'malformed logout token is refused' );
assert_same( $before, $GLOBALS['icc_test_http_requests'], 'malformed logout token fetches no keys' );

$no_alg_header = icc_b64url( json_encode( array( 'alg' => 'none' ) ) );
$none_logout = $no_alg_header . '.' . icc_b64url( json_encode( make_logout_payload() ) ) . '.';
reset_storage();
queue_http( array( make_response( make_jwks() ) ) );
$result = make_validator()->validate_logout_token( $none_logout );
assert_same( 'jwt-verification-failed', $result->get_error_code(), 'alg:none logout token is rejected' );

// A logout token needs an issuer to validate against.
reset_storage();
$no_issuer = new ICC_GG_Sign_In_OpenID_Connect_JWT_Validator( 'https://example.com/jwks', 'test-client-id', '', 3600, false, new ICC_GG_Sign_In_OpenID_Connect_Option_Logger() );
$result = $no_issuer->validate_logout_token( make_logout_token() );
assert_same( 'issuer-not-configured', $result->get_error_code(), 'logout token without configured issuer fails' );

// 15. Logout tokens refuse keys past their cache lifetime, unlike ID tokens.
reset_storage();
$jwks = make_jwks();
queue_http( array( make_response( $jwks ) ) );
$validator = make_validator();
assert_true( is_array( $validator->validate_id_token( make_token() ) ), 'initial fetch caches keys for logout check' );
$state = get_option( state_option() );
$state['expires'] = time() - 1;
$state['retry_at'] = time() + 3600;
update_option( state_option(), $state, false );
assert_true( is_array( $validator->validate_id_token( make_token() ) ), 'ID token may still use expired stored keys during backoff' );
$result = $validator->validate_logout_token( make_logout_token() );
assert_same( 'jwks-keys-expired', $result->get_error_code(), 'logout token refuses expired keys during backoff' );

// A forged HS256 logout token using the public key as secret is rejected.
reset_storage();
queue_http( array( make_response( make_jwks( false ) ) ) );
$hs_logout = JWT::encode( make_logout_payload(), $public_pem, 'HS256', 'test-key-id' );
$result = make_validator()->validate_logout_token( $hs_logout );
assert_same( 'jwt-verification-failed', $result->get_error_code(), 'HS256 logout token is rejected' );

if ( $failures > 0 ) {
	echo "\n{$failures} assertion(s) failed.\n";
	exit( 1 );
}

echo "\nAll JWKS validator assertions passed.\n";
