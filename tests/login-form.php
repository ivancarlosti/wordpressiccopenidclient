#!/usr/bin/env php
<?php
/**
 * Regression tests for ICC_GG_Sign_In_OpenID_Connect_Login_Form.
 *
 * Covers:
 * - Password Login blocking by linked identity and by roles, without revealing
 *   whether the supplied password was correct;
 * - Application Password exemption applying only to the login that used one;
 * - password reset blocking;
 * - WooCommerce login button and auto-login hook registration, logout redirect
 *   and safe auto-login redirect target handling.
 *
 * Runs without WordPress: the handful of core functions used by the login form
 * are stubbed below.
 *
 * Usage: php tests/login-form.php
 *
 * @package ICC_GG_Sign_In_OpenID_Connect
 */

// phpcs:disable

$GLOBALS['failures'] = 0;
$GLOBALS['icc_test_actions'] = array();
$GLOBALS['icc_test_filters'] = array();
$GLOBALS['icc_test_users'] = array();
$GLOBALS['icc_test_user_options'] = array();
$GLOBALS['icc_test_woocommerce'] = array(
	'account_page' => true,
	'endpoint'     => '',
);
$GLOBALS['icc_test_options'] = array();
$GLOBALS['pagenow'] = 'index.php';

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
 * Add a hook callback to a store.
 *
 * @param array  $store  Store.
 * @param string $hook   Hook name.
 * @param mixed  $cb     Callback.
 * @param int    $prio   Priority.
 * @param int    $args   Accepted args.
 *
 * @return void
 */
function icc_add_hook( &$store, $hook, $cb, $prio, $args ) {
	$store[ $hook ][ $prio ][] = array( $cb, $args );
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	icc_add_hook( $GLOBALS['icc_test_actions'], $hook, $callback, $priority, $args );
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	icc_add_hook( $GLOBALS['icc_test_filters'], $hook, $callback, $priority, $args );
}

function add_shortcode( $tag, $callback ) {}

function has_action( $hook ) {
	return ! empty( $GLOBALS['icc_test_actions'][ $hook ] );
}

function has_filter( $hook ) {
	return ! empty( $GLOBALS['icc_test_filters'][ $hook ] );
}

function remove_action( $hook, $callback, $priority = 10 ) {}

function apply_filters( $hook, $value ) {
	$args = func_get_args();
	if ( empty( $GLOBALS['icc_test_filters'][ $hook ] ) ) {
		return $value;
	}
	$callbacks = $GLOBALS['icc_test_filters'][ $hook ];
	ksort( $callbacks );
	foreach ( $callbacks as $registered ) {
		foreach ( $registered as $entry ) {
			$call_args = array_slice( $args, 1, $entry[1] );
			$value = call_user_func_array( $entry[0], $call_args );
		}
	}
	return $value;
}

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

class WP_User {
	public $ID;
	public $user_login;
	public $user_email;
	public $roles = array();

	public function __construct( $id, $login = 'user', $roles = array(), $email = '' ) {
		$this->ID = $id;
		$this->user_login = $login;
		$this->roles = $roles;
		$this->user_email = $email ? $email : $login . '@example.com';
	}
}

function __( $text, $domain = null ) {
	return $text;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html__( $text, $domain = null ) {
	return esc_html( $text );
}

function esc_html_e( $text, $domain = null ) {
	echo esc_html( $text );
}

function wp_kses_post( $html ) {
	return $html;
}

function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['icc_test_users'] as $user ) {
		if ( 'login' === $field && $user->user_login === $value ) {
			return $user;
		}
		if ( 'email' === $field && $user->user_email === $value ) {
			return $user;
		}
		if ( 'id' === $field && $user->ID === (int) $value ) {
			return $user;
		}
	}
	return false;
}

function get_userdata( $user_id ) {
	return get_user_by( 'id', $user_id );
}

function get_user_option( $option, $user_id = 0 ) {
	return $GLOBALS['icc_test_user_options'][ $user_id ][ $option ] ?? false;
}

function is_email( $value ) {
	return false !== filter_var( $value, FILTER_VALIDATE_EMAIL );
}

function get_option( $name, $default = false ) {
	return $GLOBALS['icc_test_options'][ $name ] ?? $default;
}

