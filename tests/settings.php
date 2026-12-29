#!/usr/bin/env php
<?php
/**
 * Regression tests for settings loading and sanitization.
 *
 * Covers:
 * - saved lists replacing their default list instead of being merged by position;
 * - environment constants overriding saved values and not being saved back;
 * - the checkboxes settings field and sanitization of list and text values;
 * - the new WooCommerce, Password Login and Back-Channel Logout fields.
 *
 * Runs without WordPress: the handful of core functions used by the settings
 * classes are stubbed below.
 *
 * Usage: php tests/settings.php
 *
 * @package ICC_GG_Sign_In_OpenID_Connect
 */

// phpcs:disable

$GLOBALS['failures'] = 0;
$GLOBALS['icc_test_options'] = array();
$GLOBALS['icc_test_environment_type'] = 'production';

if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', true );
}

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

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['icc_test_options'] ) ? $GLOBALS['icc_test_options'][ $name ] : $default;
}

function update_option( $name, $value ) {
	$GLOBALS['icc_test_options'][ $name ] = $value;
	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['icc_test_options'][ $name ] );
	return true;
}

function __( $text, $domain = null ) {
	return $text;
}

function apply_filters( $hook, $value ) {
	return $value;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html_e( $text, $domain = null ) {
	echo esc_html( $text );
}

function esc_url_raw( $url ) {
	return $url;
}

function wp_kses_post( $html ) {
	return $html;
}

function sanitize_text_field( $value ) {
	return trim( (string) $value );
}

function checked( $checked, $current = true, $display = true ) {
	$result = ( (string) $checked === (string) $current ) ? " checked='checked'" : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}

function disabled( $disabled, $current = true, $display = true ) {
	$result = ( (string) $disabled === (string) $current ) ? " disabled='disabled'" : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}

function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}

function wp_parse_url( $url, $component = -1 ) {
	return -1 === $component ? parse_url( $url ) : parse_url( $url, $component );
}

