<?php
/**
 * Plugin Admin settings page class.
 *
 * @package   ICC_GG_Sign_In_OpenID_Connect
 * @category  Settings
 * @author    Ivan Carlos
 * @copyright 2007-2026 Ivan Carlos Consultoria
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

/**
 * ICC_GG_Sign_In_OpenID_Connect_Settings_Page class.
 *
 * Admin settings page.
 *
 * @package ICC_GG_Sign_In_OpenID_Connect
 * @category  Settings
 */
class ICC_GG_Sign_In_OpenID_Connect_Settings_Page {

	/**
	 * Local copy of the settings provided by the base plugin.
	 *
	 * @var ICC_GG_Sign_In_OpenID_Connect_Option_Settings
	 */
	private $settings;

	/**
	 * Instance of the plugin logger.
	 *
	 * @var ICC_GG_Sign_In_OpenID_Connect_Option_Logger
	 */
	private $logger;

	/**
	 * The controlled list of settings & associated defined during
	 * construction for i18n reasons.
	 *
	 * @var array
	 */
	private $settings_fields = array();

	/**
	 * Settings fields that hold URLs and must be sanitized with esc_url_raw().
	 *
	 * @var array
	 */
	private $url_settings_fields = array(
		'endpoint_login',
		'endpoint_token',
		'endpoint_userinfo',
		'endpoint_end_session',
		'endpoint_jwks',
		'issuer',
	);

	/**
	 * Options page slug.
	 *
	 * @var string
	 */
	private $options_page_name = 'icc-gg-sign-in-openid-connect-settings';

	/**
	 * Options page settings group name.
	 *
	 * @var string
	 */
	private $settings_field_group;

	/**
	 * Settings page class constructor.
	 *
	 * @param ICC_GG_Sign_In_OpenID_Connect_Option_Settings $settings The plugin settings object.
	 * @param ICC_GG_Sign_In_OpenID_Connect_Option_Logger   $logger   The plugin logging class object.
	 */
	public function __construct( ICC_GG_Sign_In_OpenID_Connect_Option_Settings $settings, ICC_GG_Sign_In_OpenID_Connect_Option_Logger $logger ) {

		$this->settings             = $settings;
		$this->logger               = $logger;
		$this->settings_field_group = $this->settings->get_option_name() . '-group';

		$fields = $this->get_settings_fields();

		// Some simple pre-processing.
		foreach ( $fields as $key => &$field ) {
			$field['key']  = $key;
			$field['name'] = $this->settings->get_option_name() . '[' . $key . ']';
		}

		// Allow alterations of the fields.
		$this->settings_fields = $fields;
	}

	/**
	 * Make a safe HTTP GET request with optional internal endpoint support.
	 *
	 * By default, uses wp_safe_remote_get() which blocks requests to internal/private
	 * networks (SSRF protection). If allow_internal_idp is enabled, uses wp_remote_get()
	 * to allow connections to localhost and private network identity providers.
	 *
	 * @param string $url  The URL to request.
	 * @param array  $args Optional. Request arguments.
	 *
	 * @return array|WP_Error Response array or WP_Error on failure.
	 */
	private function http_get( $url, $args = array() ) {
		if ( $this->settings->allow_internal_idp ) {
			return wp_remote_get( $url, $args );
		}
		return wp_safe_remote_get( $url, $args );
	}

	/**
	 * Hook the settings page into WordPress.
	 *
	 * @param ICC_GG_Sign_In_OpenID_Connect_Option_Settings $settings A plugin settings object instance.
	 * @param ICC_GG_Sign_In_OpenID_Connect_Option_Logger   $logger   A plugin logger object instance.
	 *
	 * @return void
	 */
	public static function register( ICC_GG_Sign_In_OpenID_Connect_Option_Settings $settings, ICC_GG_Sign_In_OpenID_Connect_Option_Logger $logger ) {
		$settings_page = new self( $settings, $logger );

		// Add our options page the the admin menu.
		add_action( 'admin_menu', array( $settings_page, 'admin_menu' ) );

		// Register our settings.
		add_action( 'admin_init', array( $settings_page, 'admin_init' ) );
	}

	/**
	 * Implements hook admin_menu to add our options/settings page to the
	 *  dashboard menu.
	 *
	 * @return void
	 */
	public function admin_menu() {
		add_options_page(
			__( 'ICC.gg Sign-In for OpenID Connect', 'icc-gg-sign-in-openid-connect' ),
			__( 'OpenID Connect', 'icc-gg-sign-in-openid-connect' ),
			'manage_options',
			$this->options_page_name,
			array( $this, 'settings_page' )
		);
	}

	/**
	 * Implements hook admin_init to register our settings.
	 *
	 * @return void
	 */
	public function admin_init() {
		register_setting(
			$this->settings_field_group,
			$this->settings->get_option_name(),
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);

		add_settings_section(
			'client_settings',
			__( 'Client Settings', 'icc-gg-sign-in-openid-connect' ),
			array( $this, 'client_settings_description' ),
			$this->options_page_name
		);

		add_settings_section(
			'user_settings',
			__( 'WordPress User Settings', 'icc-gg-sign-in-openid-connect' ),
			array( $this, 'user_settings_description' ),
			$this->options_page_name
		);

		add_settings_section(
			'authorization_settings',
			__( 'Authorization Settings', 'icc-gg-sign-in-openid-connect' ),
			array( $this, 'authorization_settings_description' ),
			$this->options_page_name
		);

		add_settings_section(
			'log_settings',
			__( 'Log Settings', 'icc-gg-sign-in-openid-connect' ),
			array( $this, 'log_settings_description' ),
			$this->options_page_name
		);

		// Preprocess fields and add them to the page.
		foreach ( $this->settings_fields as $key => $field ) {
			// Make sure each key exists in the settings array.
			if ( ! isset( $this->settings->{ $key } ) ) {
				$this->settings->{ $key } = null;
			}

			// Determine appropriate output callback.
			switch ( $field['type'] ) {
				case 'checkbox':
					$callback = 'do_checkbox';
					break;

				case 'media':
					$callback = 'do_media_field';
					break;

				case 'select':
					$callback = 'do_select';
					break;

				case 'checkboxes':
					$callback = 'do_checkboxes';
					break;

				case 'text':
				default:
					$callback = 'do_text_field';
					break;
			}

			// Add the field.
			add_settings_field(
				$key,
				$field['title'],
				array( $this, $callback ),
				$this->options_page_name,
				$field['section'],
				$field
			);
		}
	}