function is_user_logged_in() {
	return ! empty( $GLOBALS['icc_test_logged_in'] );
}

function is_account_page() {
	return $GLOBALS['icc_test_woocommerce']['account_page'];
}

function is_wc_endpoint_url( $endpoint = false ) {
	return $endpoint === $GLOBALS['icc_test_woocommerce']['endpoint'];
}

function wc_get_page_permalink( $page ) {
	return 'myaccount' === $page ? home_url( '/my-account/' ) : home_url( '/' );
}

if ( ! getenv( 'ICC_TEST_NO_WOOCOMMERCE' ) ) {
	function wc_get_checkout_url() {
		return home_url( '/checkout/' );
	}
}

function home_url( $path = '' ) {
	return 'https://example.test' . $path;
}

function get_permalink() {
	return home_url( '/my-account/' );
}

function wp_validate_redirect( $location, $default = '' ) {
	$host = parse_url( $location, PHP_URL_HOST );
	return $host === 'example.test' ? $location : $default;
}

function esc_url_raw( $url ) {
	return $url;
}

function wp_unslash( $value ) {
	return $value;
}

function urlencode_deep( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'urlencode_deep', $value );
	}
	return urlencode( $value );
}

function add_query_arg( $args, $url = '' ) {
	$separator = false === strpos( $url, '?' ) ? '?' : '&';
	return $url . $separator . http_build_query( $args );
}

function trailingslashit( $value ) {
	return rtrim( $value, '/' ) . '/';
}

function wp_redirect( $location ) {
	throw new RuntimeException( $location );
}

class ICC_GG_Sign_In_OpenID_Connect_Client {}

class ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper {
	public $redirect_to = '';

	public function get_redirect_to() {
		return $this->redirect_to;
	}

	public function get_authentication_url( $atts = array() ) {
		return 'https://idp.example.test/authorize?redirect_to=' . rawurlencode( $atts['redirect_to'] ?? '' );
	}
}

class ICC_GG_Sign_In_OpenID_Connect_Settings_Stub {
	private $values;

	public function __construct( $values = array() ) {
		$this->values = array_merge(
			array(
				'woocommerce_login'    => '',
				'password_login'       => '',
				'password_login_roles' => array(),
				'login_button_text'    => '',
				'login_button_logo'    => 0,
				'login_type'           => 'button',
				'endpoint_login'       => '',
				'scope'                => '',
				'client_id'            => '',
				'acr_values'           => '',
				'endpoint_end_session' => '',
			),
			$values
		);
	}

	public function __get( $key ) {
		return $this->values[ $key ] ?? null;
	}

	public function __isset( $key ) {
		return isset( $this->values[ $key ] );
	}
}

// phpcs:enable WordPress.Functions

require_once __DIR__ . '/../includes/icc-gg-sign-in-openid-connect-login-form.php';

/**
 * Create a login form with the given settings values.
 *
 * @param array $values Settings values.
 *
 * @return ICC_GG_Sign_In_OpenID_Connect_Login_Form
 */
function make_login_form( $values = array() ) {
	return new ICC_GG_Sign_In_OpenID_Connect_Login_Form(
		new ICC_GG_Sign_In_OpenID_Connect_Settings_Stub( $values ),
		new ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper(),
		new ICC_GG_Sign_In_OpenID_Connect_Client()
	);
}

/**
 * Register the login form with the given settings values.
 *
 * @param array $values Settings values.
 *
 * @return void
 */
function register_login_form( $values = array() ) {
	$GLOBALS['icc_test_actions'] = array();
	$GLOBALS['icc_test_filters'] = array();
	ICC_GG_Sign_In_OpenID_Connect_Login_Form::register(
		new ICC_GG_Sign_In_OpenID_Connect_Settings_Stub( $values ),
		new ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper(),
		new ICC_GG_Sign_In_OpenID_Connect_Client()
	);
}

/**
 * Reset tests before each scenario.
 *
 * @return void
 */
