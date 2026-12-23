<?php
/**
 * Kanzoo login and registration.
 *
 * Overrides WooCommerce `myaccount/form-login.php`. Field names, nonces and hooks match
 * WooCommerce exactly, so authentication, validation and social login integrations that
 * hook `woocommerce_login_form_start` and friends keep working.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_layout       = (string) Settings::get( 'account', 'auth_layout', 'split' );
$kcp_registration = 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
$kcp_generate_pw  = 'yes' === get_option( 'woocommerce_registration_generate_password' );
$kcp_tabs         = $kcp_registration && 'tabs' === $kcp_layout;
$kcp_registering  = $kcp_tabs && isset( $_POST['register'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only decides which of the two forms is in front after a failed attempt.

do_action( 'woocommerce_before_customer_login_form' );
?>
<div class="kcp-auth kcp-auth--<?php echo esc_attr( $kcp_registration ? $kcp_layout : 'single' ); ?>">

	<?php if ( $kcp_tabs ) : ?>
		<div class="kcp-auth__tabs" role="tablist" aria-label="<?php esc_attr_e( 'Account access', 'kanzoo-commerce-pages' ); ?>">
			<button type="button" class="kcp-auth__tab<?php echo $kcp_registering ? '' : ' is-active'; ?>" role="tab" id="kcp-tab-login" aria-selected="<?php echo $kcp_registering ? 'false' : 'true'; ?>" aria-controls="kcp-panel-login"<?php echo $kcp_registering ? ' tabindex="-1"' : ''; ?> data-kcp-auth-tab="login">
				<?php echo esc_html( Settings::text( 'account', 'login_heading' ) ); ?>
			</button>
			<button type="button" class="kcp-auth__tab<?php echo $kcp_registering ? ' is-active' : ''; ?>" role="tab" id="kcp-tab-register" aria-selected="<?php echo $kcp_registering ? 'true' : 'false'; ?>" aria-controls="kcp-panel-register"<?php echo $kcp_registering ? '' : ' tabindex="-1"'; ?> data-kcp-auth-tab="register">
				<?php echo esc_html( Settings::text( 'account', 'register_heading' ) ); ?>
			</button>
		</div>
	<?php endif; ?>

	<div class="kcp-auth__panel u-column1 col-1"
		id="kcp-panel-login"
		<?php echo $kcp_tabs ? 'role="tabpanel" aria-labelledby="kcp-tab-login"' : ''; ?>
		<?php echo $kcp_registering ? 'hidden' : ''; ?>>

		<h2 class="kcp-auth__title"><?php echo esc_html( Settings::text( 'account', 'login_heading' ) ); ?></h2>

		<form class="woocommerce-form woocommerce-form-login login kcp-form" method="post" novalidate>

			<?php do_action( 'woocommerce_login_form_start' ); ?>

			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide kcp-field">
				<label for="username"><?php esc_html_e( 'Username or email address', 'kanzoo-commerce-pages' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="username" id="username" autocomplete="username" value="<?php echo ( ! empty( $_POST['username'] ) && is_string( $_POST['username'] ) ) ? esc_attr( wp_unslash( $_POST['username'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- repopulating the login field after a failed attempt, escaped on output. ?>" required aria-required="true" />
			</p>

			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide kcp-field">
				<label for="password"><?php esc_html_e( 'Password', 'kanzoo-commerce-pages' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input class="woocommerce-Input woocommerce-Input--text input-text" type="password" name="password" id="password" autocomplete="current-password" required aria-required="true" />
			</p>

			<?php do_action( 'woocommerce_login_form' ); ?>

			<p class="form-row kcp-auth__actions">
				<?php wp_nonce_field( 'woocommerce-login', 'woocommerce-login-nonce' ); ?>
				<label class="woocommerce-form__label woocommerce-form__label-for-checkbox woocommerce-form-login__rememberme kcp-checkbox">
					<input class="woocommerce-form__input woocommerce-form__input-checkbox kcp-checkbox__input" name="rememberme" type="checkbox" id="rememberme" value="forever" />
					<span class="kcp-checkbox__label"><?php esc_html_e( 'Remember me', 'kanzoo-commerce-pages' ); ?></span>
				</label>
				<button type="submit" class="woocommerce-button button woocommerce-form-login__submit kcp-button kcp-button--primary" name="login" value="<?php esc_attr_e( 'Log in', 'kanzoo-commerce-pages' ); ?>">
					<?php esc_html_e( 'Log in', 'kanzoo-commerce-pages' ); ?>
				</button>
			</p>

			<p class="woocommerce-LostPassword lost_password kcp-auth__lost">
				<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Lost your password?', 'kanzoo-commerce-pages' ); ?></a>
			</p>

			<?php do_action( 'woocommerce_login_form_end' ); ?>

		</form>
	</div>

	<?php if ( $kcp_registration ) : ?>
		<div class="kcp-auth__panel u-column2 col-2"
			id="kcp-panel-register"
			<?php echo $kcp_tabs ? 'role="tabpanel" aria-labelledby="kcp-tab-register"' : ''; ?>
			<?php echo $kcp_tabs && ! $kcp_registering ? 'hidden' : ''; ?>>

			<h2 class="kcp-auth__title"><?php echo esc_html( Settings::text( 'account', 'register_heading' ) ); ?></h2>

			<form method="post" class="woocommerce-form woocommerce-form-register register kcp-form" <?php do_action( 'woocommerce_register_form_tag' ); ?>>

				<?php do_action( 'woocommerce_register_form_start' ); ?>

				<?php if ( 'no' === get_option( 'woocommerce_registration_generate_username' ) ) : ?>
					<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide kcp-field">
						<label for="reg_username"><?php esc_html_e( 'Username', 'kanzoo-commerce-pages' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
						<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="username" id="reg_username" autocomplete="username" value="<?php echo ( ! empty( $_POST['username'] ) && is_string( $_POST['username'] ) ) ? esc_attr( wp_unslash( $_POST['username'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- repopulating the field after a failed attempt, escaped on output. ?>" required aria-required="true" />
					</p>
				<?php endif; ?>

				<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide kcp-field">
					<label for="reg_email"><?php esc_html_e( 'Email address', 'kanzoo-commerce-pages' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
					<input type="email" class="woocommerce-Input woocommerce-Input--text input-text" name="email" id="reg_email" autocomplete="email" value="<?php echo ( ! empty( $_POST['email'] ) && is_string( $_POST['email'] ) ) ? esc_attr( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- repopulating the field after a failed attempt, escaped on output. ?>" required aria-required="true" />
				</p>

				<?php if ( ! $kcp_generate_pw ) : ?>
					<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide kcp-field">
						<label for="reg_password"><?php esc_html_e( 'Password', 'kanzoo-commerce-pages' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
						<input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="password" id="reg_password" autocomplete="new-password" required aria-required="true" />
					</p>
				<?php else : ?>
					<p class="kcp-auth__note"><?php esc_html_e( 'A link to set a new password will be sent to your email address.', 'kanzoo-commerce-pages' ); ?></p>
				<?php endif; ?>

				<?php do_action( 'woocommerce_register_form' ); ?>

				<p class="woocommerce-form-row form-row kcp-auth__actions">
					<?php wp_nonce_field( 'woocommerce-register', 'woocommerce-register-nonce' ); ?>
					<button type="submit" class="woocommerce-Button woocommerce-button button woocommerce-form-register__submit kcp-button kcp-button--primary" name="register" value="<?php esc_attr_e( 'Register', 'kanzoo-commerce-pages' ); ?>">
						<?php esc_html_e( 'Register', 'kanzoo-commerce-pages' ); ?>
					</button>
				</p>

				<?php do_action( 'woocommerce_register_form_end' ); ?>

			</form>
		</div>
	<?php endif; ?>

</div>
<?php
do_action( 'woocommerce_after_customer_login_form' );