	/**
	 * Get the plugin settings fields definition.
	 *
	 * @return array
	 */
	private function get_settings_fields() {

		/**
		 * Simple settings fields have:
		 *
		 * - title
		 * - description
		 * - type ( checkbox | text | select )
		 * - section - settings/option page section ( client_settings | authorization_settings )
		 * - example (optional example will appear beneath description and be wrapped in <code>)
		 */
		$fields = array(
			'login_type'        => array(
				'title'       => __( 'Login Type', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Select how the client (login form) should provide login options.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'select',
				'options'     => array(
					'button'      => __( 'OpenID Connect button on login form', 'icc-gg-sign-in-openid-connect' ),
					'button_only' => __( 'OpenID Connect button only (no password form)', 'icc-gg-sign-in-openid-connect' ),
					'auto'        => __( 'Auto Login - SSO', 'icc-gg-sign-in-openid-connect' ),
				),
				'disabled'    => defined( 'OIDC_LOGIN_TYPE' ),
				'section'     => 'client_settings',
			),
			'login_button_text' => array(
				'title'       => __( 'Login Button Text', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Customize the text shown on the OpenID Connect login button. Leave empty to use the default text.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => __( 'Login with Single Sign-On', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'text',
				'section'     => 'client_settings',
			),
			'login_button_logo' => array(
				'title'       => __( 'Login Button Logo', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Optional logo displayed before the text on the OpenID Connect login button. Upload or select an image from the WordPress media library.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'media',
				'section'     => 'client_settings',
			),
			'woocommerce_login' => array(
				'title'       => __( 'WooCommerce Login', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Add the OpenID Connect login button to the WooCommerce login forms, or with Auto Login skip the My Account login form.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'select',
				'options'     => array(
					''      => __( 'Do not add', 'icc-gg-sign-in-openid-connect' ),
					'start' => __( 'Top of the login form', 'icc-gg-sign-in-openid-connect' ),
					'end'   => __( 'Bottom of the login form', 'icc-gg-sign-in-openid-connect' ),
					'auto'  => __( 'Auto Login - SSO', 'icc-gg-sign-in-openid-connect' ),
				),
				'disabled'    => defined( 'OIDC_WOOCOMMERCE_LOGIN' ),
				'section'     => 'client_settings',
			),
			'client_id'         => array(
				'title'       => __( 'Client ID', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'The ID this client will be recognized as when connecting the to Identity provider server.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'my-wordpress-client-id',
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_CLIENT_ID' ),
				'section'     => 'client_settings',
			),
			'client_secret'     => array(
				'title'       => __( 'Client Secret Key', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Arbitrary secret key the server expects from this client. Can be anything, but should be very unique.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_CLIENT_SECRET' ),
				'section'     => 'client_settings',
			),
			'scope'             => array(
				'title'       => __( 'OpenID Scope', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Space separated list of scopes this client should access.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'email profile openid offline_access',
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_CLIENT_SCOPE' ),
				'section'     => 'client_settings',
			),
			'endpoint_login'    => array(
				'title'       => __( 'Login Endpoint URL', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Identify provider authorization endpoint.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'https://example.com/oauth2/authorize',
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_ENDPOINT_LOGIN_URL' ),
				'section'     => 'client_settings',
			),
			'endpoint_userinfo' => array(
				'title'       => __( 'Userinfo Endpoint URL', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Identify provider User information endpoint.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'https://example.com/oauth2/UserInfo',
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_ENDPOINT_USERINFO_URL' ),
				'section'     => 'client_settings',
			),
			'endpoint_token'    => array(
				'title'       => __( 'Token Validation Endpoint URL', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Identify provider token endpoint.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'https://example.com/oauth2/token',
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_ENDPOINT_TOKEN_URL' ),
				'section'     => 'client_settings',
			),
			'endpoint_end_session'    => array(
				'title'       => __( 'End Session Endpoint URL', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Identify provider logout endpoint.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'https://example.com/oauth2/logout',
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_ENDPOINT_LOGOUT_URL' ),
				'section'     => 'client_settings',
			),
			'endpoint_jwks' => array(
				'title'       => __( 'JWKS URI', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'The address of your identity provider\'s signing keys, used to verify ID token signatures. Recommended. If empty, signatures are not verified, and the plugin relies on the HTTPS connection to the token endpoint instead. Usually found at /.well-known/jwks.json', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'https://example.com/.well-known/jwks.json',
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_ENDPOINT_JWKS_URL' ),
				'section'     => 'client_settings',
			),
			'issuer' => array(
				'title'       => __( 'Issuer', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Identity provider issuer URL for JWT validation. If not set, the issuer will be automatically derived from the Login Endpoint URL. Only configure this if your IDP uses a different issuer than the base URL of the login endpoint.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'https://example.com',
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_ISSUER' ),
				'section'     => 'client_settings',
			),
			'jwks_cache_ttl' => array(
				'title'       => __( 'JWKS Cache TTL (seconds)', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Time in seconds to cache JWKS keys when the identity provider\'s response has no Cache-Control max-age. Default: 3600 (1 hour)', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 3600,
				'type'        => 'number',
				'section'     => 'client_settings',
			),
			'acr_values'    => array(
				'title'       => __( 'ACR values', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Use a specific defined authentication contract from the IDP - optional.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_ACR_VALUES' ),
				'section'     => 'client_settings',
			),
			'identity_key'     => array(
				'title'       => __( 'Identity Key', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Where in the user claim array to find the user\'s identification data. Possible standard values: preferred_username, name, or sub. If you\'re having trouble, use "sub".', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'preferred_username',
				'type'        => 'text',
				'section'     => 'client_settings',
			),
			'http_request_timeout'      => array(
				'title'       => __( 'HTTP Request Timeout', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Set the timeout for requests made to the IDP. Default value is 5.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 30,
				'type'        => 'text',
				'section'     => 'client_settings',
			),
			'enforce_privacy'   => array(
				'title'       => __( 'Enforce Privacy', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Require users be logged in to see the site.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkbox',
				'disabled'    => defined( 'OIDC_ENFORCE_PRIVACY' ),
				'section'     => 'authorization_settings',
			),
			'password_login'    => array(
				'title'       => __( 'Password Login', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Block password logins for some users, so they must log in with OpenID Connect. Application Passwords still work. Blocked users also can\'t reset their password, so new blocked users don\'t get the WordPress "set your password" email.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'select',
				'options'     => array(
					''       => __( 'Allowed for everyone', 'icc-gg-sign-in-openid-connect' ),
					'linked' => __( 'Blocked for users linked to the identity provider', 'icc-gg-sign-in-openid-connect' ),
					'roles'  => __( 'Blocked except for the roles below', 'icc-gg-sign-in-openid-connect' ),
				),
				'disabled'    => defined( 'OIDC_PASSWORD_LOGIN' ),
				'section'     => 'authorization_settings',
			),
			'password_login_roles' => array(
				'title'       => __( 'Roles Allowed to Use a Password', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Used when Password Login is "Blocked except for the roles below". Roles added later are blocked until ticked here.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkboxes',
				'options'     => array_map( 'translate_user_role', wp_roles()->get_names() ) + array(
					ICC_GG_Sign_In_OpenID_Connect_Login_Form::NO_ROLE => __( 'Users with no role', 'icc-gg-sign-in-openid-connect' ),
				),
				'disabled'    => defined( 'OIDC_PASSWORD_LOGIN_ROLES' ),
				'section'     => 'authorization_settings',
			),
			'alternate_redirect_uri'   => array(
				'title'       => __( 'Alternate Redirect URI', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Provide an alternative redirect route. Useful if your server is causing issues with the default admin-ajax method. You must flush rewrite rules after changing this setting. This can be done by saving the Permalinks settings page.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkbox',
				'section'     => 'authorization_settings',
			),
			'nickname_key'     => array(
				'title'       => __( 'Nickname Key', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Where in the user claim array to find the user\'s nickname. Possible standard values: preferred_username, name, or sub.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'preferred_username',
				'type'        => 'text',
				'section'     => 'client_settings',
			),
			'email_format'     => array(
				'title'       => __( 'Email Formatting', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'String from which the user\'s email address is built. Specify "{email}" as long as the user claim contains an email claim.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => '{email}',
				'type'        => 'text',
				'section'     => 'client_settings',
			),
			'displayname_format'     => array(
				'title'       => __( 'Display Name Formatting', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'String from which the user\'s display name is built.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => '{given_name} {family_name}',
				'type'        => 'text',
				'section'     => 'client_settings',
			),
			'identify_with_username'     => array(
				'title'       => __( 'Identify with User Name', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'If checked, the user\'s identity will be determined by the user name instead of the email address.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkbox',
				'section'     => 'client_settings',
			),
			'state_time_limit'     => array(
				'title'       => __( 'State time limit', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'State valid time in seconds. Defaults to 180', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'number',
				'section'     => 'client_settings',
			),
			'token_refresh_enable'   => array(
				'title'       => __( 'Enable Refresh Token', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'If checked, support refresh tokens used to obtain access tokens from supported IDPs.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkbox',
				'section'     => 'client_settings',
			),
			'no_sslverify'      => array(
				'title'       => __( 'Disable SSL Verify', 'icc-gg-sign-in-openid-connect' ),
				// translators: %1$s HTML tags for layout/styles (strong tag start with warning class), %2$s closing HTML tag for styles.
				'description' => sprintf( __( 'Do not require SSL verification during authorization. %1$sOnly works in local development (WP_DEBUG=true, WP_ENVIRONMENT_TYPE=local).%2$s This setting is automatically disabled in production. If you need this in production, fix your SSL certificates instead.', 'icc-gg-sign-in-openid-connect' ), '<br><strong class="oidc-warning">', '</strong>' ),
				'type'        => 'checkbox',
				'section'     => 'client_settings',
			),
			'allow_internal_idp'      => array(
				'title'       => __( 'Allow Internal IDP', 'icc-gg-sign-in-openid-connect' ),
				// translators: %1$s HTML tags for layout/styles (strong tag start with warning class), %2$s closing HTML tag for styles.
				'description' => sprintf( __( 'Allow HTTP requests to internal/private network endpoints (localhost, 127.0.0.1, 10.x.x.x, 192.168.x.x, 172.16-31.x.x). %1$sOnly enable this for local development or corporate internal identity providers. Disabling SSRF protection can expose your server to security risks.%2$s', 'icc-gg-sign-in-openid-connect' ), '<br><strong class="oidc-warning">', '</strong>' ),
				'type'        => 'checkbox',
				'section'     => 'client_settings',
			),
			'link_existing_users'   => array(
				'title'       => __( 'Link Existing Users', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'If a WordPress account already exists with the same identity as a newly-authenticated user over OpenID Connect, login as that user instead of generating an error.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkbox',
				'disabled'    => defined( 'OIDC_LINK_EXISTING_USERS' ),
				'section'     => 'user_settings',
			),
			'create_if_does_not_exist'   => array(
				'title'       => __( 'Create user if does not exist', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'If the user identity is not linked to an existing WordPress user, it is created. If this setting is not enabled, and if the user authenticates with an account which is not linked to an existing WordPress user, then the authentication will fail.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkbox',
				'disabled'    => defined( 'OIDC_CREATE_IF_DOES_NOT_EXIST' ),
				'section'     => 'user_settings',
			),
			'email_domain_restriction'   => array(
				'title'       => __( 'Email Domain Restriction', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Restrict login to specific email domains or full email addresses. Enter domains (e.g. "company.com") or full emails (e.g. "specificuser@gmail.com") separated by spaces. Leave empty to allow all.', 'icc-gg-sign-in-openid-connect' ),
				'example'     => 'company.com specificuser@gmail.com partner.org',
				'type'        => 'text',
				'disabled'    => defined( 'OIDC_EMAIL_DOMAIN_RESTRICTION' ),
				'section'     => 'user_settings',
			),
			'redirect_user_back'   => array(
				'title'       => __( 'Redirect Back to Origin Page', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'After a successful OpenID Connect authentication, this will redirect the user back to the page on which they clicked the OpenID Connect login button. This will cause the login process to proceed in a traditional WordPress fashion. For example, users logging in through the default wp-login.php page would end up on the WordPress Dashboard and users logging in through the WooCommerce "My Account" page would end up on their account page.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkbox',
				'disabled'    => defined( 'OIDC_REDIRECT_USER_BACK' ),
				'section'     => 'user_settings',
			),
			'backchannel_logout'   => array(
				'title'       => __( 'Back-Channel Logout', 'icc-gg-sign-in-openid-connect' ),
				'description' => sprintf(
					// translators: %s is the back-channel logout URL.
					__( 'Log users out of WordPress when the identity provider ends their session, for example when they log out elsewhere or their account is disabled. Give the identity provider this back-channel logout URL: %s', 'icc-gg-sign-in-openid-connect' ),
					'<code>' . esc_html( admin_url( 'admin-ajax.php?action=icc-gg-sign-in-openid-connect-backchannel-logout' ) ) . '</code>'
				),
				'type'        => 'checkbox',
				'disabled'    => defined( 'OIDC_BACKCHANNEL_LOGOUT' ),
				'section'     => 'user_settings',
			),
			'redirect_on_logout'   => array(
				'title'       => __( 'Redirect to the login screen when session is expired', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'When enabled, this will automatically redirect the user back to the WordPress login page if their access token has expired.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkbox',
				'disabled'    => defined( 'OIDC_REDIRECT_ON_LOGOUT' ),
				'section'     => 'user_settings',
			),
			'two_factor_bypass'   => array(
				'title'       => __( 'Bypass local 2FA on SSO login', 'icc-gg-sign-in-openid-connect' ),
				'description' => sprintf(
					/* translators: %1$s and %2$s wrap a warning message in strong tags. */
					__( 'Skip the second-factor prompt from supported 2FA plugins when a user logs in via OpenID Connect. %1$sOnly enable this when multi-factor authentication is enforced at the identity provider.%2$s', 'icc-gg-sign-in-openid-connect' ),
					'<br><strong class="oidc-warning">',
					'</strong>'
				),
				'type'        => 'select',
				'options'     => array(
					'none'   => __( 'None (do not bypass)', 'icc-gg-sign-in-openid-connect' ),
					'ase'    => __( 'Admin and Site Enhancements (ASE)', 'icc-gg-sign-in-openid-connect' ),
					'wp_2fa' => __( 'WP 2FA - Two-factor authentication (Melapress)', 'icc-gg-sign-in-openid-connect' ),
				),
				'disabled'    => defined( 'OIDC_2FA_BYPASS' ),
				'section'     => 'user_settings',
			),
			'enable_logging'    => array(
				'title'       => __( 'Enable Logging', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Very simple log messages for debugging purposes.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'checkbox',
				'disabled'    => defined( 'OIDC_ENABLE_LOGGING' ),
				'section'     => 'log_settings',
			),
			'log_limit'         => array(
				'title'       => __( 'Log Limit', 'icc-gg-sign-in-openid-connect' ),
				'description' => __( 'Number of items to keep in the log. These logs are stored as an option in the database, so space is limited.', 'icc-gg-sign-in-openid-connect' ),
				'type'        => 'number',
				'disabled'    => defined( 'OIDC_LOG_LIMIT' ),
				'section'     => 'log_settings',
			),
		);

		return apply_filters( 'icc_gg_sign_in_openid_connect_settings_fields', $fields );
	}

	/**
	 * Sanitization callback for settings/option page.
	 *
	 * @param array $input The submitted settings values.
	 *
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$options = array();

		// Loop through settings fields to control what we're saving.
		foreach ( $this->settings_fields as $key => $field ) {
			if ( 'checkboxes' === $field['type'] ) {
				// Only keep values offered by the field. Unticked checkboxes are not submitted.
				$values = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
				$values = array_map( 'sanitize_text_field', array_filter( $values, 'is_scalar' ) );
				$options[ $key ] = array_values( array_intersect( $values, array_keys( $field['options'] ?? array() ) ) );
				continue;
			}

			if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
				// Unchecked checkboxes must store 0; array or missing values are ignored.
				$options[ $key ] = ( 'checkbox' === $field['type'] || 'media' === $field['type'] ) ? 0 : '';
				continue;
			}

			switch ( $field['type'] ) {
				case 'checkbox':
					$options[ $key ] = ( '1' === strval( $input[ $key ] ) ) ? 1 : 0;
					break;

				case 'number':
					$options[ $key ] = absint( $input[ $key ] );
					break;

				case 'select':
					// Only allow values that exist in the defined options.
					if ( isset( $field['options'][ $input[ $key ] ] ) ) {
						$options[ $key ] = sanitize_text_field( $input[ $key ] );
					} else {
						$options[ $key ] = '';
					}
					break;

				case 'media':
					$options[ $key ] = absint( $input[ $key ] );
					break;

				case 'text':
				default:
					$value = trim( $input[ $key ] );

					// URL fields must be sanitized with a URL-aware sanitizer.
					if ( in_array( $key, $this->url_settings_fields, true ) ) {
						$options[ $key ] = esc_url_raw( $value );
					} else {
						$options[ $key ] = sanitize_text_field( $value );
					}
					break;
			}
		}

		return $options;
	}

	/**
	 * Output the options/settings page.
	 *
	 * @return void
	 */
	public function settings_page() {
		// Handle discovery form submission before any output.
		$this->handle_discovery_import();

		wp_enqueue_style( 'icc-gg-sign-in-openid-connect-admin', ICC_GG_SIGN_IN_OPENID_CONNECT_PLUGIN_DIR . 'css/styles-admin.css', array(), ICC_GG_Sign_In_OpenID_Connect::VERSION, 'all' );

		if ( function_exists( 'icc_gg_sign_in_openid_connect_is_rtl_locale' ) && icc_gg_sign_in_openid_connect_is_rtl_locale() ) {
			wp_enqueue_style(
				'icc-gg-sign-in-openid-connect-admin-rtl',
				ICC_GG_SIGN_IN_OPENID_CONNECT_PLUGIN_DIR . 'css/styles-admin-rtl.css',
				array( 'icc-gg-sign-in-openid-connect-admin' ),
				ICC_GG_Sign_In_OpenID_Connect::VERSION,
				'all'
			);
		}

		wp_enqueue_media();
		wp_enqueue_script( 'icc-gg-sign-in-openid-connect-admin', ICC_GG_SIGN_IN_OPENID_CONNECT_PLUGIN_DIR . 'js/scripts-admin.js', array( 'jquery' ), ICC_GG_Sign_In_OpenID_Connect::VERSION, true );
		wp_localize_script(
			'icc-gg-sign-in-openid-connect-admin',
			'iccGgSignInOpenIdConnectAdmin',
			array(
				'chooseLogoTitle' => __( 'Choose Login Button Logo', 'icc-gg-sign-in-openid-connect' ),
				'useThisImage'    => __( 'Use this image', 'icc-gg-sign-in-openid-connect' ),
			)
		);

		$redirect_uri = admin_url( 'admin-ajax.php?action=icc-gg-sign-in-openid-connect-authorize' );

		if ( $this->settings->alternate_redirect_uri ) {
			$redirect_uri = site_url( '/icc-gg-sign-in-openid-connect-authorize' );
		}
		?>
		<div class="wrap">
			<h2><?php print esc_html( get_admin_page_title() ); ?></h2>

			<?php
			// Render discovery document import form.
			$this->render_discovery_form();
			?>

			<form method="post" action="options.php">
				<?php
				settings_fields( $this->settings_field_group );
				do_settings_sections( $this->options_page_name );
				submit_button();
				?>
			</form>

			<h4><?php esc_html_e( 'Notes', 'icc-gg-sign-in-openid-connect' ); ?></h4>

			<p class="description">
				<strong><?php esc_html_e( 'Redirect URI', 'icc-gg-sign-in-openid-connect' ); ?></strong>
				<code><?php print esc_url( $redirect_uri ); ?></code>
			</p>
			<p class="description">
				<strong><?php esc_html_e( 'Login Button Shortcode', 'icc-gg-sign-in-openid-connect' ); ?></strong>
				<code>[icc_gg_sign_in_openid_connect_login_button]</code>
			</p>
			<p class="description">
				<strong><?php esc_html_e( 'Authentication URL Shortcode', 'icc-gg-sign-in-openid-connect' ); ?></strong>
				<code>[icc_gg_sign_in_openid_connect_auth_url]</code>
			</p>

			<?php if ( $this->settings->enable_logging ) { ?>
				<h2><?php esc_html_e( 'Logs', 'icc-gg-sign-in-openid-connect' ); ?></h2>
				<div id="logger-table-wrapper">
					<?php print wp_kses_post( $this->logger->get_logs_table() ); ?>
				</div>

			<?php } ?>

			<hr style="margin-top: 30px;">
			<p style="text-align: center; color: #666; font-size: 12px;">
				<?php esc_html_e( 'ICC.gg Sign-In for OpenID Connect - OpenID Connect SSO Plugin for WordPress', 'icc-gg-sign-in-openid-connect' ); ?><br>
				<a href="https://github.com/ivancarlosti/wordpressiccopenidclient" target="_blank" rel="noopener noreferrer">
					github.com/ivancarlosti/wordpressiccopenidclient
				</a><br>
				<?php echo esc_html( sprintf( 'v%s', ICC_GG_Sign_In_OpenID_Connect::VERSION ) ); ?>
				<?php if ( current_user_can( 'update_plugins' ) ) : ?>
					&middot;
					<a href="<?php echo esc_url( ICC_GG_Sign_In_OpenID_Connect_Github_Updater::check_url() ); ?>">
						<?php esc_html_e( 'Check for updates', 'icc-gg-sign-in-openid-connect' ); ?>
					</a>
				<?php endif; ?>
				<?php $cached_update = ICC_GG_Sign_In_OpenID_Connect_Github_Updater::get_cached_update(); ?>
				<?php if ( $cached_update ) : ?>
					<br>
					<strong>
						<?php
						printf(
							// translators: %s: New version number.
							esc_html__( 'Update available: v%s', 'icc-gg-sign-in-openid-connect' ),
							esc_html( $cached_update['version'] )
						);
						?>
					</strong>
					<?php if ( current_user_can( 'update_plugins' ) ) : ?>
						&middot;
						<a href="<?php echo esc_url( ICC_GG_Sign_In_OpenID_Connect_Github_Updater::update_url() ); ?>">
							<?php esc_html_e( 'Update now', 'icc-gg-sign-in-openid-connect' ); ?>
						</a>
					<?php endif; ?>
					<?php if ( ! empty( $cached_update['url'] ) ) : ?>
						&middot;
						<a href="<?php echo esc_url( $cached_update['url'] ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Release notes', 'icc-gg-sign-in-openid-connect' ); ?>
						</a>
					<?php endif; ?>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Output a standard text field.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_text_field( $field ) {
		?>
		<input type="<?php print esc_attr( $field['type'] ); ?>"
			id="<?php print esc_attr( $field['key'] ); ?>"
			class="large-text<?php echo ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) ? ' disabled' : ''; ?>"
			name="<?php print esc_attr( $field['name'] ); ?>"
			<?php echo ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) ? ' disabled' : ''; ?>
			value="<?php print esc_attr( $this->settings->{ $field['key'] } ); ?>">
		<?php
		$this->do_field_description( $field );
	}

	/**
	 * Output a WordPress media upload field.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_media_field( $field ) {
		$logo_id = absint( $this->settings->{ $field['key'] } );
		$preview = $logo_id ? wp_get_attachment_image( $logo_id, 'thumbnail', false, array( 'class' => 'oidc-logo-preview-img' ) ) : '';
		?>
		<input type="hidden"
			id="<?php print esc_attr( $field['key'] ); ?>"
			name="<?php print esc_attr( $field['name'] ); ?>"
			value="<?php print esc_attr( strval( $logo_id ) ); ?>">
		<button type="button" class="button oidc-media-upload" data-target="<?php print esc_attr( $field['key'] ); ?>">
			<?php esc_html_e( 'Choose Logo', 'icc-gg-sign-in-openid-connect' ); ?>
		</button>
		<button type="button" class="button oidc-media-remove" data-target="<?php print esc_attr( $field['key'] ); ?>"<?php echo $logo_id ? '' : ' style="display:none;"'; ?>>
			<?php esc_html_e( 'Remove Logo', 'icc-gg-sign-in-openid-connect' ); ?>
		</button>
		<div id="oidc-logo-preview" class="oidc-logo-preview"><?php print wp_kses_post( $preview ); ?></div>
		<?php
		$this->do_field_description( $field );
	}

	/**
	 * Output a checkbox for a boolean setting.
	 *  - hidden field is default value so we don't have to check isset() on save.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_checkbox( $field ) {
		$hidden_value = 0;
		if ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) {
			$hidden_value = intval( $this->settings->{ $field['key'] } );
		}
		?>
		<input type="hidden" name="<?php print esc_attr( $field['name'] ); ?>" value="<?php print esc_attr( strval( $hidden_value ) ); ?>">
		<input type="checkbox"
			   id="<?php print esc_attr( $field['key'] ); ?>"
				 name="<?php print esc_attr( $field['name'] ); ?>"
				 <?php echo ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) ? ' disabled="disabled"' : ''; ?>
			   value="1"
			<?php checked( $this->settings->{ $field['key'] }, 1 ); ?>>
		<?php
		$this->do_field_description( $field );
	}

	/**
	 * Output a select control.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_select( $field ) {
		$current_value = isset( $this->settings->{ $field['key'] } ) ? $this->settings->{ $field['key'] } : '';
		?>
		<select
			id="<?php print esc_attr( $field['key'] ); ?>"
			name="<?php print esc_attr( $field['name'] ); ?>"
			<?php echo ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) ? ' disabled' : ''; ?>
			>
			<?php foreach ( $field['options'] as $value => $text ) : ?>
				<option value="<?php print esc_attr( $value ); ?>" <?php selected( $value, $current_value ); ?>><?php print esc_html( $text ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
		$this->do_field_description( $field );
	}

	/**
	 * Output a list of checkboxes, saved as an array of the ticked values.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_checkboxes( $field ) {
		$current_values = (array) $this->settings->{ $field['key'] };
		?>
		<fieldset>
			<legend class="screen-reader-text"><span><?php print esc_html( $field['title'] ); ?></span></legend>
			<?php foreach ( $field['options'] as $value => $text ) : ?>
				<label>
					<input type="checkbox"
						name="<?php print esc_attr( $field['name'] ); ?>[]"
						value="<?php print esc_attr( $value ); ?>"
						<?php checked( in_array( $value, $current_values, true ) ); ?>
						<?php disabled( ! empty( $field['disabled'] ) ); ?>>
					<?php print esc_html( $text ); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<?php
		$this->do_field_description( $field );
	}

	/**
	 * Output the field description, and example if present.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_field_description( $field ) {
		?>
		<p class="description">
			<?php print wp_kses_post( $field['description'] ); ?>
			<?php if ( isset( $field['example'] ) ) : ?>
				<br/><strong><?php esc_html_e( 'Example', 'icc-gg-sign-in-openid-connect' ); ?>: </strong>
				<code><?php print esc_html( $field['example'] ); ?></code>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Output the 'Client Settings' plugin setting section description.
	 *
	 * @return void
	 */
	public function client_settings_description() {
		esc_html_e( 'Enter your OpenID Connect identity provider settings.', 'icc-gg-sign-in-openid-connect' );
	}

	/**
	 * Output the 'WordPress User Settings' plugin setting section description.
	 *
	 * @return void
	 */
	public function user_settings_description() {
		esc_html_e( 'Modify the interaction between OpenID Connect and WordPress users.', 'icc-gg-sign-in-openid-connect' );
	}

	/**
	 * Output the 'Authorization Settings' plugin setting section description.
	 *
	 * @return void
	 */
	public function authorization_settings_description() {
		esc_html_e( 'Control the authorization mechanics of the site.', 'icc-gg-sign-in-openid-connect' );
	}

	/**
	 * Output the 'Log Settings' plugin setting section description.
	 *
	 * @return void
	 */
	public function log_settings_description() {
		esc_html_e( 'Log information about login attempts through ICC.gg Sign-In for OpenID Connect.', 'icc-gg-sign-in-openid-connect' );
	}

	/**
	 * Fetch OpenID Connect discovery document from provider.
	 *
	 * @param string $discovery_url The discovery document URL (.well-known/openid-configuration).
	 *
	 * @return array|WP_Error Array of discovery data on success, WP_Error on failure.
	 */
	private function fetch_discovery_document( $discovery_url ) {
		// Validate URL is provided.
		if ( empty( $discovery_url ) ) {
			return new WP_Error(
				'empty-discovery-url',
				__( 'Please enter a discovery URL.', 'icc-gg-sign-in-openid-connect' )
			);
		}

		// Validate HTTPS in production.
		$parsed_url = wp_parse_url( $discovery_url );
		if ( ! $parsed_url || ! isset( $parsed_url['scheme'] ) ) {
			return new WP_Error(
				'invalid-discovery-url',
				__( 'Invalid discovery URL format.', 'icc-gg-sign-in-openid-connect' )
			);
		}

		// Require HTTPS except in local development.
		$environment_type = function_exists( 'wp_get_environment_type' )
			? wp_get_environment_type()
			: ( defined( 'WP_ENVIRONMENT_TYPE' ) && 'local' === WP_ENVIRONMENT_TYPE ? 'local' : 'production' );
		$is_local_dev     = defined( 'WP_DEBUG' ) && WP_DEBUG === true && 'local' === $environment_type;

		if ( 'https' !== $parsed_url['scheme'] && ! $is_local_dev ) {
			return new WP_Error(
				'discovery-url-not-https',
				__( 'Discovery URL must use HTTPS in production environments.', 'icc-gg-sign-in-openid-connect' )
			);
		}

		// Fetch discovery document.
		$response = $this->http_get(
			$discovery_url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'discovery-fetch-failed',
				sprintf(
					/* translators: %s: error message */
					__( 'Failed to fetch discovery document: %s', 'icc-gg-sign-in-openid-connect' ),
					$response->get_error_message()
				)
			);
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $response_code ) {
			return new WP_Error(
				'discovery-fetch-failed',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Discovery document request returned HTTP %d.', 'icc-gg-sign-in-openid-connect' ),
					$response_code
				)
			);
		}

		// Parse JSON response.
		$body = wp_remote_retrieve_body( $response );
		$discovery = json_decode( $body, true );

		if ( null === $discovery || ! is_array( $discovery ) ) {
			return new WP_Error(
				'discovery-invalid-json',
				__( 'Discovery document is not valid JSON.', 'icc-gg-sign-in-openid-connect' )
			);
		}

		// Validate required fields are present.
		$required_fields = array( 'authorization_endpoint', 'token_endpoint', 'jwks_uri' );
		$missing_fields = array();

		foreach ( $required_fields as $field ) {
			if ( ! isset( $discovery[ $field ] ) || empty( $discovery[ $field ] ) ) {
				$missing_fields[] = $field;
			}
		}

		if ( ! empty( $missing_fields ) ) {
			return new WP_Error(
				'discovery-missing-fields',
				sprintf(
					/* translators: %s: comma-separated list of missing fields */
					__( 'Discovery document is missing required fields: %s', 'icc-gg-sign-in-openid-connect' ),
					implode( ', ', $missing_fields )
				)
			);
		}

		return $discovery;
	}

	/**
	 * Populate plugin settings from discovery document.
	 *
	 * Maps discovery document fields to plugin setting keys.
	 * Does not save to database - only updates in-memory values.
	 *
	 * @param array $discovery The discovery document data.
	 *
	 * @return array Array of setting keys that were populated.
	 */
	private function populate_settings_from_discovery( $discovery ) {
		$populated_fields = array();

		// Map discovery fields to plugin settings.
		$field_mapping = array(
			'authorization_endpoint' => 'endpoint_login',
			'token_endpoint'         => 'endpoint_token',
			'userinfo_endpoint'      => 'endpoint_userinfo',
			'jwks_uri'               => 'endpoint_jwks',
			'issuer'                 => 'issuer',
			'end_session_endpoint'   => 'endpoint_end_session',
		);

		foreach ( $field_mapping as $discovery_key => $setting_key ) {
			if ( isset( $discovery[ $discovery_key ] ) && ! empty( $discovery[ $discovery_key ] ) ) {
				// Update the setting value (not saved yet).
				$this->settings->{ $setting_key } = $discovery[ $discovery_key ];
				$populated_fields[] = $setting_key;
			}
		}

		return $populated_fields;
	}

	/**
	 * Handle discovery document import form submission.
	 *
	 * Checks if the discovery form was submitted, validates it,
	 * fetches the discovery document, and populates settings.
	 *
	 * @return void
	 */
	private function handle_discovery_import() {
		// Check if discovery form was submitted.
		if ( ! isset( $_POST['oidc_discovery_submit'] ) ) {
			return;
		}

		// Verify nonce.
		if (
			! isset( $_POST['oidc_discovery_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['oidc_discovery_nonce'] ) ), 'oidc_discovery_import' )
		) {
			add_settings_error(
				'icc-gg-sign-in-openid-connect',
				'invalid-nonce',
				__( 'Security check failed. Please try again.', 'icc-gg-sign-in-openid-connect' ),
				'error'
			);
			return;
		}

		// Get discovery URL from form.
		$discovery_url = isset( $_POST['oidc_discovery_url'] )
			? esc_url_raw( wp_unslash( $_POST['oidc_discovery_url'] ) )
			: '';

		// Fetch discovery document.
		$discovery = $this->fetch_discovery_document( $discovery_url );

		if ( is_wp_error( $discovery ) ) {
			add_settings_error(
				'icc-gg-sign-in-openid-connect',
				$discovery->get_error_code(),
				$discovery->get_error_message(),
				'error'
			);
			return;
		}

		// Populate settings from discovery document.
		$populated_fields = $this->populate_settings_from_discovery( $discovery );

		// Log the import.
		$this->logger->log(
			sprintf(
				/* translators: 1: discovery document URL, 2: comma-separated list of populated settings fields. */
				__( 'Configuration loaded from discovery URL: %1$s. Populated fields: %2$s', 'icc-gg-sign-in-openid-connect' ),
				$discovery_url,
				implode( ', ', $populated_fields )
			),
			'discovery-import'
		);

		// Show success message.
		$field_count = count( $populated_fields );
		add_settings_error(
			'icc-gg-sign-in-openid-connect',
			'discovery-success',
			sprintf(
				/* translators: %d: number of fields populated */
				_n(
					'Configuration loaded successfully! %d field was populated. Review the settings below and click "Save Changes" to apply.',
					'Configuration loaded successfully! %d fields were populated. Review the settings below and click "Save Changes" to apply.',
					$field_count,
					'icc-gg-sign-in-openid-connect'
				),
				$field_count
			),
			'success'
		);
	}

	/**
	 * Render the discovery document import form.
	 *
	 * Outputs HTML form for importing configuration from discovery document.
	 * Collapsed by default if endpoint_login is already configured.
	 *
	 * @return void
	 */
	private function render_discovery_form() {
		// Auto-expand if plugin is not yet configured.
		$is_configured = ! empty( $this->settings->endpoint_login );
		$open_attribute = $is_configured ? '' : ' open';
		?>
		<details<?php echo esc_attr( $open_attribute ); ?> class="oidc-discovery-section">
			<summary class="oidc-discovery-summary">
				⚡ <?php esc_html_e( 'Quick Setup: Import from Discovery Document', 'icc-gg-sign-in-openid-connect' ); ?>
			</summary>
			<div class="notice notice-info inline oidc-discovery-content">
				<p>
					<?php esc_html_e( 'Auto-populate endpoint settings from your identity provider\'s OpenID Connect discovery document. After loading, review the populated fields below and click "Save Changes" to apply.', 'icc-gg-sign-in-openid-connect' ); ?>
				</p>
				<form method="post" action="">
					<?php wp_nonce_field( 'oidc_discovery_import', 'oidc_discovery_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="oidc_discovery_url">
									<?php esc_html_e( 'Discovery URL', 'icc-gg-sign-in-openid-connect' ); ?>
								</label>
							</th>
							<td>
								<input
									type="url"
									id="oidc_discovery_url"
									name="oidc_discovery_url"
									class="regular-text oidc-discovery-url-input"
									placeholder="https://your-idp.com/.well-known/openid-configuration"
								/>
								<p class="description">
									<?php esc_html_e( 'Enter your identity provider\'s OpenID Connect discovery endpoint URL.', 'icc-gg-sign-in-openid-connect' ); ?>
									<br>
									<strong><?php esc_html_e( 'Examples:', 'icc-gg-sign-in-openid-connect' ); ?></strong>
									<br>
									• Auth0: <code>https://{tenant}.{region}.auth0.com/.well-known/openid-configuration</code>
									<br>
									• Keycloak: <code>https://{domain}/realms/{realm}/.well-known/openid-configuration</code>
									<br>
									• Okta: <code>https://{domain}/.well-known/openid-configuration</code>
								</p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Load Configuration', 'icc-gg-sign-in-openid-connect' ), 'secondary', 'oidc_discovery_submit', false ); ?>
				</form>
			</div>
		</details>
		<hr class="oidc-discovery-separator">
		<?php
	}
}