function reset_login_form_storage() {
	$GLOBALS['pagenow'] = 'index.php';
	$GLOBALS['icc_test_users'] = array();
	$GLOBALS['icc_test_user_options'] = array();
	$GLOBALS['icc_test_woocommerce'] = array(
		'account_page' => true,
		'endpoint'     => '',
	);
	$GLOBALS['icc_test_logged_in'] = false;
	$_GET = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$GLOBALS['wp'] = new stdClass();
	$GLOBALS['wp']->request = '';
}

if ( getenv( 'ICC_TEST_NO_WOOCOMMERCE' ) ) {
	echo "Checkout block without WooCommerce:\n";
	reset_login_form_storage();
	assert_true( ! function_exists( 'wc_get_checkout_url' ), 'WooCommerce is not loaded' );
	$GLOBALS['icc_test_options']['woocommerce_enable_checkout_login_reminder'] = 'yes';
	register_login_form( array( 'woocommerce_login' => 'auto' ) );
	$block = '';
	assert_same( $block, apply_filters( 'render_block_woocommerce/checkout', $block ), 'checkout block is unchanged without WooCommerce' );

	if ( $failures > 0 ) {
		echo "\n{$failures} assertion(s) failed.\n";
		exit( 1 );
	}

	echo "\nAll checkout-without-WooCommerce assertions passed.\n";
	exit( 0 );
}

echo "Password login:\n";

reset_login_form_storage();
register_login_form();
assert_true( ! has_filter( 'authenticate' ), 'password login is not filtered by default' );

$editor = new WP_User( 1, 'editor', array( 'editor' ) );
$subscriber = new WP_User( 2, 'subscriber', array( 'subscriber' ) );
$GLOBALS['icc_test_users'] = array( 1 => $editor, 2 => $subscriber );

$form = make_login_form(
	array(
		'password_login'       => 'roles',
		'password_login_roles' => array( 'subscriber' ),
		'login_button_text'    => 'Log in with SSO',
	)
);
$blocked = $form->block_password_login( $editor );
assert_true( $blocked instanceof WP_Error, 'role not allowed a password is blocked' );
assert_same( 'password-login-blocked', $blocked->get_error_code(), 'blocked login error code' );
assert_true( false !== strpos( $blocked->get_error_message(), '"Log in with SSO"' ), 'blocked message names the login button' );
assert_same( $subscriber, $form->block_password_login( $subscriber ), 'allowed role can still log in with a password' );

// A wrong password naming a blocked account gets the same answer as a right password.
$wrong = new WP_Error( 'incorrect_password', 'Wrong password.' );
$by_login = $form->block_password_login( $wrong, $editor->user_login );
$by_email = $form->block_password_login( $wrong, $editor->user_email );
assert_same( 'password-login-blocked', $by_login->get_error_code(), 'wrong password for a blocked account is still blocked' );
assert_same( $by_login->get_error_message(), $by_email->get_error_message(), 'email and username give the same blocked answer' );
assert_same( $wrong, $form->block_password_login( $wrong, $subscriber->user_login ), 'wrong password for an allowed account keeps the normal error' );
assert_same( $wrong, $form->block_password_login( $wrong, 'no-such-user' ), 'unknown user keeps the normal error' );

// Users with no role are blocked unless explicitly allowed.
$no_role = new WP_User( 3, 'norole', array() );
$GLOBALS['icc_test_users'][3] = $no_role;
assert_true( $form->block_password_login( $no_role ) instanceof WP_Error, 'user with no role is blocked' );
$allow_no_role = make_login_form(
	array(
		'password_login'       => 'roles',
		'password_login_roles' => array( 'subscriber', ICC_GG_Sign_In_OpenID_Connect_Login_Form::NO_ROLE ),
	)
);
assert_same( $no_role, $allow_no_role->block_password_login( $no_role ), 'user with no role can be allowed' );

// Linked mode uses this fork's subject-identity user option key.
$linked = new WP_User( 4, 'linked', array( 'administrator' ) );
$unlinked = new WP_User( 5, 'unlinked', array( 'administrator' ) );
$GLOBALS['icc_test_users'][4] = $linked;
$GLOBALS['icc_test_users'][5] = $unlinked;
$GLOBALS['icc_test_user_options'][4]['icc-gg-sign-in-openid-connect-subject-identity'] = 'idp-user-4';
$linked_form = make_login_form( array( 'password_login' => 'linked' ) );
assert_true( $linked_form->block_password_login( $linked ) instanceof WP_Error, 'linked user is blocked in linked mode' );
assert_same( $unlinked, $linked_form->block_password_login( $unlinked ), 'unlinked user can use a password in linked mode' );

