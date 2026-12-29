<?php
/**
 * Login form and login button handling class.
 *
 * @package   ICC_GG_Sign_In_OpenID_Connect
 * @category  Login
 * @author    Ivan Carlos
 * @copyright 2007-2026 Ivan Carlos Consultoria
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

/**
 * ICC_GG_Sign_In_OpenID_Connect_Login_Form class.
 *
 * Login form and login button handling.
 *
 * @package ICC_GG_Sign_In_OpenID_Connect
 * @category  Login
 */
class ICC_GG_Sign_In_OpenID_Connect_Login_Form {

	/**
	 * The Roles Allowed to Use a Password value for users with no role on the site.
	 *
	 * @var string
	 */
	const NO_ROLE = '_no_role';

	/**
	 * Plugin settings object.
	 *
	 * @var ICC_GG_Sign_In_OpenID_Connect_Option_Settings
	 */
	private $settings;

	/**
	 * Plugin client wrapper instance.
	 *
	 * @var ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper
	 */
	private $client_wrapper;

	/**
	 * The client object instance.
	 *
	 * @var ICC_GG_Sign_In_OpenID_Connect_Client
	 */
	private $client;

	/**
	 * Whether the login form should be removed from the DOM.
	 *
	 * Set when login-error is present in the URL during auto-login mode.
	 *
	 * @var bool
	 */
	private $should_remove_form = false;

	/**
	 * Whether a WooCommerce login button has been printed on this page.
	 *
	 * @var bool
	 */
	private $woocommerce_button_used = false;

	/**
	 * The ID of the user the current login authenticated with an Application Password.
	 *
	 * @var int
	 */
	private $application_password_user_id = 0;

	/**
	 * The class constructor.
	 *
	 * @param ICC_GG_Sign_In_OpenID_Connect_Option_Settings $settings       A plugin settings object instance.
	 * @param ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper  $client_wrapper A plugin client wrapper object instance.
	 * @param ICC_GG_Sign_In_OpenID_Connect_Client          $client         A plugin client object instance.
	 */
	public function __construct( $settings, $client_wrapper, $client ) {
		$this->settings = $settings;
		$this->client_wrapper = $client_wrapper;
		$this->client = $client;
	}

	/**
	 * Create an instance of the ICC_GG_Sign_In_OpenID_Connect_Login_Form class.
	 *
	 * @param ICC_GG_Sign_In_OpenID_Connect_Option_Settings $settings       A plugin settings object instance.
	 * @param ICC_GG_Sign_In_OpenID_Connect_Client_Wrapper  $client_wrapper A plugin client wrapper object instance.
	 * @param ICC_GG_Sign_In_OpenID_Connect_Client          $client         A plugin client object instance.
	 *
	 * @return void
	 */
	public static function register( $settings, $client_wrapper, $client ) {
		$login_form = new self( $settings, $client_wrapper, $client );

		// Alter the login form as dictated by settings.
		add_filter( 'login_message', array( $login_form, 'handle_login_page' ), 99 );

		// Add a shortcode for the login button.
		add_shortcode( 'icc_gg_sign_in_openid_connect_login_button', array( $login_form, 'make_login_button' ) );

		// Enqueue scripts for the login page.
		add_action( 'login_enqueue_scripts', array( $login_form, 'enqueue_login_scripts' ) );

		// Add the login button to the WooCommerce login forms, or skip My Account's form with auto login.
		if ( 'auto' === $settings->woocommerce_login ) {
			add_action( 'template_redirect', array( $login_form, 'handle_redirect_woocommerce_auto' ) );
			add_filter( 'woocommerce_logout_default_redirect_url', array( $login_form, 'woocommerce_logout_redirect_url' ) );
			add_action( 'woocommerce_before_checkout_form', array( $login_form, 'replace_checkout_login_form' ), 9 );
			add_filter( 'render_block_woocommerce/checkout', array( $login_form, 'add_checkout_block_login' ) );
			add_action( 'wp_footer', array( $login_form, 'print_woocommerce_styles' ) );
		} elseif ( in_array( $settings->woocommerce_login, array( 'start', 'end' ), true ) ) {
			add_action( 'woocommerce_login_form_' . $settings->woocommerce_login, array( $login_form, 'print_login_button' ) );
			add_action( 'wp_footer', array( $login_form, 'print_woocommerce_styles' ) );
		}

		// Block password logins and password resets for the users set by the Password Login setting.
		if ( in_array( $settings->password_login, array( 'linked', 'roles' ), true ) ) {
			add_filter( 'authenticate', array( $login_form, 'start_password_login_check' ), PHP_INT_MIN );
			add_action( 'application_password_did_authenticate', array( $login_form, 'record_application_password_login' ) );
			add_filter( 'authenticate', array( $login_form, 'block_password_login' ), 30, 2 );
			add_filter( 'allow_password_reset', array( $login_form, 'block_password_reset' ), 10, 2 );
		}

		// Remove the standard WordPress login/password form when configured to show only the OIDC button.
		if ( 'button_only' === $login_form->settings->login_type ) {
			$login_form->should_remove_form = true;
		}

		$login_form->handle_redirect_login_type_auto();
	}

