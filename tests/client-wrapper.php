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

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', true );
}
$GLOBALS['icc_test_environment_type'] = 'production';
$GLOBALS['icc_test_user_meta'] = array();
$GLOBALS['icc_test_user_options'] = array();
$GLOBALS['icc_test_transients'] = array();
$GLOBALS['icc_test_users'] = array();
$GLOBALS['icc_test_identity_map'] = array();
$GLOBALS['icc_test_hooks_fired'] = array();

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

function __( $text, $domain = null ) {
	return $text;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function apply_filters( $hook, $value ) {
	return $value;
}

function do_action( $hook ) {
	$GLOBALS['icc_test_hooks_fired'][] = array( $hook, array_slice( func_get_args(), 1 ) );
}

function get_transient( $name ) {
	return isset( $GLOBALS['icc_test_transients'][ $name ] ) ? $GLOBALS['icc_test_transients'][ $name ]['value'] : false;
}

function set_transient( $name, $value, $ttl = 0 ) {
	$GLOBALS['icc_test_transients'][ $name ] = array(
		'value'   => $value,
		'expires' => time() + $ttl,
	);
	return true;
}

function update_user_option( $user_id, $option_name, $value = false, $global = false ) {
	$GLOBALS['icc_test_user_options'][ $user_id ][ $option_name ] = $value;
	return true;
}

function get_user_option( $option_name, $user_id = 0 ) {
	return $GLOBALS['icc_test_user_options'][ $user_id ][ $option_name ] ?? false;
}

function get_user_meta( $user_id, $key = '', $single = false ) {
	$value = $GLOBALS['icc_test_user_meta'][ $user_id ][ $key ] ?? null;
	return $value;
}

function update_user_meta( $user_id, $key, $value ) {
	$GLOBALS['icc_test_user_meta'][ $user_id ][ $key ] = $value;
	return true;
}

function get_userdata( $user_id ) {
	return $GLOBALS['icc_test_users'][ (int) $user_id ] ?? false;
}

function get_user_by( $field, $value ) {
	if ( 'id' === $field ) {
		return $GLOBALS['icc_test_users'][ (int) $value ] ?? false;
	}
	foreach ( $GLOBALS['icc_test_users'] as $user ) {
		if ( 'login' === $field && $user->user_login === $value ) {
			return $user;
		}
		if ( 'email' === $field && ( $user->user_email ?? '' ) === $value ) {
			return $user;
		}
	}
	return false;
}

function get_users( $args = array() ) {
	$value = $args['meta_query'][0]['value'] ?? '';
	$ids = array();
	foreach ( $GLOBALS['icc_test_user_meta'] as $user_id => $meta ) {
		if ( ! empty( $meta['session_tokens'] ) && false !== strpos( json_encode( $meta['session_tokens'] ), $value ) ) {
			$ids[] = $user_id;
		}
	}
	sort( $ids );
	return $ids;
}

function wp_set_auth_cookie( $user_id, $remember = false, $secure = '', $token = '' ) {}

function home_url( $path = '' ) {
	return 'https://example.test' . $path;
}

function site_url( $path = '' ) {
	return 'https://example.test' . $path;
}

function wp_parse_url( $url, $component = -1 ) {
	return -1 === $component ? parse_url( $url ) : parse_url( $url, $component );
}

function wp_get_environment_type() {
	return $GLOBALS['icc_test_environment_type'];
}

class WP_User {
	public $ID;
	public $user_login;
	public $user_email;
	public $roles = array();

	public function __construct( $id, $login = 'user', $roles = array() ) {
		$this->ID = $id;
		$this->user_login = $login;
		$this->roles = $roles;
	}
}

class WP_Session_Tokens {
	public static $instances = array();

	public static function get_instance( $user_id ) {
		if ( ! isset( self::$instances[ $user_id ] ) ) {
			self::$instances[ $user_id ] = new WP_User_Meta_Session_Tokens( $user_id );
		}
		return self::$instances[ $user_id ];
	}
}

class WP_User_Meta_Session_Tokens extends WP_Session_Tokens {
	private $user_id;

	public function __construct( $user_id ) {
		$this->user_id = $user_id;
	}

	private function tokens() {
		$tokens = get_user_meta( $this->user_id, 'session_tokens', true );
		return is_array( $tokens ) ? $tokens : array();
	}

	private function save( $tokens ) {
		update_user_meta( $this->user_id, 'session_tokens', $tokens );
	}

	public function create( $expiration ) {
		$token = 'token-' . count( $this->tokens() ) . '-' . uniqid();
		$tokens = $this->tokens();
		$tokens[ $token ] = array( 'expiration' => $expiration );
		$this->save( $tokens );
		return $token;
	}

	public function get( $token ) {
		$tokens = $this->tokens();
		return $tokens[ $token ] ?? array();
	}

	public function update( $token, $session ) {
		$tokens = $this->tokens();
		$tokens[ $token ] = $session;
		$this->save( $tokens );
	}

	public function get_all() {
		return $this->tokens();
	}

	public function destroy_all() {
		$this->save( array() );
	}
}

class ICC_GG_Sign_In_OpenID_Connect_JWT_Validator {
	const ALLOWED_CLOCK_SKEW = 60;
}

class ICC_GG_Sign_In_OpenID_Connect_Client {
	public $logout_claims = null;

	public function validate_logout_token( $logout_token ) {
		return $this->logout_claims;
	}
}

class ICC_GG_Sign_In_OpenID_Connect_Option_Settings {
	public $token_refresh_enable = true;
	public $login_type = 'button';
	public $redirect_user_back = false;
	public $endpoint_end_session = '';
	public $backchannel_logout = false;
	public $http_request_timeout = '';
	public $no_sslverify = false;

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

/**
 * A client wrapper whose identity lookup reads the test map.
 */
class Test_Client_Wrapper extends ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper {
	public function get_user_by_identity( $subject_identity ) {
		return $GLOBALS['icc_test_identity_map'][ (string) $subject_identity ] ?? false;
	}
}

/**
 * Reset the storage used by the back-channel logout tests.
 *
 * @return void
 */
function reset_backchannel_storage() {
	$GLOBALS['icc_test_user_meta'] = array();
	$GLOBALS['icc_test_user_options'] = array();
	$GLOBALS['icc_test_transients'] = array();
	$GLOBALS['icc_test_users'] = array();
	$GLOBALS['icc_test_identity_map'] = array();
	$GLOBALS['icc_test_hooks_fired'] = array();
	WP_Session_Tokens::$instances = array();
}

/**
 * Create a user with sessions carrying identity provider session IDs.
 *
 * @param int   $user_id The user ID.
 * @param array $sids    Session IDs to store, one per session.
 *
 * @return WP_User_Meta_Session_Tokens
 */
function create_user_with_sessions( $user_id, $sids ) {
	$user = new WP_User( $user_id, 'linked-user-' . $user_id );
	$GLOBALS['icc_test_users'][ $user_id ] = $user;
	$manager = WP_Session_Tokens::get_instance( $user_id );
	foreach ( $sids as $sid ) {
		$token = $manager->create( time() + HOUR_IN_SECONDS );
		$session = $manager->get( $token );
		$session[ ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper::SESSION_ID_KEY ] = $sid;
		$manager->update( $token, $session );
	}
	return $manager;
}

/**
 * Create a client wrapper for a back-channel logout test.
 *
 * @param array|WP_Error $claims The claims returned by the client.
 *
 * @return ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper
 */
function make_backchannel_wrapper( $claims ) {
	$client = new ICC_GG_Sign_In_OpenID_Connect_Client();
	$client->logout_claims = $claims;
	return new Test_Client_Wrapper(
		$client,
		new ICC_GG_Sign_In_OpenID_Connect_Option_Settings( array( 'backchannel_logout' => true ) ),
		new ICC_GG_Sign_In_OpenID_Connect_Option_Logger()
	);
}

echo "\nBack-channel logout:\n";

// 4. A logout token with a sid ends only that session.
reset_backchannel_storage();
$manager = create_user_with_sessions( 1, array( 'sid-one', 'sid-two' ) );
$GLOBALS['icc_test_identity_map']['idp-user-1'] = $GLOBALS['icc_test_users'][1];
$claims = array(
	'jti' => 'jti-sid',
	'exp' => time() + 300,
	'sub' => 'idp-user-1',
	'sid' => 'sid-one',
);
assert_same( true, make_backchannel_wrapper( $claims )->backchannel_logout( 'token' ), 'sid logout succeeds' );
assert_same(
	array( 'sid-two' ),
	array_values( array_column( $manager->get_all(), ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper::SESSION_ID_KEY ) ),
	'sid logout ends only the matching session'
);

// 5. A logout token with only a sub ends all sessions and fires the local action.
reset_backchannel_storage();
$manager = create_user_with_sessions( 2, array( 'sid-a', 'sid-b' ) );
$GLOBALS['icc_test_identity_map']['idp-user-2'] = $GLOBALS['icc_test_users'][2];
$claims = array(
	'jti' => 'jti-sub',
	'exp' => time() + 300,
	'sub' => 'idp-user-2',
);
assert_same( true, make_backchannel_wrapper( $claims )->backchannel_logout( 'token' ), 'sub logout succeeds' );
assert_same( array(), $manager->get_all(), 'sub logout ends all sessions' );
$hook = end( $GLOBALS['icc_test_hooks_fired'] );
assert_same( 'icc_gg_sign_in_openid_connect_backchannel_logout', $hook[0] ?? null, 'back-channel logout action fires' );
assert_same( 2, $hook[1][0]->ID ?? null, 'action receives the logged out user' );

// 6. A sid-only token finds the user by an exact session ID, skipping text-only matches.
reset_backchannel_storage();
$other_manager = create_user_with_sessions( 3, array() );
$other_token = $other_manager->create( time() + HOUR_IN_SECONDS );
$other_session = $other_manager->get( $other_token );
$other_session['ua'] = 'x"sid-two"y';
$other_manager->update( $other_token, $other_session );
$manager = create_user_with_sessions( 4, array( 'sid-one', 'sid-two' ) );
$claims = array(
	'jti' => 'jti-sid-only',
	'exp' => time() + 300,
	'sid' => 'sid-two',
);
assert_same( true, make_backchannel_wrapper( $claims )->backchannel_logout( 'token' ), 'sid-only logout succeeds' );
assert_same(
	array( 'sid-one' ),
	array_values( array_column( $manager->get_all(), ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper::SESSION_ID_KEY ) ),
	'sid-only logout ends only the exact session'
);
assert_same( 1, count( $other_manager->get_all() ), 'user whose session text contains the sid is left alone' );

// 7. Replayed and invalid tokens are rejected; the callback hides details.
reset_backchannel_storage();
$claims = array(
	'jti' => 'jti-replay',
	'exp' => time() + 300,
	'sub' => 'nobody',
);
$wrapper = make_backchannel_wrapper( $claims );
assert_same( true, $wrapper->backchannel_logout( 'token' ), 'unknown user is a valid logout' );
$replayed = $wrapper->backchannel_logout( 'token' );
assert_same( 'logout-token-replayed', $replayed->get_error_code(), 'replayed logout token is rejected' );
$transient = $GLOBALS['icc_test_transients'][ 'icc-gg-sign-in-openid-connect-logout-' . md5( 'jti-replay' ) ] ?? null;
assert_true( null !== $transient && $transient['expires'] >= time() + 300 + ICC_GG_Sign_In_OpenID_Connect_JWT_Validator::ALLOWED_CLOCK_SKEW - 5, 'replay transient covers token lifetime and clock skew' );

list( $status, $body ) = make_backchannel_wrapper(
	array(
		'jti' => 'jti-callback',
		'exp' => time() + 300,
		'sub' => 'nobody-here',
	)
)->get_backchannel_logout_response( 'token' );
assert_same( 200, $status, 'valid logout token returns 200' );
list( $status, $body ) = make_backchannel_wrapper( new WP_Error( 'jwks-keys-expired', 'Internal detail.' ) )->get_backchannel_logout_response( 'token' );
assert_same( 400, $status, 'invalid logout token returns 400' );
assert_same( 'invalid_request', $body['error'] ?? null, 'invalid logout token returns generic error' );
assert_true( false === strpos( json_encode( $body ), 'Internal detail' ), 'invalid logout response hides details' );

// 8. The identity provider session ID is stored in the WordPress session at login.
reset_backchannel_storage();
$user = new WP_User( 5, 'login-user' );
$GLOBALS['icc_test_users'][5] = $user;
$login_wrapper = new ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper(
	new ICC_GG_Sign_In_OpenID_Connect_Client(),
	new ICC_GG_Sign_In_OpenID_Connect_Option_Settings(),
	new ICC_GG_Sign_In_OpenID_Connect_Option_Logger()
);
$login_wrapper->login_user( $user, array( 'expires_in' => 3600 ), array( 'sid' => 'sid-at-login' ), array(), 'idp-user-5' );
$sessions = WP_Session_Tokens::get_instance( 5 )->get_all();
$session = end( $sessions );
assert_same( 'sid-at-login', $session[ ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper::SESSION_ID_KEY ] ?? null, 'login stores sid in the session' );

echo "\nWooCommerce logout redirect:\n";

// 9. A WooCommerce logout passes through the end session endpoint after the user logged out.
reset_backchannel_storage();
$user = new WP_User( 6, 'woo-user' );
$GLOBALS['icc_test_users'][6] = $user;
$GLOBALS['icc_test_user_options'][6]['icc-gg-sign-in-openid-connect-last-token-response'] = array( 'id_token' => 'id-token-1' );
$woo_wrapper = new ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper(
	new ICC_GG_Sign_In_OpenID_Connect_Client(),
	new ICC_GG_Sign_In_OpenID_Connect_Option_Settings( array( 'endpoint_end_session' => 'https://idp.example.com/logout' ) ),
	new ICC_GG_Sign_In_OpenID_Connect_Option_Logger()
);
$account = home_url( '/my-account/' );
assert_same( $account, $woo_wrapper->get_woocommerce_end_session_logout_redirect_url( $account ), 'logout links built before logging out are left alone' );
$woo_wrapper->remember_logged_out_user( 6 );
assert_same(
	'https://idp.example.com/logout?id_token_hint=id-token-1&post_logout_redirect_uri=' . urlencode( $account ),
	$woo_wrapper->get_woocommerce_end_session_logout_redirect_url( $account ),
	'WooCommerce logout redirects through the end session endpoint'
);

// A user who did not log in with OpenID Connect is left alone.
reset_backchannel_storage();
$GLOBALS['icc_test_users'][7] = new WP_User( 7, 'normal-user' );
$woo_wrapper->remember_logged_out_user( 7 );
assert_same( $account, $woo_wrapper->get_woocommerce_end_session_logout_redirect_url( $account ), 'non-OpenID Connect WooCommerce logout is unchanged' );

echo "\nSSL verify bypass:\n";

// 10. Disable SSL Verify only takes effect in local development with WP_DEBUG on.
$allowed = new ReflectionMethod( ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper::class, 'is_ssl_verify_bypass_allowed' );
$allowed->setAccessible( true );
foreach ( array(
	'local with debug'        => array( 'local', true, true ),
	'local without debug'     => array( 'local', false, false ),
	'development with debug'  => array( 'development', true, false ),
	'staging with debug'      => array( 'staging', true, false ),
	'production with debug'   => array( 'production', true, false ),
) as $label => $case ) {
	assert_same( $case[2], $allowed->invoke( null, $case[0], $case[1] ), "SSL bypass {$label}" );
}

$GLOBALS['icc_test_environment_type'] = 'production';
$ssl_wrapper = make_wrapper( new ICC_GG_Sign_In_OpenID_Connect_Option_Settings( array( 'no_sslverify' => 1 ) ) );
$request = $ssl_wrapper->alter_request( array(), 'get-authentication-token' );
assert_true( ! array_key_exists( 'sslverify', $request ), 'outgoing request keeps TLS verification outside local development' );

$GLOBALS['icc_test_environment_type'] = 'local';
$request = $ssl_wrapper->alter_request( array(), 'get-authentication-token' );
assert_same( false, $request['sslverify'] ?? null, 'outgoing request disables TLS verification only in local development with debug' );

if ( $failures > 0 ) {
	echo "\n{$failures} assertion(s) failed.\n";
	exit( 1 );
}

echo "\nAll client wrapper assertions passed.\n";
