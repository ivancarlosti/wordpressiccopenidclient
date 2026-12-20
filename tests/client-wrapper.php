#!/usr/bin/env php
<?php
/**
 * Regression tests for ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper claim
 * formatting and refresh token handling.
 *
 * Covers:
 * - a list claim such as Azure AD B2C's "emails" formats as its first value;
 * - an empty list, list of lists and object count as missing claims;
 * - a refresh response without a refresh token keeps the stored one, while a
 *   new refresh token replaces it.
 *
 * Runs without WordPress: the handful of core functions and collaborator
 * classes used by these methods are stubbed below.
 *
 * Usage: php tests/client-wrapper.php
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

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

class ICC_GG_Sign_In_OpenID_Connect_Client {}

class ICC_GG_Sign_In_OpenID_Connect_Option_Settings {
	public $token_refresh_enable = true;

	public function __construct( $values = array() ) {
		foreach ( $values as $key => $value ) {
			$this->$key = $value;
		}
	}
}

class ICC_GG_Sign_In_OpenID_Connect_Option_Logger {
	public function log( $data, $type = null ) {
		return true;
	}
}

class Session_Manager_Stub {
	public $sessions = array();

	public function get( $token ) {
		return $this->sessions[ $token ] ?? array();
	}

	public function update( $token, $session ) {
		$this->sessions[ $token ] = $session;
	}
}

// phpcs:enable WordPress.Functions

require_once __DIR__ . '/../includes/icc-gg-sign-in-openid-connect-client-wrapper.php';

/**
 * Create a wrapper with the given settings.
 *
 * @param ICC_GG_Sign_In_OpenID_Connect_Option_Settings $settings Settings.
 *
 * @return ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper
 */
function make_wrapper( $settings ) {
	return new ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper(
		new ICC_GG_Sign_In_OpenID_Connect_Client(),
		$settings,
		new ICC_GG_Sign_In_OpenID_Connect_Option_Logger()
	);
}

/**
 * Format a string using a private wrapper method.
 *
 * @param ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper $wrapper Wrapper.
 * @param string                                       $format  Format.
 * @param array                                        $claim   User claim.
 *
 * @return string|WP_Error
 */
function format_claim( $wrapper, $format, $claim ) {
	$method = new ReflectionMethod( $wrapper, 'format_string_with_claim' );
	$method->setAccessible( true );
	return $method->invoke( $wrapper, $format, $claim, true );
}

echo "Client wrapper:\n";

$wrapper = make_wrapper( new ICC_GG_Sign_In_OpenID_Connect_Option_Settings() );

// 1. List claims format as their first value.
$claim = array( 'emails' => array( 'b2c@example.com', 'other@example.com' ) );
assert_same( 'b2c@example.com', format_claim( $wrapper, '{emails}', $claim ), 'list claim formats as first value' );

// 2. Other arrays and non-strings count as missing.
foreach ( array(
	'empty list' => array(),
	'list of lists' => array( array( 'b2c@example.com' ) ),
	'object' => array( 'primary' => 'b2c@example.com' ),
) as $label => $value ) {
	$result = format_claim( $wrapper, '{emails}', array( 'emails' => $value ) );
	assert_true( $result instanceof WP_Error, "{$label} counts as missing claim" );
	assert_same( 'incomplete-user-claim', $result->get_error_code(), "{$label} error code" );
}

// A normal string claim still works.
assert_same(
	'b2c@example.com',
	format_claim( $wrapper, '{emails}', array( 'emails' => 'b2c@example.com' ) ),
	'string claim still formats'
);

// 3. A refresh response without a refresh token keeps the stored one.
$manager = new Session_Manager_Stub();
$token = 'session-token';
$wrapper->save_refresh_token(
	$manager,
	$token,
	array(
		'access_token' => 'first-access-token',
		'refresh_token' => 'first-refresh-token',
	)
);
assert_same(
	'first-refresh-token',
	$manager->get( $token )[ ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ]['refresh_token'],
	'initial refresh token is stored'
);

$wrapper->save_refresh_token( $manager, $token, array( 'access_token' => 'second-access-token' ) );
assert_same(
	'first-refresh-token',
	$manager->get( $token )[ ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ]['refresh_token'],
	'refresh response without refresh_token keeps the stored one'
);

$wrapper->save_refresh_token(
	$manager,
	$token,
	array(
		'access_token' => 'third-access-token',
		'refresh_token' => '',
	)
);
assert_same(
	'first-refresh-token',
	$manager->get( $token )[ ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ]['refresh_token'],
	'refresh response with empty refresh_token keeps the stored one'
);

$wrapper->save_refresh_token(
	$manager,
	$token,
	array(
		'access_token' => 'fourth-access-token',
		'refresh_token' => 'second-refresh-token',
	)
);
assert_same(
	'second-refresh-token',
	$manager->get( $token )[ ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ]['refresh_token'],
	'new refresh token replaces the stored one'
);

if ( $failures > 0 ) {
	echo "\n{$failures} assertion(s) failed.\n";
	exit( 1 );
}

echo "\nAll client wrapper assertions passed.\n";