// Application Password exemption only applies to the login that used one.
$admin = new WP_User( 6, 'admin', array( 'administrator' ) );
$GLOBALS['icc_test_users'][6] = $admin;
$form->record_application_password_login( $admin );
assert_same( $admin, $form->block_password_login( $admin ), 'user can authenticate with their own Application Password' );
$form->start_password_login_check( null );
assert_true( $form->block_password_login( $admin ) instanceof WP_Error, 'exemption does not carry over to the next login in the same request' );
$form->start_password_login_check( null );
$form->record_application_password_login( $subscriber );
assert_true( $form->block_password_login( $admin ) instanceof WP_Error, 'another user\'s Application Password does not exempt this user' );

// Password resets are blocked for the same users.
assert_true( $form->block_password_reset( true, $editor->ID ) instanceof WP_Error, 'blocked user cannot reset password' );
assert_true( $form->block_password_reset( true, $subscriber->ID ), 'allowed user can reset password' );
$refusal = new WP_Error( 'no_password_reset', 'Not allowed.' );
assert_same( $refusal, $form->block_password_reset( $refusal, $editor->ID ), 'earlier password reset refusal is preserved' );
assert_same( false, $form->block_password_reset( false, $editor->ID ), 'earlier false password reset refusal is preserved' );

// An unknown Password Login value, such as a typo, blocks nobody.
register_login_form( array( 'password_login' => 'Roles' ) );
assert_true( ! has_filter( 'authenticate' ), 'unknown Password Login value registers no filter' );
$typo_form = make_login_form( array( 'password_login' => 'Roles' ) );
assert_same( $editor, $typo_form->block_password_login( $editor ), 'unknown Password Login value blocks nobody' );
assert_true( $typo_form->block_password_reset( true, $editor->ID ), 'unknown Password Login value allows resets' );

echo "\nWooCommerce login:\n";

reset_login_form_storage();
register_login_form( array( 'woocommerce_login' => '' ) );
assert_true( ! has_action( 'woocommerce_login_form_start' ) && ! has_action( 'woocommerce_login_form_end' ), 'no WooCommerce button hook by default' );

register_login_form( array( 'woocommerce_login' => 'start' ) );
assert_true( has_action( 'woocommerce_login_form_start' ), 'start adds the button hook at the top of the form' );
assert_true( ! has_action( 'woocommerce_login_form_end' ), 'start leaves the bottom hook alone' );
assert_true( has_action( 'wp_footer' ), 'start prints the WooCommerce styles in the footer' );

register_login_form( array( 'woocommerce_login' => 'end' ) );
assert_true( has_action( 'woocommerce_login_form_end' ), 'end adds the button hook at the bottom of the form' );
assert_true( ! has_action( 'woocommerce_login_form_start' ), 'end leaves the top hook alone' );

register_login_form( array( 'woocommerce_login' => 'auto' ) );
assert_true( has_action( 'template_redirect' ), 'auto registers the My Account redirect' );
assert_true( has_filter( 'woocommerce_logout_default_redirect_url' ), 'auto registers the WooCommerce logout redirect' );
assert_true( has_action( 'woocommerce_before_checkout_form' ), 'auto replaces the classic checkout login form' );
assert_true( has_filter( 'render_block_woocommerce/checkout' ), 'auto adds the login button above the checkout block' );
assert_true( ! has_action( 'woocommerce_login_form_start' ) && ! has_action( 'woocommerce_login_form_end' ), 'auto does not add the WooCommerce form button' );

$auto_form = make_login_form( array( 'woocommerce_login' => 'auto' ) );
assert_same( home_url( '/' ), $auto_form->woocommerce_logout_redirect_url( home_url( '/my-account/' ) ), 'auto logout goes to the home page' );
assert_same( home_url( '/shop/' ), $auto_form->woocommerce_logout_redirect_url( home_url( '/shop/' ) ), 'other WooCommerce logout redirects are left alone' );