	/**
	 * Auto Login redirect.
	 *
	 * @return void
	 */
	public function handle_redirect_login_type_auto() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth login flow; nonces not applicable.
		if ( 'wp-login.php' == $GLOBALS['pagenow']
			&& ( 'auto' == $this->settings->login_type || ! empty( $_GET['force_redirect'] ) )
			// Leave logout, post password protected authentication and the actions sites add to the filter alone.
			&& ! $this->is_auto_login_skip_action()
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WP Login Form doesn't have a nonce.
			&& ! isset( $_POST['wp-submit'] ) ) {
			if ( ! isset( $_GET['login-error'] ) ) {
				wp_redirect( $this->client_wrapper->get_authentication_url() ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Redirect to external IDP authentication URL.
				exit;
			} else {
				$this->should_remove_form = true;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Whether the request is for a wp-login.php screen that Auto Login leaves alone.
	 *
	 * A request matches by the action in its query string, or by the screen WordPress shows for it: a reset key shows the reset password screen (resetpass) and checkemail the "Check your email" screen, whatever the action says. Names WordPress handles as one screen (rp and resetpass, lostpassword and retrievepassword) match each other. So sites can list the screens they mean without knowing which address WordPress uses for each.
	 *
	 * @return bool
	 */
	private function is_auto_login_skip_action() {
		$action = '';
		if ( isset( $_GET['action'] ) && is_string( $_GET['action'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Only compared strictly with a list of action names, as WordPress reads it.
			$action = $_GET['action'];
		}

		// The screen WordPress shows, in its order: a checkemail argument wins over a reset key.
		$resolved = $action;
		if ( isset( $_GET['key'] ) ) {
			$resolved = 'resetpass';
		}
		if ( isset( $_GET['checkemail'] ) ) {
			$resolved = 'checkemail';
		}

		if ( '' === $action && '' === $resolved ) {
			return false;
		}

		$skip = $this->get_auto_login_skip_actions();

		// WordPress shows the same screen for each pair of names, so listing either one covers both.
		foreach ( array( array( 'rp', 'resetpass' ), array( 'lostpassword', 'retrievepassword' ) ) as $pair ) {
			if ( in_array( $pair[0], $skip, true ) || in_array( $pair[1], $skip, true ) ) {
				$skip = array_merge( $skip, $pair );
			}
		}

		return in_array( $action, $skip, true ) || in_array( $resolved, $skip, true );
	}

	/**
	 * The wp-login.php actions Auto Login leaves alone, so other screens on wp-login.php keep working.
	 *
	 * Logout and post password protected authentication are always left alone.
	 *
	 * @return array
	 */
	private function get_auto_login_skip_actions() {
		$actions = array( 'logout', 'postpass' );

		/**
		 * Filters the wp-login.php actions that Auto Login and Force Redirect don't send to the identity provider.
		 *
		 * Add the actions of screens that must keep working, such as lostpassword, checkemail and resetpass for password resets, or another plugin's action. A request is left alone when its action query argument is listed, or the screen WordPress shows for it: resetpass for a reset key, checkemail for a checkemail argument. Listing rp or resetpass covers both, as does lostpassword or retrievepassword. Runs on init, on wp-login.php requests with an action, key or checkemail query argument while Auto Login is on or the request has force_redirect, so add callbacks before init. Actions can only be added: logout and postpass stay whatever the filter returns, and a value that isn't an array is ignored.
		 *
		 * @param array $actions The wp-login.php actions to leave alone. Default logout and postpass.
		 */
		$filtered = apply_filters( 'icc_gg_sign_in_openid_connect_auto_login_skip_actions', $actions );

		if ( is_array( $filtered ) ) {
			$actions = array_merge( $actions, $filtered );
		}

		return $actions;
	}

	/**
	 * WooCommerce Auto Login redirect.
	 *
	 * Sends logged out visitors on the WooCommerce My Account page straight to the
	 * identity provider instead of showing the WooCommerce login form.
	 *
	 * @return void
	 */
	public function handle_redirect_woocommerce_auto() {
		if ( is_user_logged_in()
			|| ! function_exists( 'is_account_page' ) || ! is_account_page()
			// Keep the WooCommerce lost password and reset password forms.
			|| is_wc_endpoint_url( 'lost-password' )
			// Don't redirect form submissions.
			|| ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		wp_redirect( $this->client_wrapper->get_authentication_url( array( 'redirect_to' => $this->get_woocommerce_auto_redirect_to() ) ) );
		exit;
	}

	/**
	 * Where to return the user after a WooCommerce Auto Login.
	 *
	 * Honours a safe redirect_to on the request, which the checkout block's "Log in" link
	 * sets to the checkout page. Otherwise returns to the My Account page that was asked
	 * for, endpoint included, such as an order linked from an email.
	 *
	 * @return string
	 */
	private function get_woocommerce_auto_redirect_to() {
		global $wp;

		if ( isset( $_GET['redirect_to'] ) && is_string( $_GET['redirect_to'] ) ) {
			$requested = wp_validate_redirect( esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ), '' );
			if ( ! empty( $requested ) ) {
				return $requested;
			}
		}

		if ( empty( $wp->request ) ) {
			return wc_get_page_permalink( 'myaccount' );
		}

		$query = array_diff_key( wp_unslash( $_GET ), array( 'redirect_to' => '' ) );
		return home_url( add_query_arg( urlencode_deep( $query ), trailingslashit( $wp->request ) ) );
	}

	/**
	 * Show only the login button on the WooCommerce checkout page with Auto Login.
	 *
	 * Checkout can't send visitors straight to the identity provider, because guests must
	 * still be able to check out, so the checkout login form is replaced by the login button.
	 * Like the form, it is only shown when WooCommerce's checkout login reminder is on.
	 *
	 * @return void
	 */
	public function replace_checkout_login_form() {
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );

		echo $this->make_checkout_login(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in make_checkout_login().
	}

	/**
	 * Add the login button above the WooCommerce checkout block with Auto Login.
	 *
	 * The checkout block is built in the browser and doesn't run the classic checkout
	 * hooks, so the button is added to the block's server output instead.
	 *
	 * @param string $block_content The checkout block's HTML.
	 *
	 * @return string
	 */
	public function add_checkout_block_login( $block_content ) {
		return $this->make_checkout_login() . $block_content;
	}

	/**
	 * The "Returning customer?" message and login button for the checkout page.
	 *
	 * Empty for logged in users, when WooCommerce's checkout login reminder is off, or when
	 * WooCommerce is inactive, since its checkout page and settings outlive it.
	 *
	 * @return string
	 */
	private function make_checkout_login() {
		if ( is_user_logged_in()
			|| ! function_exists( 'wc_get_checkout_url' )
			|| 'yes' !== get_option( 'woocommerce_enable_checkout_login_reminder' ) ) {
			return '';
		}

		$this->woocommerce_button_used = true;

		$message = '<p>' . esc_html__( 'Returning customer?', 'icc-gg-sign-in-openid-connect' ) . '</p>';
		$button  = $this->make_login_button( array( 'redirect_to' => wc_get_checkout_url() ) );

		return wp_kses_post( '<div class="icc-gg-sign-in-openid-connect-woocommerce-login icc-gg-sign-in-openid-connect-checkout-login">' . $message . $button . '</div>' );
	}

	/**
	 * Send users to the home page after logging out of WooCommerce.
	 *
	 * WooCommerce returns to My Account by default, which would send them straight back to
	 * the identity provider. Other logout redirects are left alone.
	 *
	 * @param string $redirect_url The URL WooCommerce redirects to after logging out.
	 *
	 * @return string
	 */
	public function woocommerce_logout_redirect_url( $redirect_url ) {
		if ( wc_get_page_permalink( 'myaccount' ) === $redirect_url ) {
			return home_url( '/' );
		}
		return $redirect_url;
	}

	/**
	 * Forget any earlier Application Password login when a new login starts.
	 *
	 * A request can log in more than once, for example with XML-RPC system.multicall,
	 * so an Application Password login must only count for the login it happened in.
	 *
	 * @param WP_User|WP_Error|null $user The result of the earlier authentication checks.
	 *
	 * @return WP_User|WP_Error|null
	 */
	public function start_password_login_check( $user ) {
		$this->application_password_user_id = 0;
		return $user;
	}

	/**
	 * Record the user the current login authenticated with an Application Password.
	 *
	 * @param WP_User $user The user who authenticated.
	 *
	 * @return void
	 */
	public function record_application_password_login( $user ) {
		$this->application_password_user_id = $user instanceof WP_User ? $user->ID : 0;
	}

	/**
	 * Block password logins for users who must log in with OpenID Connect.
	 *
	 * Decides from the account the user name or email names, not from whether the password
	 * was right, so a blocked user gets the same answer for a right and a wrong password.
	 * Otherwise the answer would confirm a guessed password, which matters if the setting is
	 * turned off later or the password is used elsewhere. The cost is that the login form shows
	 * which accounts must use OpenID Connect, as WordPress already shows which accounts exist.
	 *
	 * OpenID Connect logins don't use this filter, and a user's own Application Passwords are still allowed.
	 *
	 * @param WP_User|WP_Error|null $user     The result of the earlier authentication checks.
	 * @param string                $username The user name or email address being logged in with.
	 *
	 * @return WP_User|WP_Error|null
	 */
	public function block_password_login( $user, $username = '' ) {
		if ( $user instanceof WP_User && $user->ID === $this->application_password_user_id ) {
			return $user;
		}

		$account = $user instanceof WP_User ? $user : $this->get_user_by_login_name( $username );
		if ( ! $account instanceof WP_User || ! $this->is_password_login_blocked( $account ) ) {
			return $user;
		}

		return new WP_Error( 'password-login-blocked', $this->get_password_login_blocked_message() );
	}

	/**
	 * Find the user a login names, the way WordPress does: by user name, then by email address.
	 *
	 * @param mixed $username The user name or email address being logged in with.
	 *
	 * @return WP_User|false
	 */
	private function get_user_by_login_name( $username ) {
		if ( ! is_string( $username ) || '' === $username ) {
			return false;
		}

		$user = get_user_by( 'login', $username );
		if ( ! $user && is_email( $username ) ) {
			$user = get_user_by( 'email', $username );
		}

		return $user;
	}

	/**
	 * Block password resets for users who must log in with OpenID Connect.
	 *
	 * Stops reset emails being sent for a password the user can't log in with.
	 *
	 * @param bool|WP_Error $allow   Whether the password can be reset.
	 * @param int           $user_id The ID of the user resetting their password.
	 *
	 * @return bool|WP_Error
	 */
	public function block_password_reset( $allow, $user_id ) {
		$user = get_userdata( $user_id );
		if ( true !== $allow || ! $user instanceof WP_User || ! $this->is_password_login_blocked( $user ) ) {
			return $allow;
		}

		return new WP_Error( 'password-reset-blocked', $this->get_password_login_blocked_message() );
	}

	/**
	 * Whether the Password Login setting blocks this user from using a password.
	 *
	 * @param WP_User $user The user.
	 *
	 * @return bool
	 */
	private function is_password_login_blocked( WP_User $user ) {
		if ( 'linked' === $this->settings->password_login ) {
			return (bool) get_user_option( 'icc-gg-sign-in-openid-connect-subject-identity', $user->ID );
		}

		if ( 'roles' !== $this->settings->password_login ) {
			return false;
		}

		$allowed_roles = (array) $this->settings->password_login_roles;

		// A user with no role on this site, for example a multisite super admin, is blocked unless ticked.
		if ( empty( $user->roles ) ) {
			return ! in_array( self::NO_ROLE, $allowed_roles, true );
		}

		// Any role not ticked under Roles Allowed to Use a Password.
		return (bool) array_diff( $user->roles, $allowed_roles );
	}

	/**
	 * The message shown to users whose password login or password reset is blocked.
	 *
	 * @return string
	 */
	private function get_password_login_blocked_message() {
		$button_text = apply_filters( 'icc_gg_sign_in_openid_connect_login_button_text', $this->get_login_button_text() );

		// translators: %s is the text of the OpenID Connect login button.
		return sprintf( __( 'Please log in with the "%s" button.', 'icc-gg-sign-in-openid-connect' ), esc_html( $button_text ) );
	}

	/**
	 * The admin-configured login button text, or the default text.
	 *
	 * @return string
	 */
	private function get_login_button_text() {
		return ! empty( trim( $this->settings->login_button_text ?? '' ) )
			? $this->settings->login_button_text
			: __( 'Login with OpenID Connect', 'icc-gg-sign-in-openid-connect' );
	}

	/**
	 * Implements filter login_message.
	 *
	 * @param string $message The text message to display on the login page.
	 *
	 * @return string
	 */
	public function handle_login_page( $message ) {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Error display on login form; nonces not applicable.
		if ( isset( $_GET['login-error'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Error display on login form; nonces not applicable.
			$error_code = sanitize_text_field( wp_unslash( $_GET['login-error'] ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Error display on login form; nonces not applicable.
			$error_message = ! empty( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : __( 'Unknown error.', 'icc-gg-sign-in-openid-connect' );
			$message .= $this->make_error_output( $error_code, $error_message );

			// If the user is already logged in with another account at the IDP,
			// or the email domain is not allowed, provide a link to logout from
			// the IDP first so they can try with a different account.
			if ( in_array( $error_code, array( 'cannot-authorize', 'email-domain-not-allowed' ), true ) && ! empty( $this->settings->endpoint_end_session ) ) {
				$message .= $this->make_idp_logout_link();
			}
		}

		// Login button is appended to existing messages in case of error.
		$message .= $this->make_login_button();

		return $message;
	}

	/**
	 * Display an error message to the user.
	 *
	 * @param string $error_code    The error code.
	 * @param string $error_message The error message test.
	 *
	 * @return string
	 */
	public function make_error_output( $error_code, $error_message ) {

		ob_start();
		?>
		<div id="login_error"><?php // translators: %1$s is the error code from the IDP. ?>
			<strong><?php printf( esc_html__( 'ERROR (%1$s)', 'icc-gg-sign-in-openid-connect' ), esc_html( $error_code ) ); ?>: </strong>
			<?php print esc_html( $error_message ); ?>
		</div>
		<?php
		return wp_kses_post( ob_get_clean() );
	}

	/**
	 * Display a link to logout from the Identity Provider.
	 *
	 * Used when the user is already logged in with a different account
	 * at the IDP and needs to logout before trying again.
	 *
	 * @return string
	 */
	public function make_idp_logout_link() {

		$end_session_url = $this->settings->endpoint_end_session;
		$separator = ( false === strpos( $end_session_url, '?' ) ) ? '?' : '&';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Error display on login form; nonces not applicable.
		if ( ! empty( $_GET['idp-logout-id'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Error display on login form; nonces not applicable.
			$transient_key = sanitize_text_field( wp_unslash( $_GET['idp-logout-id'] ) );
			$id_token = get_transient( 'icc-gg-sign-in-openid-connect-idp-logout--' . $transient_key );
			if ( ! empty( $id_token ) ) {
				$logout_url = $end_session_url . $separator . 'id_token_hint=' . urlencode( $id_token ) . '&post_logout_redirect_uri=' . urlencode( wp_login_url() );
			} else {
				$logout_url = $end_session_url . $separator . 'post_logout_redirect_uri=' . urlencode( wp_login_url() );
			}
		} else {
			$logout_url = $end_session_url . $separator . 'post_logout_redirect_uri=' . urlencode( wp_login_url() );
		}

		ob_start();
		?>
		<div class="message" style="margin-top: 10px;">
			<p>
				<?php esc_html_e( 'You may be logged in with a different account on the identity provider. Please logout from the identity provider first, then try again.', 'icc-gg-sign-in-openid-connect' ); ?>
			</p>
			<p style="text-align: center;">
				<a href="<?php echo esc_url( $logout_url ); ?>" class="button">
					<?php esc_html_e( 'Logout from Identity Provider', 'icc-gg-sign-in-openid-connect' ); ?>
				</a>
			</p>
		</div>
		<?php
		return wp_kses_post( ob_get_clean() );
	}

	/**
	 * Create a login button (link).
	 *
	 * @param array $atts Array of optional attributes to override login buton
	 * functionality when used by shortcode.
	 *
	 * @return string
	 */
	public function make_login_button( $atts = array() ) {

		$atts = shortcode_atts(
			array(
				'button_text'    => $this->get_login_button_text(),
				'logo'           => ! empty( $this->settings->login_button_logo ) ? $this->settings->login_button_logo : 0,
				'endpoint_login' => $this->settings->endpoint_login,
				'scope'          => $this->settings->scope,
				'client_id'      => $this->settings->client_id,
				'redirect_uri'   => $this->client->get_redirect_uri(),
				'redirect_to'    => $this->client_wrapper->get_redirect_to(),
				'acr_values'     => $this->settings->acr_values,
			),
			$atts,
			'icc_gg_sign_in_openid_connect_login_button'
		);

		$text = apply_filters( 'icc_gg_sign_in_openid_connect_login_button_text', $atts['button_text'] );
		$text = esc_html( $text );

		$logo_id   = absint( apply_filters( 'icc_gg_sign_in_openid_connect_login_button_logo_id', $atts['logo'] ) );
		$logo_html = '';
		if ( $logo_id ) {
			$logo_html = wp_get_attachment_image(
				$logo_id,
				'thumbnail',
				false,
				array(
					'class' => 'oidc-login-button-logo',
					'alt'   => '',
					'style' => 'height:1.25em;width:auto;vertical-align:middle;margin-right:6px;',
				)
			);
		}

		$href = $this->client_wrapper->get_authentication_url(
			array(
				'endpoint_login' => $atts['endpoint_login'],
				'scope'          => $atts['scope'],
				'client_id'      => $atts['client_id'],
				'redirect_uri'   => $atts['redirect_uri'],
				'redirect_to'    => $atts['redirect_to'],
				'acr_values'     => $atts['acr_values'],
			)
		);
		$href = esc_url( $href );

		$button_content = trim( $logo_html . ' ' . $text );

		$login_button = sprintf(
			'<div class="icc-gg-sign-in-openid-connect-login-button" style="margin: 1em 0; text-align: center;"><a class="button button-large" href="%1$s">%2$s</a></div>',
			$href,
			$button_content
		);

		return $login_button;
	}

	/**
	 * Print the login button with an "or" divider between it and the login form.
	 *
	 * Used on the WooCommerce My Account and checkout login forms, and returns the user to
	 * the page they logged in from.
	 *
	 * @return void
	 */
	public function print_login_button() {
		$this->woocommerce_button_used = true;

		$divider = '<div class="icc-gg-sign-in-openid-connect-login-divider"><span>' . esc_html__( 'or', 'icc-gg-sign-in-openid-connect' ) . '</span></div>';
		$button  = $this->make_login_button( array( 'redirect_to' => get_permalink() ) );

		// At the top of the form the divider goes under the button, at the bottom it goes above.
		$output = 'woocommerce_login_form_start' === current_action() ? $button . $divider : $divider . $button;

		echo wp_kses_post( '<div class="icc-gg-sign-in-openid-connect-woocommerce-login">' . $output . '</div>' );
	}

	/**
	 * Print the default CSS for the WooCommerce login buttons and the "or" divider.
	 *
	 * The button gets a plain outlined button shape in the link colour, so it looks like a
	 * button on pages where the theme doesn't style it, such as above the checkout block.
	 * The button rules use :where(), so any theme rule for the button overrides them.
	 *
	 * On the checkout the button is left aligned under "Returning customer?", like the rest
	 * of the checkout. The login button's wrapper centres it with an inline style, so that
	 * rule needs !important.
	 *
	 * @return void
	 */
	public function print_woocommerce_styles() {
		if ( ! $this->woocommerce_button_used ) {
			return;
		}
		echo '<style id="icc-gg-sign-in-openid-connect-woocommerce-login">'
			. ':where(.icc-gg-sign-in-openid-connect-woocommerce-login) :where(.button){display:inline-block;padding:0.618em 1em;border:1px solid currentColor;border-radius:3px;line-height:1.2;font-weight:600;text-decoration:none;cursor:pointer}'
			. '.icc-gg-sign-in-openid-connect-checkout-login .icc-gg-sign-in-openid-connect-login-button{text-align:left!important}'
			. '.icc-gg-sign-in-openid-connect-login-divider{display:flex;align-items:center;gap:0.75em;margin:1.25em 0;color:#767676;font-size:0.9em}.icc-gg-sign-in-openid-connect-login-divider::before,.icc-gg-sign-in-openid-connect-login-divider::after{content:"";flex:1;border-top:1px solid #ddd}'
			. '</style>';
	}

	/**
	 * Enqueue inline script to remove the login form from the DOM.
	 *
	 * Only enqueues the script when login-error is present during auto-login mode.
	 *
	 * @return void
	 */
	public function enqueue_login_scripts() {
		if ( function_exists( 'icc_gg_sign_in_openid_connect_is_rtl_locale' ) && icc_gg_sign_in_openid_connect_is_rtl_locale() ) {
			wp_enqueue_style(
				'icc-gg-sign-in-openid-connect-login-rtl',
				ICC_GG_SIGN_IN_OPENID_CONNECT_PLUGIN_DIR . 'css/styles-login-rtl.css',
				array(),
				ICC_GG_Sign_In_OpenID_Connect::VERSION,
				'all'
			);
		}

		if ( ! $this->should_remove_form ) {
			return;
		}

		wp_register_script( 'icc-gg-sign-in-openid-connect-login-form', false, array(), ICC_GG_Sign_In_OpenID_Connect::VERSION, true );
		wp_enqueue_script( 'icc-gg-sign-in-openid-connect-login-form' );
		wp_add_inline_script(
			'icc-gg-sign-in-openid-connect-login-form',
			'(function(){var u=document.getElementById("user_login");if(u&&u.form){var f=u.form;if(f.parentNode){f.parentNode.removeChild(f);}}var n=document.getElementById("nav");if(n&&n.parentNode){n.parentNode.removeChild(n);}})();'
		);
	}
}
