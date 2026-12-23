<?php
/**
 * Checkout order notes section.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var WC_Checkout $checkout Checkout instance.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout ) {
	return;
}

$kcp_fields = (array) $checkout->get_checkout_fields( 'order' );

do_action( 'woocommerce_before_order_notes', $checkout );

if ( $kcp_fields ) :
	?>
	<section class="kcp-section kcp-section--notes" aria-labelledby="kcp-notes-heading">
		<div class="kcp-section__head">
			<h2 class="kcp-section__title" id="kcp-notes-heading"><?php echo esc_html( Settings::text( 'checkout', 'notes_title' ) ); ?></h2>
		</div>

		<div class="kcp-fields woocommerce-additional-fields__field-wrapper">
			<?php foreach ( $kcp_fields as $kcp_key => $kcp_field ) : ?>
				<?php
				// The title above says the same. The name of the field stays for screen readers.
				if ( ! empty( $kcp_field['placeholder'] ) && isset( $kcp_field['label'] ) && Settings::text( 'checkout', 'notes_title' ) === $kcp_field['label'] ) {
					$kcp_field['label_class'] = array_merge( (array) ( $kcp_field['label_class'] ?? array() ), array( 'screen-reader-text' ) );
				}
				?>
				<?php woocommerce_form_field( $kcp_key, $kcp_field, $checkout->get_value( $kcp_key ) ); ?>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
endif;

do_action( 'woocommerce_after_order_notes', $checkout );
