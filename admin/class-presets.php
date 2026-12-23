<?php
/**
 * Design presets.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Admin;

use Kanzoo\CommercePages\Defaults;
use Kanzoo\CommercePages\Sanitizer;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Ships original design presets.
 *
 * Presets only ever touch design and layout values. Page assignments, replacement mode
 * and every other functional setting are left untouched. A colour that one preset names, all have
 * to name: otherwise that of the preset before it stays behind.
 */
final class Presets {

	/**
	 * Returns a small drawing of a checkout in the colours and corners of a preset.
	 *
	 * @since 1.6.0
	 *
	 * @param array<string,mixed> $preset Preset, as all() returns it.
	 * @return string SVG, escaped.
	 */
	public static function drawing( array $preset ): string {
		$design = (array) ( $preset['values']['design'] ?? array() );
		$colour = static fn( string $name, string $otherwise ): string => esc_attr( (string) ( $design[ 'color_' . $name ] ?? $otherwise ) );
		$corner = static fn( string $name ): float => min( 6, (int) ( $design[ $name ] ?? 8 ) * 0.4 );
		$line   = $colour( 'border', '#e1e3e5' );
		$panel  = $colour( 'summary_bg', '#fafafa' );
		$title  = $colour( 'heading', '#111418' );
		$box    = $colour( 'input_bg', '#ffffff' );
		$field  = $corner( 'radius_input' );
		$svg    = '';

		// x, y, width, height, rounding, colour, and the colour of the line around it.
		$parts = array(
			array( 0, 0, 240, 132, 0, $colour( 'page_bg', '#ffffff' ), '' ),
			array( 16, 16, 38, 5, 2, $title, '' ),
			array( 16, 28, 116, 15, $field, $box, $line ),
			array( 16, 47, 56, 15, $field, $box, $line ),
			array( 76, 47, 56, 15, $field, $box, $line ),
			array( 16, 72, 30, 5, 2, $title, '' ),
			array( 16, 83, 116, 15, $field, $box, $colour( 'accent', '#1a56db' ) ),
			array( 16, 105, 116, 15, $corner( 'radius_button' ), $colour( 'button_bg', '#111827' ), '' ),
			array( 58, 111, 32, 3, 1.5, $colour( 'button_text', '#ffffff' ), '' ),
			array( 148, 16, 76, 82, $corner( 'radius' ), $panel, $line ),
			array( 157, 26, 14, 14, 2, $colour( 'accent', '#1a56db' ), '' ),
			array( 176, 28, 38, 4, 2, $colour( 'summary_text', '#1f2328' ), '' ),
			array( 176, 35, 24, 3, 1.5, $colour( 'summary_muted', '#6b7280' ), '' ),
			array( 157, 54, 24, 3, 1.5, $colour( 'summary_muted', '#6b7280' ), '' ),
			array( 200, 54, 14, 3, 1.5, $colour( 'summary_text', '#1f2328' ), '' ),
			array( 157, 64, 20, 3, 1.5, $colour( 'summary_muted', '#6b7280' ), '' ),
			array( 200, 64, 14, 3, 1.5, $colour( 'summary_text', '#1f2328' ), '' ),
			array( 157, 81, 20, 5, 2, $colour( 'summary_text', '#1f2328' ), '' ),
			array( 192, 81, 22, 5, 2, $colour( 'summary_text', '#1f2328' ), '' ),
		);

		foreach ( $parts as $part ) {
			$svg .= vsprintf( '<rect x="%d" y="%d" width="%d" height="%d" rx="%s" fill="%s"', $part ) . ( '' === $part[6] ? '/>' : ' stroke="' . $part[6] . '"/>' );
		}

		return '<svg class="kcp-drawing" viewBox="0 0 240 132" aria-hidden="true" focusable="false">' . $svg . '</svg>';
	}

