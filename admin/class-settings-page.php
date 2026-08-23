<?php
/**
 * Settings field renderer.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Admin;

use Kanzoo\CommercePages\Defaults;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders every field type declared in the settings schema.
 */
final class Settings_Page {

	/**
	 * Renders all fields of a group.
	 *
	 * @param string $group Group key.
	 * @return void
	 */
	public function render_group( string $group ): void {
		$schema = Defaults::schema()[ $group ] ?? array();
		$values = Settings::group( $group );

		echo '<table class="form-table kcp-form-table" role="presentation"><tbody>';

		foreach ( $schema as $key => $field ) {
			$this->render_row( $group, $key, $field, $values[ $key ] ?? $field['default'] );
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders a single row.
	 *
	 * @param string              $group Group key.
	 * @param string              $key   Field key.
	 * @param array<string,mixed> $field Field definition.
	 * @param mixed               $value Current value.
	 * @return void
	 */
	private function render_row( string $group, string $key, array $field, mixed $value ): void {
		$id    = 'kcp-' . $group . '-' . $key;
		$name  = Settings::OPTION . '[' . $group . '][' . $key . ']';
		$label = (string) ( $field['label'] ?? $key );

		echo '<tr class="kcp-field-row kcp-field-row--' . esc_attr( (string) $field['type'] ) . '">';
		echo '<th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th>';
		echo '<td>';

		$this->render_control( $field, $id, $name, $value );

		if ( ! empty( $field['help'] ) ) {
			echo '<p class="description">' . esc_html( (string) $field['help'] ) . '</p>';
		}

		echo '</td></tr>';
	}

	/**
	 * Renders the control for a field.
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @param string              $id    Element id.
	 * @param string              $name  Input name.
	 * @param mixed               $value Current value.
	 * @return void
	 */
	private function render_control( array $field, string $id, string $name, mixed $value ): void {
		$type = (string) ( $field['type'] ?? 'text' );

		switch ( $type ) {
			case 'color':
				printf(
					'<input type="text" class="kcp-color-picker" id="%1$s" name="%2$s" value="%3$s" data-default-color="%4$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( (string) $field['default'] )
				);
				break;

			case 'bool':
				printf(
					'<label class="kcp-toggle"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /><span class="kcp-toggle__track" aria-hidden="true"></span><span class="kcp-toggle__text">%4$s</span></label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( (bool) $value, true, false ),
					esc_html__( 'Enabled', 'kanzoo-commerce-pages' )
				);
				break;

			case 'int':
			case 'float':
				printf(
					'<input type="number" class="small-text" id="%1$s" name="%2$s" value="%3$s" step="%4$s"%5$s%6$s /> <span class="kcp-unit">%7$s</span>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					'float' === $type ? '0.05' : '1',
					isset( $field['min'] ) ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : '',
					isset( $field['max'] ) ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : '',
					esc_html( (string) ( $field['unit'] ?? '' ) )
				);
				break;

			case 'select':
				printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( (array) ( $field['choices'] ?? array() ) as $choice => $choice_label ) {
					printf(
						'<option value="%1$s" %2$s>%3$s</option>',
						esc_attr( (string) $choice ),
						selected( (string) $value, (string) $choice, false ),
						esc_html( (string) $choice_label )
					);
				}
				echo '</select>';
				break;

			case 'url':
				printf(
					'<input type="url" class="regular-text" id="%1$s" name="%2$s" value="%3$s" placeholder="https://" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_url( (string) $value )
				);
				break;

			case 'textarea':
				printf(
					'<textarea class="large-text" rows="3" id="%1$s" name="%2$s">%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( (string) $value )
				);
				break;

			case 'html':
				printf(
					'<textarea class="large-text" rows="3" id="%1$s" name="%2$s">%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( (string) $value )
				);
				echo '<p class="description">' . esc_html__( 'Basic HTML is allowed and is filtered on save.', 'kanzoo-commerce-pages' ) . '</p>';
				break;

			case 'css':
				printf(
					'<textarea class="large-text code" rows="10" id="%1$s" name="%2$s" spellcheck="false">%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( (string) $value )
				);

				if ( ! current_user_can( 'unfiltered_html' ) ) {
					echo '<p class="description">' . esc_html__( 'Your account cannot save unfiltered CSS, so the value is filtered on save. Ask an administrator with the unfiltered_html capability if you need advanced rules.', 'kanzoo-commerce-pages' ) . '</p>';
				}
				break;

			case 'attachment':
				$attachment_id = absint( $value );
				$preview       = $attachment_id ? wp_get_attachment_image( $attachment_id, 'medium', false, array( 'class' => 'kcp-media__preview' ) ) : '';

				echo '<div class="kcp-media" data-kcp-media>';
				echo '<div class="kcp-media__frame">' . wp_kses_post( $preview ) . '</div>';
				printf(
					'<input type="hidden" id="%1$s" name="%2$s" value="%3$d" data-kcp-media-input />',
					esc_attr( $id ),
					esc_attr( $name ),
					$attachment_id
				);
				printf(
					'<button type="button" class="button" data-kcp-media-select>%s</button> <button type="button" class="button-link kcp-media__clear" data-kcp-media-clear>%s</button>',
					esc_html__( 'Select image', 'kanzoo-commerce-pages' ),
					esc_html__( 'Remove', 'kanzoo-commerce-pages' )
				);
				echo '</div>';
				break;

			case 'page':
				$this->render_page_select( $id, $name, absint( $value ) );
				break;

			case 'labels':
				$this->render_labels( $id, $name, is_array( $value ) ? $value : array() );
				break;

			case 'text':
			default:
				printf(
					'<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
				break;
		}
	}

	/**
	 * Renders a published-page selector.
	 *
	 * @param string $id    Element id.
	 * @param string $name  Input name.
	 * @param int    $value Selected page id.
	 * @return void
	 */
	private function render_page_select( string $id, string $name, int $value ): void {
		/*
		 * wp_dropdown_pages() returns an empty string when the site has no published pages
		 * — no <select>, no explanation. Left as-is the setting would render as a label and
		 * nothing else, and the value would be dropped on save because no field is posted.
		 */
		$dropdown = wp_dropdown_pages(
			array(
				'name'              => $name,
				'id'                => $id,
				'selected'          => $value,
				'show_option_none'  => __( '— Not set —', 'kanzoo-commerce-pages' ),
				'option_none_value' => '0',
				'post_status'       => 'publish',
				'echo'              => 0,
			)
		);

		if ( '' === trim( (string) $dropdown ) ) {
			printf(
				'<input type="hidden" name="%1$s" id="%2$s" value="%3$s" /><span class="kcp-field-empty description">%4$s</span>',
				esc_attr( $name ),
				esc_attr( $id ),
				esc_attr( (string) $value ),
				esc_html__( 'No published pages found. Publish the policy page first, then choose it here.', 'kanzoo-commerce-pages' )
			);

			return;
		}

		echo $dropdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by wp_dropdown_pages().

		if ( $value > 0 ) {
			$link = get_permalink( $value );

			if ( $link ) {
				printf(
					' <a class="kcp-page-link" href="%1$s" target="_blank" rel="noopener">%2$s</a>',
					esc_url( $link ),
					esc_html__( 'View page', 'kanzoo-commerce-pages' )
				);
			}
		}
	}

	/**
	 * Renders the account endpoint label overrides.
	 *
	 * @param string               $id     Element id.
	 * @param string               $name   Input name prefix.
	 * @param array<string,string> $values Current overrides.
	 * @return void
	 */
	private function render_labels( string $id, string $name, array $values ): void {
		$endpoints = function_exists( 'wc_get_account_menu_items' ) ? wc_get_account_menu_items() : array();

		if ( ! $endpoints ) {
			echo '<p class="description">' . esc_html__( 'Account endpoints appear here once WooCommerce is active.', 'kanzoo-commerce-pages' ) . '</p>';
			return;
		}

		echo '<div class="kcp-labels" id="' . esc_attr( $id ) . '">';

		foreach ( $endpoints as $endpoint => $default_label ) {
			$key = sanitize_key( (string) $endpoint );
			printf(
				'<p class="kcp-labels__row"><label class="kcp-labels__label" for="%1$s">%2$s</label><input type="text" id="%1$s" class="regular-text" name="%3$s" value="%4$s" placeholder="%5$s" /></p>',
				esc_attr( $id . '-' . $key ),
				esc_html( (string) $default_label ),
				esc_attr( $name . '[' . $key . ']' ),
				esc_attr( (string) ( $values[ $key ] ?? '' ) ),
				esc_attr( (string) $default_label )
			);
		}

		echo '</div>';
	}
}