// Auto login sends a logged out My Account visit to the IDP and returns to My Account.
reset_login_form_storage();
$GLOBALS['wp']->request = '';
$_GET['redirect_to'] = 'https://evil.example.com/';
$redirect = null;
try {
	$auto_form->handle_redirect_woocommerce_auto();
} catch ( RuntimeException $exception ) {
	$redirect = $exception->getMessage();
}
assert_same(
	'https://idp.example.test/authorize?redirect_to=' . rawurlencode( home_url( '/my-account/' ) ),
	$redirect,
	'auto login redirects My Account and ignores an off-site redirect_to'
);

// Lost password, form posts, other pages and logged in users are not redirected.
reset_login_form_storage();
$GLOBALS['icc_test_woocommerce']['endpoint'] = 'lost-password';
assert_same( null, icc_auto_redirect( $auto_form ), 'lost password is not redirected' );
reset_login_form_storage();
$_SERVER['REQUEST_METHOD'] = 'POST';
assert_same( null, icc_auto_redirect( $auto_form ), 'form posts are not redirected' );
reset_login_form_storage();
$GLOBALS['icc_test_woocommerce']['account_page'] = false;
assert_same( null, icc_auto_redirect( $auto_form ), 'other pages are not redirected' );
reset_login_form_storage();
$GLOBALS['icc_test_logged_in'] = true;
assert_same( null, icc_auto_redirect( $auto_form ), 'logged in users are not redirected' );

/**
 * Run the WooCommerce auto redirect and return where it redirected to, if anywhere.
 *
 * @param ICC_GG_Sign_In_OpenID_Connect_Login_Form $form Login form.
 *
 * @return string|null
 */
function icc_auto_redirect( $form ) {
	try {
		$form->handle_redirect_woocommerce_auto();
		return null;
	} catch ( RuntimeException $exception ) {
		return $exception->getMessage();
	}
}

/**
 * Run the wp-login.php auto-login redirect for a request and report what it did.
 *
 * @param array  $settings Settings values.
 * @param array  $get      Query arguments.
 * @param array  $post     Form fields.
 * @param string $pagenow  Current WordPress screen.
 *
 * @return string Redirect URL, or 'none' when the request was left alone.
 */
function icc_auto_login_redirect( $settings, $get = array(), $post = array(), $pagenow = 'wp-login.php' ) {
	$saved_pagenow = $GLOBALS['pagenow'];
	$saved_get = $_GET;
	$saved_post = $_POST ?? array();

	$GLOBALS['pagenow'] = $pagenow;
	$_GET = $get;
	$_POST = $post;

	try {
		make_login_form( $settings )->handle_redirect_login_type_auto();
		return 'none';
	} catch ( RuntimeException $redirect ) {
		return $redirect->getMessage();
	} finally {
		$GLOBALS['pagenow'] = $saved_pagenow;
		$_GET = $saved_get;
		$_POST = $saved_post;
	}
}

echo "\nAuto login wp-login.php screens:\n";

reset_login_form_storage();
$auto = array( 'login_type' => 'auto' );
$button = array( 'login_type' => 'button' );
$idp = 'https://idp.example.test/authorize?redirect_to=';

assert_same( $idp, icc_auto_login_redirect( $auto ), 'auto login sends the login screen to the IDP' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => 'login' ) ), 'auto login sends action=login to the IDP' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => 'lostpassword' ) ), 'unlisted lost password action is sent to the IDP' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => 'rp' ) ), 'unlisted reset password action is sent to the IDP' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => 'validate_2fa' ) ), 'another plugin action is sent to the IDP' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => '' ) ), 'empty action still redirects' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => array( 'logout' ) ) ), 'array action still redirects' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'checkemail' => 'confirm' ) ), 'check email screen is sent to the IDP by default' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => 'rp', 'key' => 'abc', 'login' => 'admin' ) ), 'reset key screen is sent to the IDP by default' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'logout' ) ), 'logout is never redirected' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'postpass' ) ), 'post password is never redirected' );
assert_same( 'none', icc_auto_login_redirect( $auto, array(), array( 'wp-submit' => 'Log In' ) ), 'login form submits are not redirected' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'login-error' => 'bad' ) ), 'login errors keep the login form' );
assert_same( 'none', icc_auto_login_redirect( $auto, array(), array(), 'index.php' ), 'other screens are not redirected' );
assert_same( 'none', icc_auto_login_redirect( $button ), 'button login type does not redirect' );
assert_same( $idp, icc_auto_login_redirect( $button, array( 'force_redirect' => '1' ) ), 'force redirect sends the login screen to the IDP' );
assert_same( 'none', icc_auto_login_redirect( $button, array( 'force_redirect' => '1', 'action' => 'logout' ) ), 'force redirect leaves logout alone' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'logout', 'login-error' => 'bad' ) ), 'logout with a login error is not redirected' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'resetpass' ), array( 'wp-submit' => 'Save Password' ) ), 'reset password submits are not redirected' );