	/**
	 * Returns the available presets.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		$presets = array(
			'modern-split'    => array(
				'label'       => __( 'Modern Split', 'kanzoo-commerce-pages' ),
				'description' => __( 'Two clean columns, a neutral summary panel and a sticky order summary. This is the default Kanzoo look.', 'kanzoo-commerce-pages' ),
				'values'      => array(
					'design'   => array(
						'color_primary'      => '#1a1a1a',
						'color_secondary'    => '#5b6470',
						'color_accent'       => '#1a56db',
						'color_text'         => '#1f2328',
						'color_text_muted'   => '#6b7280',
						'color_heading'      => '#111418',
						'color_page_bg'      => '#ffffff',
						'color_content_bg'   => '#ffffff',
						'color_summary_bg'   => '#fafafa',
						'color_summary_text' => '#1f2328',
						'color_summary_muted' => '#6b7280',
						'color_border'       => '#e1e3e5',
						'color_input_bg'     => '#ffffff',
						'color_button_bg'    => '#111827',
						'color_button_text'  => '#ffffff',
						'color_button_hover' => '#1f2937',
						'font_family'        => 'system',
						'font_size_base'     => 15,
						'font_size_heading'  => 17,
						'line_height'        => 1.5,
						'radius'             => 10,
						'radius_input'       => 8,
						'radius_button'      => 8,
						'shadow'             => 'none',
						'container_width'    => 1160,
						'column_gap'         => 64,
						'section_spacing'    => 32,
						'field_spacing'      => 12,
						'input_height'       => 48,
						'button_height'      => 52,
					),
					'checkout' => array(
						'layout'          => 'split',
						'col_left_width'  => 55,
						'col_right_width' => 45,
						'sticky_summary'  => true,
						'show_thumbnails' => true,
						'show_qty_badge'  => true,
						'mobile_summary'  => 'collapsed',
					),
					'cart'     => array(
						'layout'        => 'split',
						'sticky_totals' => true,
						'image_size'    => 88,
						'qty_style'     => 'stepper',
					),
				),
			),
			'minimal-checkout' => array(
				'label'       => __( 'Minimal Checkout', 'kanzoo-commerce-pages' ),
				'description' => __( 'White throughout, generous spacing and almost square corners for a quiet, editorial feel.', 'kanzoo-commerce-pages' ),
				'values'      => array(
					'design'   => array(
						'color_primary'      => '#111111',
						'color_secondary'    => '#6b6b6b',
						'color_accent'       => '#111111',
						'color_text'         => '#111111',
						'color_text_muted'   => '#7a7a7a',
						'color_heading'      => '#000000',
						'color_page_bg'      => '#ffffff',
						'color_content_bg'   => '#ffffff',
						'color_summary_bg'   => '#ffffff',
						'color_summary_text' => '#1f2328',
						'color_summary_muted' => '#6b7280',
						'color_border'       => '#e6e6e6',
						'color_input_bg'     => '#ffffff',
						'color_button_bg'    => '#111111',
						'color_button_text'  => '#ffffff',
						'color_button_hover' => '#333333',
						'font_family'        => 'system',
						'font_size_base'     => 16,
						'font_size_heading'  => 20,
						'line_height'        => 1.6,
						'radius'             => 2,
						'radius_input'       => 2,
						'radius_button'      => 2,
						'shadow'             => 'none',
						'container_width'    => 1080,
						'column_gap'         => 80,
						'section_spacing'    => 40,
						'field_spacing'      => 14,
						'input_height'       => 52,
						'button_height'      => 56,
					),
					'checkout' => array(
						'layout'          => 'split',
						'col_left_width'  => 58,
						'col_right_width' => 42,
						'sticky_summary'  => true,
						'show_qty_badge'  => false,
						'mobile_summary'  => 'collapsed',
					),
					'cart'     => array(
						'layout'        => 'split',
						'sticky_totals' => true,
						'image_size'    => 96,
						'qty_style'     => 'plain',
					),
				),
			),
			'soft-commerce'    => array(
				'label'       => __( 'Soft Commerce', 'kanzoo-commerce-pages' ),
				'description' => __( 'Pale lavender page background, rounded cards, soft shadows and roomier spacing for lifestyle and boutique stores.', 'kanzoo-commerce-pages' ),
				'values'      => array(
					'design'   => array(
						'color_primary'      => '#2b2440',
						'color_secondary'    => '#6f6784',
						'color_accent'       => '#6d5bd0',
						'color_text'         => '#2b2440',
						'color_text_muted'   => '#7b748c',
						'color_heading'      => '#1e1930',
						'color_page_bg'      => '#f7f5fb',
						'color_content_bg'   => '#ffffff',
						'color_summary_bg'   => '#ffffff',
						'color_summary_text' => '#1f2328',
						'color_summary_muted' => '#6b7280',
						'color_border'       => '#e7e3f2',
						'color_input_bg'     => '#ffffff',
						'color_button_bg'    => '#6d5bd0',
						'color_button_text'  => '#ffffff',
						'color_button_hover' => '#5a49b8',
						'font_family'        => 'rounded',
						'font_size_base'     => 15,
						'font_size_heading'  => 20,
						'line_height'        => 1.6,
						'radius'             => 18,
						'radius_input'       => 14,
						'radius_button'      => 999,
						'shadow'             => 'md',
						'container_width'    => 1200,
						'column_gap'         => 56,
						'section_spacing'    => 36,
						'field_spacing'      => 14,
						'input_height'       => 52,
						'button_height'      => 56,
					),
					'checkout' => array(
						'layout'          => 'split',
						'col_left_width'  => 54,
						'col_right_width' => 46,
						'sticky_summary'  => true,
						'show_thumbnails' => true,
						'show_qty_badge'  => true,
						'mobile_summary'  => 'expanded',
					),
					'cart'     => array(
						'layout'        => 'split',
						'sticky_totals' => true,
						'image_size'    => 92,
						'qty_style'     => 'stepper',
					),
				),
			),
			'compact-checkout' => array(
				'label'       => __( 'Compact Checkout', 'kanzoo-commerce-pages' ),
				'description' => __( 'Tighter rows, slightly smaller text and fields and a narrower container, for a shorter checkout page.', 'kanzoo-commerce-pages' ),
				'values'      => array(
					'design'   => array(
						'color_primary'      => '#16181d',
						'color_secondary'    => '#586174',
						'color_accent'       => '#2f6fed',
						'color_text'         => '#16181d',
						'color_text_muted'   => '#6c7689',
						'color_heading'      => '#0c0e12',
						'color_page_bg'      => '#ffffff',
						'color_content_bg'   => '#ffffff',
						'color_summary_bg'   => '#f7f8fa',
						'color_summary_text' => '#1f2328',
						'color_summary_muted' => '#6b7280',
						'color_border'       => '#dfe3ea',
						'color_input_bg'     => '#ffffff',
						'color_button_bg'    => '#2f6fed',
						'color_button_text'  => '#ffffff',
						'color_button_hover' => '#2257c4',
						'font_family'        => 'system',
						'font_size_base'     => 14,
						'font_size_heading'  => 16,
						'line_height'        => 1.45,
						'radius'             => 8,
						'radius_input'       => 6,
						'radius_button'      => 6,
						'shadow'             => 'sm',
						'container_width'    => 1040,
						'column_gap'         => 48,
						'section_spacing'    => 22,
						'field_spacing'      => 9,
						'input_height'       => 42,
						'button_height'      => 46,
					),
					'checkout' => array(
						'layout'          => 'split',
						'col_left_width'  => 57,
						'col_right_width' => 43,
						'sticky_summary'  => true,
						'show_thumbnails' => true,
						'show_qty_badge'  => true,
						'mobile_summary'  => 'collapsed',
					),
					'cart'     => array(
						'layout'        => 'split',
						'sticky_totals' => true,
						'image_size'    => 72,
						'qty_style'     => 'stepper',
					),
				),
			),
			'premium-editorial' => array(
				'label'       => __( 'Premium Editorial', 'kanzoo-commerce-pages' ),
				'description' => __( 'Serif text, warm paper background and generous spacing. Headings are serif too, unless your theme gives them a font of their own. Suits considered, high-value catalogues.', 'kanzoo-commerce-pages' ),
				'values'      => array(
					'design'   => array(
						'color_primary'      => '#1c1a17',
						'color_secondary'    => '#6d655a',
						'color_accent'       => '#8a6d3b',
						'color_text'         => '#1c1a17',
						'color_text_muted'   => '#797063',
						'color_heading'      => '#12100e',
						'color_page_bg'      => '#fbf9f5',
						'color_content_bg'   => '#ffffff',
						'color_summary_bg'   => '#f4f0e8',
						'color_summary_text' => '#1f2328',
						'color_summary_muted' => '#6b7280',
						'color_border'       => '#e3dcd0',
						'color_input_bg'     => '#ffffff',
						'color_button_bg'    => '#1c1a17',
						'color_button_text'  => '#fbf9f5',
						'color_button_hover' => '#3a352e',
						'font_family'        => 'serif',
						'font_size_base'     => 16,
						'font_size_heading'  => 22,
						'line_height'        => 1.65,
						'radius'             => 4,
						'radius_input'       => 3,
						'radius_button'      => 3,
						'shadow'             => 'none',
						'container_width'    => 1120,
						'column_gap'         => 88,
						'section_spacing'    => 44,
						'field_spacing'      => 14,
						'input_height'       => 54,
						'button_height'      => 58,
					),
					'checkout' => array(
						'layout'          => 'split',
						'col_left_width'  => 56,
						'col_right_width' => 44,
						'sticky_summary'  => true,
						'show_thumbnails' => true,
						'show_qty_badge'  => false,
						'mobile_summary'  => 'collapsed',
					),
					'cart'     => array(
						'layout'        => 'split',
						'sticky_totals' => true,
						'image_size'    => 104,
						'qty_style'     => 'plain',
					),
				),
			),
			'dark-summary'     => array(
				'label'       => __( 'Dark Summary', 'kanzoo-commerce-pages' ),
				'description' => __( 'Light form column against a deep order summary panel. High contrast, with the totals as the focal point.', 'kanzoo-commerce-pages' ),
				'values'      => array(
					'design'   => array(
						'color_primary'      => '#0f1115',
						'color_secondary'    => '#5f6875',
						'color_accent'       => '#3d7dff',
						'color_text'         => '#14171c',
						'color_text_muted'   => '#69717f',
						'color_heading'      => '#0b0d11',
						'color_page_bg'      => '#ffffff',
						'color_content_bg'   => '#ffffff',
						'color_summary_bg'   => '#12151b',
						'color_summary_text' => '#f2f4f7',
						'color_summary_muted' => '#9aa3b2',
						'color_border'       => '#e2e5ea',
						'color_input_bg'     => '#ffffff',
						'color_button_bg'    => '#12151b',
						'color_button_text'  => '#ffffff',
						'color_button_hover' => '#2a2f3a',
						'font_family'        => 'system',
						'font_size_base'     => 15,
						'font_size_heading'  => 18,
						'line_height'        => 1.55,
						'radius'             => 12,
						'radius_input'       => 9,
						'radius_button'      => 9,
						'shadow'             => 'md',
						'container_width'    => 1180,
						'column_gap'         => 60,
						'section_spacing'    => 30,
						'field_spacing'      => 12,
						'input_height'       => 50,
						'button_height'      => 54,
					),
					'checkout' => array(
						'layout'          => 'split',
						'col_left_width'  => 55,
						'col_right_width' => 45,
						'sticky_summary'  => true,
						'show_thumbnails' => true,
						'show_qty_badge'  => true,
						'mobile_summary'  => 'collapsed',
					),
					'cart'     => array(
						'layout'        => 'split',
						'sticky_totals' => true,
						'image_size'    => 88,
						'qty_style'     => 'stepper',
					),
				),
			),
		);

		/**
		 * Filters the available design presets.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string,array<string,mixed>> $presets Presets.
		 */
		return (array) apply_filters( 'kcp_design_presets', $presets );
	}

	/**
	 * Returns the default preset key.
	 *
	 * @return string
	 */
	public static function default_key(): string {
		return 'modern-split';
	}

	/**
	 * Applies a preset.
	 *
	 * @param string $key Preset key.
	 * @return bool True when the preset existed and was applied.
	 */
	public static function apply( string $key ): bool {
		$presets = self::all();

		if ( ! isset( $presets[ $key ] ) ) {
			return false;
		}

		$stored = get_option( Settings::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$schema = Defaults::schema();

		foreach ( (array) $presets[ $key ]['values'] as $group => $values ) {
			if ( ! isset( $schema[ $group ] ) || ! is_array( $values ) ) {
				continue;
			}

			foreach ( $values as $field => $value ) {
				if ( ! isset( $schema[ $group ][ $field ] ) ) {
					continue;
				}

				$stored[ $group ][ $field ] = Sanitizer::field( $value, $schema[ $group ][ $field ] );
			}
		}

		Settings::save( $stored );
		update_option( 'kcp_active_preset', $key, false );

		/**
		 * Fires after a design preset has been applied.
		 *
		 * @since 1.0.0
		 *
		 * @param string $key Preset key.
		 */
		do_action( 'kcp_preset_applied', $key );

		return true;
	}

	/**
	 * Returns the currently applied preset key.
	 *
	 * @return string
	 */
	public static function active(): string {
		$active = get_option( 'kcp_active_preset', self::default_key() );

		return is_string( $active ) && isset( self::all()[ $active ] ) ? $active : self::default_key();
	}
}
