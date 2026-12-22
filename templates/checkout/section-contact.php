<?php
/**
 * Checkout contact section.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.5
 *
 * @var WC_Checkout                                 $checkout   Checkout instance.
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout ) {
	return;
}

$kcp_fields  = (array) $checkout->get_checkout_fields( 'billing' );
$kcp_contact = $controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ? $controller->contact_field_keys() : array( 'billing_email' );
$kcp_help    = Settings::text( 'checkout', 'contact_help' );

do_action( 'kcp_before_contact_section' );
?>
<section class="kcp-section kcp-section--contact" aria-labelledby="kcp-contact-heading">
	<div class="kcp-section__head">
		<h2 class="kcp-section__title" id="kcp-contact-heading"><?php echo esc_html( Settings::text( 'checkout', 'contact_title' ) ); ?></h2>

		<?php if ( ! is_user_logged_in() && Settings::flag( 'checkout', 'show_signin' ) ) : ?>
			<button type="button" class="kcp-link kcp-signin-toggle" aria-expanded="false" aria-controls="kcp-login-panel" data-kcp-login-toggle>
				<?php echo esc_html( Settings::text( 'checkout', 'signin_text' ) ); ?>
			</button>
		<?php endif; ?>
	</div>

	<?php if ( '' !== $kcp_help ) : ?>
		<p class="kcp-section__help"><?php echo esc_html( $kcp_help ); ?></p>
	<?php endif; ?>

	<div class="kcp-fields">
		<?php
		if ( $controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
			$controller->render_fields( $kcp_fields, $checkout, $kcp_contact );
		}
		?>
	</div>

	<?php kcp_get_template( 'checkout/field-marketing' ); ?>

	<?php
	kcp_get_template(
		'checkout/section-account',
		array(
			'checkout'   => $checkout,
			'controller' => $controller,
		)
	);
	?>
</section>
<?php
do_action( 'kcp_after_contact_section' );
