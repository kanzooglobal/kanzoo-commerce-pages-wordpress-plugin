<?php
/**
 * Checkout billing section.
 *
 * Rendered on the `woocommerce_checkout_billing` action.
 *
 * When WooCommerce collects a separate delivery address, this section shows the
 * "same as delivery / different billing address" selector and the billing fieldset.
 * When it does not — a virtual cart, shipping disabled, no reachable shipping method, or
 * "force shipping to the customer billing address" — the delivery section has already
 * collected the billing fieldset and this section only fires the extension hooks.
 *
 * @package Kanzoo\CommercePages
 * @version 1.1.0
 *
 * @var WC_Checkout                                 $checkout   Checkout instance.
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout || ! $controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
	return;
}

if ( ! $controller->delivery_uses_shipping() ) {
	// The billing fieldset and its hooks were rendered inside the delivery section.
	return;
}

$kcp_selector = $controller->billing_selector_visible();
$kcp_fields   = $controller->billing_fields_visible();
$kcp_separate = $controller->billing_is_separate();
$kcp_help     = Settings::text( 'checkout', 'billing_help' );

$kcp_skip = $controller->contact_field_keys();

foreach ( $controller->delivery_extra_billing_keys( $checkout ) as $kcp_moved ) {
	$kcp_skip[] = $kcp_moved;
}

$kcp_own  = $controller->billing_only_keys( $checkout );
$kcp_skip = array_merge( $kcp_skip, $kcp_own );

$controller->claim_billing_hooks();

// The sentence explains what is asked here. Without a question the section stays empty.
$kcp_heading = $kcp_selector || $kcp_fields || $kcp_own;

do_action( 'kcp_before_billing_section' );
?>
<section class="kcp-section kcp-section--billing"<?php echo $kcp_heading ? ' aria-labelledby="kcp-billing-heading"' : ''; ?> data-kcp-billing-section>
	<?php if ( $kcp_heading ) : ?>
		<div class="kcp-section__head">
			<h2 class="kcp-section__title" id="kcp-billing-heading"><?php echo esc_html( Settings::text( 'checkout', 'billing_title' ) ); ?></h2>
		</div>
	<?php endif; ?>

	<?php if ( $kcp_heading && '' !== $kcp_help ) : ?>
		<p class="kcp-section__help"><?php echo esc_html( $kcp_help ); ?></p>
	<?php endif; ?>

	<?php if ( $kcp_selector ) : ?>
		<fieldset class="kcp-radio-group kcp-radio-group--billing">
			<legend class="screen-reader-text"><?php echo esc_html( Settings::text( 'checkout', 'billing_title' ) ); ?></legend>

			<label class="kcp-radio-card" for="kcp_billing_same_yes">
				<input type="radio"
					class="kcp-radio-card__input"
					name="kcp_billing_same"
					id="kcp_billing_same_yes"
					value="1"
					data-kcp-billing-same
					aria-controls="kcp-billing-fields"
					aria-expanded="<?php echo $kcp_separate ? 'false' : 'true'; ?>"
					<?php checked( ! $kcp_separate ); ?> />
				<span class="kcp-radio-card__body">
					<span class="kcp-radio-card__title"><?php echo esc_html( Settings::text( 'checkout', 'billing_same_label' ) ); ?></span>
				</span>
			</label>

			<label class="kcp-radio-card" for="kcp_billing_same_no">
				<input type="radio"
					class="kcp-radio-card__input"
					name="kcp_billing_same"
					id="kcp_billing_same_no"
					value="0"
					data-kcp-billing-same
					aria-controls="kcp-billing-fields"
					aria-expanded="<?php echo $kcp_separate ? 'true' : 'false'; ?>"
					<?php checked( $kcp_separate ); ?> />
				<span class="kcp-radio-card__body">
					<span class="kcp-radio-card__title"><?php echo esc_html( Settings::text( 'checkout', 'billing_different_label' ) ); ?></span>
				</span>
			</label>
		</fieldset>
	<?php else : ?>
		<?php
		// No selector: record the effective choice so the server sees it without JavaScript.
		printf(
			'<input type="hidden" name="kcp_billing_same" value="%s" />',
			esc_attr( $kcp_separate ? '0' : '1' )
		);
		?>
	<?php endif; ?>

	<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); ?>

	<?php if ( $kcp_fields ) : ?>
		<div class="kcp-billing-fields kcp-fields woocommerce-billing-fields__field-wrapper"
			id="kcp-billing-fields"
			data-kcp-billing-fields
			<?php echo $kcp_separate ? '' : 'hidden'; ?>>
			<?php $controller->render_fields( (array) $checkout->get_checkout_fields( 'billing' ), $checkout, array(), $kcp_skip ); ?>
		</div>
	<?php endif; ?>

	<?php if ( $kcp_own ) : ?>
		<div class="kcp-fields kcp-billing-own-fields">
			<?php $controller->render_fields( (array) $checkout->get_checkout_fields( 'billing' ), $checkout, $kcp_own ); ?>
		</div>
	<?php endif; ?>

	<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>
</section>
<?php
do_action( 'kcp_after_billing_section' );