// The filter adds actions to leave alone, for both Auto Login and Force Redirect.
$received = null;
$calls = 0;
$callback = function ( $actions ) use ( &$received, &$calls ) {
	++$calls;
	$received = $actions;
	$actions[] = 'lostpassword';
	$actions[] = 'validate_2fa';
	return $actions;
};
$GLOBALS['icc_test_filters'] = array();
add_filter( 'icc_gg_sign_in_openid_connect_auto_login_skip_actions', $callback );

assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'validate_2fa' ) ), 'filtered plugin action is left alone' );
assert_same( array( 'logout', 'postpass' ), $received, 'filter receives the built-in skip actions' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'lostpassword' ) ), 'filtered lost password screen is left alone' );
assert_same( 'none', icc_auto_login_redirect( $button, array( 'force_redirect' => '1', 'action' => 'validate_2fa' ) ), 'force redirect uses the same skip actions' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => 'rp' ) ), 'actions not added by the filter still redirect' );
assert_same( $idp, icc_auto_login_redirect( $auto ), 'login screen still redirects with the filter active' );
assert_same( 4, $calls, 'filter runs only for wp-login.php requests with an action, key or checkemail' );

// The filter runs only when the request could be redirected.
$calls = 0;
icc_auto_login_redirect( $button, array( 'action' => 'validate_2fa' ) );
icc_auto_login_redirect( $auto, array( 'action' => 'validate_2fa' ), array(), 'index.php' );
assert_same( 0, $calls, 'filter does not run without force_redirect or Auto Login on wp-login.php' );
icc_auto_login_redirect( $auto, array( 'checkemail' => 'confirm' ) );
icc_auto_login_redirect( $auto, array( 'key' => 'abc' ) );
assert_same( 2, $calls, 'filter runs for checkemail and reset key requests' );
icc_auto_login_redirect( $auto, array( 'action' => 'resetpass' ), array( 'wp-submit' => 'Save Password' ) );
assert_same( 3, $calls, 'filter runs for form submits with an action' );

// The filter matches the screen WordPress shows and aliases of the same screen.
$GLOBALS['icc_test_filters'] = array();
$listed = array();
$list_callback = function ( $actions ) use ( &$listed ) {
	return array_merge( $actions, $listed );
};
add_filter( 'icc_gg_sign_in_openid_connect_auto_login_skip_actions', $list_callback );

$listed = array( 'checkemail' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'checkemail' => 'confirm' ) ), 'checkemail screen matches checkemail argument' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'lostpassword', 'checkemail' => 'confirm' ) ), 'checkemail screen matches with another action' );

$reset_link = array( 'action' => 'rp', 'key' => 'abc', 'login' => 'admin' );
$listed = array( 'resetpass' );
assert_same( 'none', icc_auto_login_redirect( $auto, $reset_link ), 'resetpass matches a reset key' );
$listed = array( 'rp' );
assert_same( 'none', icc_auto_login_redirect( $auto, $reset_link ), 'rp matches a reset key' );

$listed = array( 'lostpassword' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'checkemail' => 'confirm' ) ), 'unlisted checkemail still redirects' );
assert_same( $idp, icc_auto_login_redirect( $auto, $reset_link ), 'unlisted reset key still redirects' );

// A checkemail argument wins over a reset key, as in WordPress.
$listed = array( 'resetpass' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'key' => 'abc', 'checkemail' => 'confirm' ) ), 'checkemail wins over reset key for matching' );
$listed = array( 'checkemail' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'key' => 'abc', 'checkemail' => 'confirm' ) ), 'checkemail screen matches when both arguments are present' );

