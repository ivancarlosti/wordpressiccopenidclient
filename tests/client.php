#!/usr/bin/env php
<?php
/**
 * Regression tests for ICC_GG_Sign_In_OpenID_Connect_Client ID token handling.
 *
 * Covers:
 * - an empty JWKS URI reads the ID token without a signature check and logs
 *   that it relies on HTTPS to the token endpoint;
 * - a configured JWKS URI whose keys cannot be fetched fails the login instead
 *   of skipping the signature check.
 *
 * Runs without WordPress: the handful of core functions and collaborator
 * classes used by these methods are stubbed below.
 *
 * Usage: php tests/client.php
 *
 * @package ICC_GG_Sign_In_OpenID_Connect
 */

// phpcs:disable

$GLOBALS['failures'] = 0;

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

// phpcs:disable WordPress.Functions -- Test doubles for WordPress and collaborator classes.

class WP_Error {
	private $code;
	private $message;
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

function __( $text, $domain = null ) {
	return $text;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

class ICC_GG_Sign_In_OpenID_Connect_Option_Logger {
	public $entries = array();

	public function log( $data, $type = null ) {
		$this->entries[] = array( $data, $type );
		return true;
	}
}

class ICC_GG_Sign_In_OpenID_Connect_JWT_Validator {
	public function __construct( $endpoint_jwks, $client_id, $issuer, $jwks_cache_ttl, $allow_internal_idp, $logger ) {}

	public function validate_id_token( $id_token ) {
		return $GLOBALS['icc_test_validator_result'];
	}
}

// phpcs:enable WordPress.Functions

require_once __DIR__ . '/../includes/icc-gg-sign-in-openid-connect-client.php';

/**
 * Encode a string as base64url.
 *
 * @param string $data Data.
 *
 * @return string
 */
function icc_b64url( $data ) {
	return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
}

/**
 * Create a client for the given JWKS URI.
 *
 * @param string                                    $endpoint_jwks JWKS URI.
 * @param ICC_GG_Sign_In_OpenID_Connect_Option_Logger $logger        Logger.
 *
 * @return ICC_GG_Sign_In_OpenID_Connect_Client
 */
function make_client( $endpoint_jwks, $logger ) {
	return new ICC_GG_Sign_In_OpenID_Connect_Client(
		'client-id',
		'client-secret',
		'openid',
		'https://idp.example.com/login',
		'https://idp.example.com/userinfo',
		'https://idp.example.com/token',
		'https://example.test/callback',
		'',
		$endpoint_jwks,
		'https://idp.example.com',
		3600,
		180,
		false,
		$logger
	);
}

$header  = icc_b64url( json_encode( array( 'alg' => 'RS256', 'kid' => 'a' ) ) );
$claims  = icc_b64url( json_encode( array( 'sub' => '123' ) ) );
$id_token = $header . '.' . $claims . '.signature';

echo "Client ID token handling:\n";

// 1. Without a JWKS URI the ID token is read without a signature check, and the log explains what that relies on.
$logger = new ICC_GG_Sign_In_OpenID_Connect_Option_Logger();
$claim = make_client( '', $logger )->get_id_token_claim( array( 'id_token' => $id_token ) );
assert_same( array( 'sub' => '123' ), $claim, 'empty JWKS URI decodes the ID token claims' );
assert_same( 'jwks-not-configured-insecure', $logger->entries[0][1] ?? null, 'empty JWKS URI logs the insecure fallback' );
assert_contains( 'signatures are not verified', $logger->entries[0][0] ?? '', 'log says signatures are not verified' );
assert_contains( 'HTTPS connection to the token endpoint', $logger->entries[0][0] ?? '', 'log explains HTTPS reliance' );

// 2. With a JWKS URI whose keys can't be fetched, the login fails instead of skipping the signature check.
$GLOBALS['icc_test_validator_result'] = new WP_Error( 'jwks-fetch-failed', 'Timed out' );
$logger = new ICC_GG_Sign_In_OpenID_Connect_Option_Logger();
$claim = make_client( 'https://idp.example.com/unreachable-jwks.json', $logger )->get_id_token_claim( array( 'id_token' => $id_token ) );
assert_true( $claim instanceof WP_Error, 'unreachable JWKS URI fails the login' );
assert_same( 'jwks-fetch-failed', $claim->get_error_code(), 'validator error is propagated' );
assert_same( 'jwt-validation-failed', $logger->entries[0][1] ?? null, 'JWKS validation failure is logged' );

if ( $failures > 0 ) {
	echo "\n{$failures} assertion(s) failed.\n";
	exit( 1 );
}

echo "\nAll client assertions passed.\n";
