<?php
/**
 * Settings field renderer.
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
 * Draws the sections and fields of a settings screen, in the order of {@see Settings_Layout}.
 *
 * Every field of a screen is always in the form, enabled, also when it is folded away. A field
 * that does not count now keeps its value, and nothing changes that the owner did not touch.
 */
final class Settings_Page {

	/**
	 * Draws all sections of a screen.
	 *
	 * @param string $screen Screen key.
	 * @return void
	 */
	public function render_screen( string $screen ): void {
		foreach ( Settings_Layout::screens()[ $screen ] ?? array() as $id => $section ) {
			$this->render_section( $screen . '-' . $id, $section );
		}
	}

	/**
	 * Returns what the admin script needs to fold fields that do not count.
	 *
	 * @param string $screen Screen key.
	 * @return array<string,mixed>
	 */
	public static function script_data( string $screen ): array {
		$paths  = Settings_Layout::paths( $screen );
		$needs  = array();
		$others = array();

		foreach ( array_intersect_key( Settings_Layout::conditions(), array_flip( $paths ) ) as $path => $condition ) {
			$needs[ $path ] = array(
				'when' => $condition['when'],
				'only' => $condition['only'] ?? '',
			);

			foreach ( $condition['when'] as $rules ) {
				foreach ( array_diff( array_keys( $rules ), $paths ) as $other ) {
					// Chosen on another screen, so the form cannot tell.
					$others[ $other ] = Settings_Layout::as_text( Settings_Layout::value( $other ) );
				}
			}
		}

		$corrections = array_filter(
			get_settings_errors(),
			static fn( array $error ): bool => str_starts_with( (string) $error['setting'], 'kcp-' ) && 'kcp-saved' !== $error['setting']
		);

		return array(
			'option'    => Settings::OPTION,
			'screen'    => $screen,
			'fold'      => Settings_Layout::can_fold(),
			// WordPress takes this out of the address before a script can see it.
			'saved'     => isset( $_GET['settings-updated'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether "Saved" is shown.
			'corrected' => (bool) $corrections,
			'needs'     => $needs,
			'fixed'     => (object) Settings_Layout::in_shortcode(),
			'others'    => $others,
		);
	}

	/**
	 * Draws one section.
	 *
	 * The heading and its sentence are always in view. A closed section folds its fields away
	 * with the browser's own control, so it works without script.
	 *
	 * @param string              $id      Section id.
	 * @param array<string,mixed> $section Section.
	 * @return void
	 */
	private function render_section( string $id, array $section ): void {
		$paths = array_filter( $section['keys'], array( Settings_Layout::class, 'is_shown' ) );

		if ( ! $paths ) {
			return;
		}

		printf(
			'<div class="kcp-section" id="%1$s" role="group" aria-labelledby="%1$s-title" data-kcp-section data-kcp-view="%2$s" data-kcp-show="%3$s">',
			esc_attr( 'kcp-s-' . $id ),
			esc_attr( (string) ( $section['view'] ?? '' ) ),
			esc_attr( (string) ( $section['show'] ?? '' ) )
		);

		echo '<h3 class="kcp-section__title" id="' . esc_attr( 'kcp-s-' . $id . '-title' ) . '">' . esc_html( (string) $section['title'] ) . '</h3>';
		echo '<p class="kcp-section__intro">' . wp_kses( (string) $section['intro'], array( 'a' => array( 'href' => true ) ) ) . '</p>';

		$closed = ! empty( $section['closed'] );

		if ( $closed ) {
			$count = count( array_filter( $paths, array( Settings_Layout::class, 'is_used' ) ) );

			printf(
				'<details class="kcp-section__more"><summary><span class="kcp-section__open">%1$s</span><span class="kcp-section__close">%2$s</span><span class="screen-reader-text">: %3$s</span></summary>',
				esc_html(
					/* translators: %d: number of settings. */
					sprintf( _n( 'Show %d setting', 'Show %d settings', $count, 'kanzoo-commerce-pages' ), $count )
				),
				esc_html__( 'Hide the settings', 'kanzoo-commerce-pages' ),
				esc_html( (string) $section['title'] )
			);
		}

		echo '<div class="kcp-section__body">';

		foreach ( $paths as $path ) {
			$this->render_row( $path );
		}

		// Filled in by the script when it folds fields away.
		echo '<p class="kcp-section__folded" data-kcp-folded hidden></p>';

		if ( 'woocommerce' === ( $section['box'] ?? '' ) ) {
			$this->render_woocommerce_box();
		}

		echo $closed ? '</div></details></div>' : '</div></div>';
	}

	/**
	 * Draws one field with its label, help and remarks.
	 *
	 * @param string $path Setting as group.key.
	 * @return void
	 */
	private function render_row( string $path ): void {
		[ $group, $key ] = explode( '.', $path, 2 );

		$field = (array) Settings_Layout::field( $path );
		$value = Settings_Layout::value( $path );
		$type  = (string) $field['type'];
		$id    = 'kcp-' . $group . '-' . $key;
		$name  = Settings::OPTION . '[' . $group . '][' . $key . ']';
		$help  = (string) ( $field['help'] ?? '' );
		$note  = Settings_Layout::note( $path );
		$why   = (string) ( Settings_Layout::conditions()[ $path ]['why'] ?? '' );
		$used  = Settings_Layout::is_used( $path );
		$cards = 'checkout.layout_mode' === $path;

		$about = array_filter(
			array(
				'' !== $help ? $id . '-help' : '',
				'' !== $why && ! $used ? $id . '-why' : '',
				'' !== $note ? $id . '-note' : '',
			)
		);

		// Screen readers read these remarks with the field, also when they are not in view. The script
		// adds and removes the one that says why a setting does not count.
		$field['about'] = ( $about ? ' aria-describedby="' . esc_attr( implode( ' ', $about ) ) . '"' : '' ) . ( '' !== $why ? ' data-kcp-why="' . esc_attr( $id . '-why' ) . '"' : '' );
		$field['label'] = (string) ( $field['label'] ?? $key );

		printf(
			'<div class="kcp-row kcp-row--%1$s%2$s" id="%3$s" data-kcp-row="%4$s">',
			esc_attr( $cards ? 'cards' : $type ),
			$used ? '' : ' is-unused',
			esc_attr( Settings_Layout::row_id( $path ) ),
			esc_attr( $path )
		);

		if ( 'bool' !== $type && ! $cards ) {
			// A group of controls has no single element that a label could point to.
			$grouped = in_array( $type, array( 'attachment', 'labels' ), true );

			printf(
				$grouped ? '<span class="kcp-row__label" id="%1$s-label">%2$s</span>' : '<label class="kcp-row__label" for="%1$s">%2$s</label>',
				esc_attr( $id ),
				esc_html( $field['label'] )
			);
		}

		echo '<div class="kcp-row__control">';

		if ( $cards ) {
			$this->render_cards( $field, $id, $name, (string) $value );
		} else {
			$this->render_control( $field, $id, $name, $value );
		}

		echo '</div>';

		if ( '' !== $help ) {
			echo '<p class="kcp-row__help description" id="' . esc_attr( $id . '-help' ) . '">' . esc_html( $help ) . '</p>';
		}

		if ( '' !== $why ) {
			$verdict = Settings_Layout::can_fold() ? '<strong>' . esc_html__( 'Not used now.', 'kanzoo-commerce-pages' ) . '</strong> ' : '';

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo '<p class="kcp-row__why description" id="' . esc_attr( $id . '-why' ) . '">' . $verdict . esc_html( $why ) . '</p>';
		}

		if ( '' !== $note ) {
			echo '<p class="kcp-row__note" id="' . esc_attr( $id . '-note' ) . '">' . wp_kses( $note, array( 'a' => array( 'href' => true ) ) ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * Draws the control for a field.
	 *
	 * @param array<string,mixed> $field Field definition, with the escaped attributes that tie its remarks to it as `about`.
	 * @param string              $id    Element id.
	 * @param string              $name  Input name.
	 * @param mixed               $value Current value.
	 * @return void
	 */
	private function render_control( array $field, string $id, string $name, mixed $value ): void {
		$type  = (string) ( $field['type'] ?? 'text' );
		$about = (string) $field['about'];

		switch ( $type ) {
			case 'color':
				printf(
					'<input type="text" class="kcp-color-picker" id="%1$s" name="%2$s" value="%3$s" data-default-color="%4$s" data-kcp-name="%5$s"%6$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( (string) $field['default'] ),
					esc_attr( $field['label'] ),
					$about // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				);
				break;

			case 'bool':
				/*
				 * The browser sends nothing for a box that is not ticked. The 0 in front of it
				 * says "off", so that a setting that is missing from the form can mean "unchanged".
				 */
				printf(
					'<label class="kcp-toggle"><input type="hidden" name="%2$s" value="0" /><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s%5$s /><span class="kcp-toggle__text">%4$s</span></label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( Sanitizer::bool( $value ), true, false ),
					esc_html( $field['label'] ),
					$about // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				);
				break;

			case 'int':
			case 'float':
				$unit = (string) ( $field['unit'] ?? '' );
				$unit = 'px' === $unit ? __( 'pixels', 'kanzoo-commerce-pages' ) : $unit;

				printf(
					'<input type="number" class="small-text" id="%1$s" name="%2$s" value="%3$s" step="%4$s" min="%5$s" max="%6$s"%8$s /> <span class="kcp-unit">%7$s</span>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					'float' === $type ? 'any' : '1',
					esc_attr( (string) $field['min'] ),
					esc_attr( (string) $field['max'] ),
					esc_html(
						/* translators: 1: unit such as pixels, 2: lowest value, 3: highest value. */
						trim( sprintf( __( '%1$s (%2$s to %3$s)', 'kanzoo-commerce-pages' ), $unit, (string) $field['min'], (string) $field['max'] ) )
					),
					$about // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				);
				break;

			case 'select':
				printf(
					'<select id="%1$s" name="%2$s"%3$s>',
					esc_attr( $id ),
					esc_attr( $name ),
					$about // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				);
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

			case 'textarea':
			case 'html':
				printf(
					'<textarea class="large-text" rows="3" id="%1$s" name="%2$s" placeholder="%4$s"%5$s>%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( (string) $value ),
					esc_attr( $this->standard_text( $name ) ),
					$about // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				);
				break;

			case 'css':
				$this->render_css( $id, $name, (string) $value, $about );
				break;

			case 'attachment':
				$this->render_image( $field, $id, $name, absint( $value ) );
				break;

			case 'page':
				$this->render_page_select( $id, $name, absint( $value ), $about );
				break;

			case 'labels':
				$this->render_labels( $id, $name, is_array( $value ) ? $value : array(), $about );
				break;

			case 'url':
			case 'text':
			default:
				$shown = array_flip( (array) ( $field['placeholders'] ?? array() ) );

				printf(
					'<input type="%6$s" class="regular-text" id="%1$s" name="%2$s" value="%3$s" placeholder="%4$s"%5$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					'url' === $type ? esc_url( (string) $value ) : esc_attr( strtr( (string) $value, $shown ) ),
					esc_attr( 'url' === $type ? 'https://' : strtr( $this->standard_text( $name ), $shown ) ),
					$about, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					'url' === $type ? 'url' : 'text'
				);
				break;
		}
	}

	/**
	 * Returns the text that customers see while a field is empty.
	 *
	 * @param string $name Input name.
	 * @return string
	 */
	private function standard_text( string $name ): string {
		return preg_match( '/\[(\w+)\]\[(\w+)\]$/', $name, $found ) ? ( Defaults::text_defaults()[ $found[1] . '.' . $found[2] ] ?? '' ) : '';
	}

	/**
	 * Draws the two checkout designs as cards.
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @param string              $id    Element id.
	 * @param string              $name  Input name.
	 * @param string              $value Current value.
	 * @return void
	 */
	private function render_cards( array $field, string $id, string $name, string $value ): void {
		$about = array(
			'modern'  => __( 'Contact, delivery and payment below each other, with the order summary beside them.', 'kanzoo-commerce-pages' ),
			'classic' => __( 'The familiar WooCommerce form: address on the left, order and payment on the right.', 'kanzoo-commerce-pages' ),
		);

		// Decoration only: x, y, width and height of the blocks in each drawing.
		$drawings = array(
			'modern'  => array( array( 6, 8, 46, 8 ), array( 6, 20, 46, 16 ), array( 6, 40, 46, 12 ), array( 62, 8, 32, 34 ) ),
			'classic' => array( array( 6, 8, 42, 48 ), array( 56, 8, 38, 24 ), array( 56, 36, 38, 20 ) ),
		);

		printf(
			'<fieldset class="kcp-cards" id="%1$s"><legend class="screen-reader-text">%2$s</legend>',
			esc_attr( $id ),
			esc_html( $field['label'] )
		);

		foreach ( (array) $field['choices'] as $choice => $label ) {
			$choice = (string) $choice;

			printf(
				'<label class="kcp-card"><input type="radio" id="%1$s" name="%2$s" value="%3$s" aria-describedby="%1$s-help" %4$s />',
				esc_attr( $id . '-' . $choice ),
				esc_attr( $name ),
				esc_attr( $choice ),
				checked( $value, $choice, false )
			);

			echo '<svg class="kcp-card__drawing" viewBox="0 0 100 64" aria-hidden="true" focusable="false">';
			foreach ( $drawings[ $choice ] ?? array() as $block ) {
				vprintf( '<rect x="%d" y="%d" width="%d" height="%d" rx="2" />', $block );
			}
			echo '</svg>';

			printf(
				'<span class="kcp-card__title">%1$s</span><span class="kcp-card__help" id="%2$s-help">%3$s</span></label>',
				esc_html( (string) $label ),
				esc_attr( $id . '-' . $choice ),
				esc_html( $about[ $choice ] ?? '' )
			);
		}

		echo '</fieldset>';
	}

	/**
	 * Draws the field for custom CSS.
	 *
	 * @param string $id    Element id.
	 * @param string $name  Input name.
	 * @param string $value Current value.
	 * @param string $about Escaped attribute that ties the remarks to the field.
	 * @return void
	 */
	private function render_css( string $id, string $name, string $value, string $about ): void {
		printf(
			'<textarea class="large-text code" rows="10" id="%1$s" name="%2$s" spellcheck="false"%4$s>%3$s</textarea>',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_textarea( $value ),
			$about // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		);

		if ( ! current_user_can( 'unfiltered_html' ) ) {
			echo '<p class="description">' . esc_html__( 'Your account may not save every kind of CSS. If you change this field, the parts that could be risky are taken out of all of it. If you leave it as it is, it stays as it is.', 'kanzoo-commerce-pages' ) . '</p>';
		}
	}

	/**
	 * Draws the image chooser.
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @param string              $id    Element id.
	 * @param string              $name  Input name.
	 * @param int                 $value Attachment id, or 0.
	 * @return void
	 */
	private function render_image( array $field, string $id, string $name, int $value ): void {
		$preview = $value > 0 ? wp_get_attachment_image( $value, 'medium', false, array( 'class' => 'kcp-media__preview' ) ) : '';
		$suffix  = '<span class="screen-reader-text">: ' . esc_html( $field['label'] ) . '</span>';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_row().
		printf( '<div class="kcp-media" data-kcp-media role="group" aria-labelledby="%1$s-label"%2$s>', esc_attr( $id ), $field['about'] );
		echo '<div class="kcp-media__frame">' . wp_kses_post( $preview ) . '</div>';

		// The browser changes defaultValue together with the value of a hidden field, so the saved one is kept beside it.
		printf(
			'<input type="hidden" id="%1$s" name="%2$s" value="%3$d" data-kcp-saved="%3$d" data-kcp-media-input />',
			esc_attr( $id ),
			esc_attr( $name ),
			(int) $value
		);

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $suffix is escaped above.
		echo '<button type="button" class="button" data-kcp-media-select>' . esc_html__( 'Select image', 'kanzoo-commerce-pages' ) . $suffix . '</button> ';
		echo '<button type="button" class="button-link kcp-media__clear" data-kcp-media-clear' . ( $value > 0 ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'kanzoo-commerce-pages' ) . $suffix . '</button>';
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '</div>';
	}

	/**
	 * Draws a page chooser.
	 *
	 * Pages that customers cannot open are in the list too, and say so. A page that was
	 * chosen and is a draft again would otherwise be lost by the next save.
	 *
	 * @param string $id    Element id.
	 * @param string $name  Input name.
	 * @param int    $value Selected page id.
	 * @param string $about Escaped attribute that ties the remarks to the field.
	 * @return void
	 */
	private function render_page_select( string $id, string $name, int $value, string $about ): void {
		$pages = get_pages(
			array(
				'post_status'  => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'sort_column'  => 'post_title',
				'hierarchical' => false, // Otherwise a page is missing when the page above it is in the trash.
			)
		);
		$pages = is_array( $pages ) ? $pages : array();
		$found = in_array( $value, array_map( static fn( \WP_Post $page ): int => $page->ID, $pages ), true );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $about is escaped by the caller.
		printf( '<select id="%1$s" name="%2$s"%3$s>', esc_attr( $id ), esc_attr( $name ), $about );
		printf( '<option value="0">%s</option>', esc_html__( '— Not set —', 'kanzoo-commerce-pages' ) );

		if ( $value > 0 && ! $found ) {
			printf(
				'<option value="%1$d" selected="selected">%2$s</option>',
				(int) $value,
				esc_html(
					/* translators: %d: page id. */
					sprintf( __( 'Page %d (deleted or in the trash)', 'kanzoo-commerce-pages' ), $value )
				)
			);
		}

		foreach ( $pages as $page ) {
			$title = '' !== trim( $page->post_title ) ? wp_strip_all_tags( $page->post_title ) : '#' . $page->ID;

			printf(
				'<option value="%1$d" %2$s>%3$s</option>',
				(int) $page->ID,
				selected( $value, $page->ID, false ),
				esc_html(
					'publish' === $page->post_status
						? $title
						/* translators: %s: page title. */
						: sprintf( __( '%s (not published: customers cannot open it)', 'kanzoo-commerce-pages' ), $title )
				)
			);
		}

		echo '</select>';

		$link = $found ? get_permalink( $value ) : '';

		if ( $link ) {
			printf(
				' <a class="kcp-page-link" href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>',
				esc_url( $link ),
				esc_html__( 'View page', 'kanzoo-commerce-pages' ),
				esc_html__( '(opens in a new tab)', 'kanzoo-commerce-pages' )
			);
		}
	}

	/**
	 * Draws the fields for the names of the account menu.
	 *
	 * @param string               $id     Element id.
	 * @param string               $name   Input name prefix.
	 * @param array<string,string> $values Current names.
	 * @param string               $about  Escaped attributes that tie the remarks to the field.
	 * @return void
	 */
	private function render_labels( string $id, string $name, array $values, string $about ): void {
		$endpoints = function_exists( 'wc_get_account_menu_items' ) ? wc_get_account_menu_items() : array();
		$shown     = array();

		printf(
			'<div class="kcp-labels" id="%1$s" role="group" aria-labelledby="%1$s-label"%2$s>',
			esc_attr( $id ),
			$about // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_row().
		);

		foreach ( $endpoints as $endpoint => $default_label ) {
			$key     = sanitize_key( (string) $endpoint );
			$shown[] = $key;

			printf(
				'<p class="kcp-labels__row"><label class="kcp-labels__label" for="%1$s">%2$s</label><input type="text" id="%1$s" class="regular-text" name="%3$s" value="%4$s" placeholder="%5$s" /></p>',
				esc_attr( $id . '-' . $key ),
				esc_html( (string) $default_label ),
				esc_attr( $name . '[' . $key . ']' ),
				esc_attr( (string) ( $values[ $key ] ?? '' ) ),
				esc_attr( (string) $default_label )
			);
		}

		// The plugin behind a menu item can be switched off for a while. Its name is sent along.
		foreach ( array_diff_key( $values, array_flip( $shown ) ) as $key => $label ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name . '[' . $key . ']' ), esc_attr( (string) $label ) );
		}

		if ( ! $endpoints ) {
			echo '<p class="description">' . esc_html__( 'The menu items appear here once WooCommerce is active.', 'kanzoo-commerce-pages' ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * Draws the box with the checkout fields that WooCommerce decides about.
	 *
	 * @return void
	 */
	private function render_woocommerce_box(): void {
		echo '<div class="kcp-facts"><h4 class="kcp-facts__title">' . esc_html__( 'Set in WooCommerce', 'kanzoo-commerce-pages' ) . '</h4><ul class="kcp-facts__list">';

		foreach ( Settings_Layout::woocommerce_facts() as $fact ) {
			printf(
				'<li><span>%1$s: <strong>%2$s</strong></span> <a href="%3$s">%4$s<span class="screen-reader-text">: %1$s</span></a></li>',
				esc_html( $fact['label'] ),
				esc_html( $fact['value'] ),
				esc_url( $fact['url'] ),
				esc_html__( 'Change', 'kanzoo-commerce-pages' )
			);
		}

		echo '</ul></div>';
	}
}