function wp_get_environment_type() {
	return $GLOBALS['icc_test_environment_type'];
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

class ICC_GG_Sign_In_OpenID_Connect_Option_Logger {}

class ICC_GG_Sign_In_OpenID_Connect_Roles_Stub {
	public function get_names() {
		return array(
			'editor'     => 'Editor',
			'subscriber' => 'Subscriber',
			'customer'   => 'Customer',
		);
	}
}

function wp_roles() {
	return new ICC_GG_Sign_In_OpenID_Connect_Roles_Stub();
}

function translate_user_role( $name ) {
	return $name;
}

// phpcs:enable WordPress.Functions

require_once __DIR__ . '/../includes/icc-gg-sign-in-openid-connect-option-settings.php';
require_once __DIR__ . '/../includes/icc-gg-sign-in-openid-connect-login-form.php';
require_once __DIR__ . '/../includes/icc-gg-sign-in-openid-connect-settings-page.php';

/**
 * Create a settings page for testing.
 *
 * @return ICC_GG_Sign_In_OpenID_Connect_Settings_Page
 */
function make_settings_page() {
	$settings = new ICC_GG_Sign_In_OpenID_Connect_Option_Settings( array() );
	return new ICC_GG_Sign_In_OpenID_Connect_Settings_Page( $settings, new ICC_GG_Sign_In_OpenID_Connect_Option_Logger() );
}

/**
 * Read the private settings fields of a settings page.
 *
 * @param ICC_GG_Sign_In_OpenID_Connect_Settings_Page $page Settings page.
 *
 * @return array
 */
function get_settings_fields( $page ) {
	$method = new ReflectionMethod( $page, 'get_settings_fields' );
	$method->setAccessible( true );
	return $method->invoke( $page );
}

echo "Option settings:\n";

$option_name = ICC_GG_Sign_In_OpenID_Connect_Option_Settings::OPTION_NAME;
$defaults = array(
	'login_type'           => 'button',
	'password_login_roles' => array( 'subscriber', 'customer' ),
);

update_option( $option_name, array( 'password_login_roles' => array( 'editor' ) ) );
$settings = new ICC_GG_Sign_In_OpenID_Connect_Option_Settings( $defaults );
assert_same( array( 'editor' ), $settings->password_login_roles, 'saved list replaces the default list' );
assert_same( 'button', $settings->login_type, 'missing settings still get their default' );

update_option( $option_name, array( 'password_login_roles' => array() ) );
$settings = new ICC_GG_Sign_In_OpenID_Connect_Option_Settings( $defaults );
assert_same( array(), $settings->password_login_roles, 'saved empty list replaces the default list' );

delete_option( $option_name );
$settings = new ICC_GG_Sign_In_OpenID_Connect_Option_Settings( $defaults );
assert_same( array( 'subscriber', 'customer' ), $settings->password_login_roles, 'default list applies when nothing is saved' );

echo "\nSettings page:\n";

$page = make_settings_page();

$saved = $page->sanitize_settings(
	array(
		'password_login_roles' => array( 'editor', 'not-a-role' ),
		'client_id'            => '  my-client  ',
	)
);
assert_same( array( 'editor' ), $saved['password_login_roles'], 'ticked roles are saved and unknown roles dropped' );
assert_same( 'my-client', $saved['client_id'], 'text setting is trimmed and sanitized' );

$saved = $page->sanitize_settings( array() );
assert_same( array(), $saved['password_login_roles'], 'unticked checkboxes save an empty list' );

$saved = $page->sanitize_settings( array( 'password_login_roles' => array( ICC_GG_Sign_In_OpenID_Connect_Login_Form::NO_ROLE ) ) );
assert_same( array( ICC_GG_Sign_In_OpenID_Connect_Login_Form::NO_ROLE ), $saved['password_login_roles'], 'users with no role checkbox is saved' );

$saved = $page->sanitize_settings(
	array(
		'client_id'           => array( 'not-a-scalar' ),
		'woocommerce_login'   => 'not-a-choice',
		'redirect_user_back'  => array( '1' ),
		'state_time_limit'    => array( '180' ),
	)
);
assert_same( '', $saved['client_id'], 'array posted for a text field is ignored' );
assert_same( '', $saved['woocommerce_login'], 'select value not offered by the field is rejected' );
assert_same( 0, $saved['redirect_user_back'], 'array posted for a checkbox field stores 0' );
assert_same( '', $saved['state_time_limit'], 'array posted for a number field is ignored' );

$saved = $page->sanitize_settings( array( 'woocommerce_login' => 'auto' ) );
assert_same( 'auto', $saved['woocommerce_login'], 'offered select value is saved' );

// A JWKS URI filled in by discovery can be cleared, and stays empty.
update_option( $option_name, array( 'endpoint_jwks' => 'https://example.com/jwks.json' ) );
$saved = $page->sanitize_settings( array( 'endpoint_jwks' => '' ) );
update_option( $option_name, $saved );
$reloaded = new ICC_GG_Sign_In_OpenID_Connect_Option_Settings( array() );
assert_same( '', $reloaded->endpoint_jwks, 'JWKS URI can be cleared and stays empty' );
delete_option( $option_name );

echo "\nSettings fields:\n";

$fields = get_settings_fields( $page );
assert_same( 'select', $fields['woocommerce_login']['type'], 'WooCommerce Login is a select field' );
assert_same( array( '', 'start', 'end', 'auto' ), array_keys( $fields['woocommerce_login']['options'] ), 'WooCommerce Login offers the expected placements' );
assert_same( 'select', $fields['password_login']['type'], 'Password Login is a select field' );
assert_same( array( '', 'linked', 'roles' ), array_keys( $fields['password_login']['options'] ), 'Password Login offers the expected modes' );
assert_same( 'checkboxes', $fields['password_login_roles']['type'], 'Roles Allowed to Use a Password is a checkboxes field' );
assert_true( array_key_exists( ICC_GG_Sign_In_OpenID_Connect_Login_Form::NO_ROLE, $fields['password_login_roles']['options'] ), 'roles field includes users with no role' );
assert_same( 'checkbox', $fields['backchannel_logout']['type'], 'Back-Channel Logout is a checkbox field' );
assert_true( false !== strpos( $fields['backchannel_logout']['description'], 'action=icc-gg-sign-in-openid-connect-backchannel-logout' ), 'back-channel description shows the fork endpoint URL' );

$field = $fields['password_login_roles'];
$field['key'] = 'password_login_roles';
$field['name'] = $option_name . '[password_login_roles]';
update_option( $option_name, array( 'password_login_roles' => array( 'editor' ) ) );
// Recreate the page so the settings object loads the saved value.
$page = make_settings_page();
ob_start();
$page->do_checkboxes( $field );
$output = ob_get_clean();
assert_true( false !== strpos( $output, '<fieldset>' ), 'checkboxes are grouped in a fieldset' );
assert_true( false !== strpos( $output, '<legend class="screen-reader-text"><span>Roles Allowed to Use a Password</span></legend>' ), 'checkboxes fieldset has a screen reader legend' );
assert_true( false !== strpos( $output, 'name="' . $option_name . '[password_login_roles][]"' ), 'checkboxes submit as an array' );
assert_true( false !== strpos( $output, 'value="editor"' ) && false !== strpos( $output, 'checked=' ), 'saved role is rendered checked' );
assert_true( false !== strpos( $output, 'value="' . ICC_GG_Sign_In_OpenID_Connect_Login_Form::NO_ROLE . '"' ), 'users with no role checkbox is rendered' );

// Settings are only imported over HTTPS outside local development.
$fetch_discovery = new ReflectionMethod( $page, 'fetch_discovery_document' );
$fetch_discovery->setAccessible( true );
$result = $fetch_discovery->invoke( $page, 'http://idp.example.com/.well-known/openid-configuration' );
assert_true( $result instanceof WP_Error, 'HTTP discovery URL is rejected outside local development' );
assert_same( 'discovery-url-not-https', $result->get_error_code(), 'HTTP discovery rejection error code' );

echo "\nEnvironment constants:\n";

update_option( $option_name, array( 'woocommerce_login' => 'end' ) );
define( 'OIDC_WOOCOMMERCE_LOGIN', 'auto' );
$settings = new ICC_GG_Sign_In_OpenID_Connect_Option_Settings( array( 'woocommerce_login' => '' ) );
assert_same( 'auto', $settings->woocommerce_login, 'OIDC_WOOCOMMERCE_LOGIN overrides the saved value' );
$settings->save();
assert_true( ! array_key_exists( 'woocommerce_login', get_option( $option_name ) ), 'constant-backed setting is not saved to the database' );

if ( $failures > 0 ) {
	echo "\n{$failures} assertion(s) failed.\n";
	exit( 1 );
}

echo "\nAll settings assertions passed.\n";