// Array values count as present, as in WordPress.
$listed = array( 'resetpass' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'key' => array( 'abc' ) ) ), 'array reset key counts as present' );

// Force Redirect uses the same list.
$listed = array( 'checkemail' );
assert_same( 'none', icc_auto_login_redirect( $button, array( 'force_redirect' => '1', 'checkemail' => 'confirm' ) ), 'force redirect leaves filtered checkemail alone' );

// Names WordPress handles as one screen match each other.
$listed = array( 'resetpass' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'rp' ) ), 'resetpass matches action=rp' );
$listed = array( 'rp' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'resetpass' ) ), 'rp matches action=resetpass' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'key' => 'abc' ) ), 'rp matches a reset key' );
$listed = array( 'retrievepassword' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'lostpassword' ) ), 'retrievepassword matches lostpassword' );
$listed = array( 'lostpassword' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'retrievepassword' ) ), 'lostpassword matches retrievepassword' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => 'rp' ) ), 'listing lostpassword does not match resetpassword' );

// Unknown actions are matched by their own name, not as the login screen.
$listed = array( 'login' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => 'sso-bypass' ) ), 'action login does not match unknown actions' );

// Built-in logout and postpass cannot be removed by the filter.
$GLOBALS['icc_test_filters'] = array();
add_filter( 'icc_gg_sign_in_openid_connect_auto_login_skip_actions', $list_callback );
$listed = array();
$empty_callback = fn () => array();
add_filter( 'icc_gg_sign_in_openid_connect_auto_login_skip_actions', $empty_callback );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'logout' ) ), 'filter cannot remove logout' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'postpass' ) ), 'filter cannot remove postpass' );

// A filter that returns a non-array is ignored.
$GLOBALS['icc_test_filters'] = array();
add_filter( 'icc_gg_sign_in_openid_connect_auto_login_skip_actions', fn () => 'validate_2fa' );
assert_same( $idp, icc_auto_login_redirect( $auto, array( 'action' => 'validate_2fa' ) ), 'non-array filter result is ignored' );
assert_same( 'none', icc_auto_login_redirect( $auto, array( 'action' => 'logout' ) ), 'built-in skip actions survive a non-array filter result' );

$GLOBALS['icc_test_filters'] = array();

// Keeping the lost password screen working does not bypass Password Login reset blocking.
$GLOBALS['icc_test_filters'] = array();
$lost_callback = function ( $actions ) {
	$actions[] = 'lostpassword';
	return $actions;
};
add_filter( 'icc_gg_sign_in_openid_connect_auto_login_skip_actions', $lost_callback );
$reset_settings = array(
	'login_type'           => 'auto',
	'password_login'       => 'roles',
	'password_login_roles' => array( 'subscriber' ),
);
assert_same( 'none', icc_auto_login_redirect( $reset_settings, array( 'action' => 'lostpassword' ) ), 'site can keep the lost password screen under Auto Login' );
$blocked_editor = new WP_User( 1, 'editor', array( 'editor' ) );
$GLOBALS['icc_test_users'][1] = $blocked_editor;
$reset_blocked = make_login_form( $reset_settings )->block_password_reset( true, $blocked_editor->ID );
assert_true( $reset_blocked instanceof WP_Error, 'password reset remains blocked for a user who must use OpenID Connect' );
assert_same( 'password-reset-blocked', $reset_blocked->get_error_code(), 'blocked reset error code is unchanged' );
$GLOBALS['icc_test_filters'] = array();

// A checkout page left behind by a deactivated WooCommerce still renders.
$child_output = array();
$child_status = 0;
exec( 'ICC_TEST_NO_WOOCOMMERCE=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $child_output, $child_status );
assert_same( 0, $child_status, 'checkout block is unchanged without WooCommerce' );
if ( 0 !== $child_status ) {
	echo implode( "\n", $child_output ) . "\n";
}

if ( $failures > 0 ) {
	echo "\n{$failures} assertion(s) failed.\n";
	exit( 1 );
}

echo "\nAll login form assertions passed.\n";
