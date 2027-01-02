<?php
/**
 * Form widget of Elementor Pro.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Elementor_Forms extends Liberonda_Privacy_Adapter {

	public function key() {
		return 'elementor';
	}

	public function name() {
		return 'Elementor Pro';
	}

	public function available() {
		return defined( 'ELEMENTOR_PRO_VERSION' );
	}

	public function forms() {
		global $wpdb;
		$out  = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- finds the pages that hold a form, read only in the administration.
		$rows = $wpdb->get_results( "SELECT p.post_title, m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_status = 'publish' AND m.meta_value LIKE '%\"widgetType\":\"form\"%' LIMIT 100" );
		foreach ( $rows as $row ) {
			$data = json_decode( $row->meta_value, true );
			foreach ( self::widgets( is_array( $data ) ? $data : array() ) as $w ) {
				$out[ $w['id'] ] = ( empty( $w['settings']['form_name'] ) ? '#' . $w['id'] : $w['settings']['form_name'] ) . ' (' . $row->post_title . ')';
			}
		}
		return $out;
	}

	private static function widgets( $elements ) {
		$out = array();
		foreach ( $elements as $e ) {
			if ( isset( $e['widgetType'] ) && 'form' === $e['widgetType'] ) {
				$out[] = $e;
			}
			$out = array_merge( $out, self::widgets( empty( $e['elements'] ) ? array() : $e['elements'] ) );
		}
		return $out;
	}

	public function register() {
		add_filter( 'elementor/widget/render_content', array( $this, 'inject' ), 10, 2 );
		add_action( 'elementor_pro/forms/validation', array( $this, 'validate' ), 10, 2 );
		add_action( 'elementor_pro/forms/new_record', array( $this, 'save' ) );
	}

	private static function field( $id ) {
		return 'liberonda_privacy_' . $id;
	}

	public function inject( $html, $widget ) {
		if ( 'form' !== $widget->get_name() ) {
			return $html;
		}
		$consents = $this->html( $widget->get_id(), array(
			// The host adds its message next to the element with this id.
			'anchor' => function ( $id ) {
				return 'form-field-' . self::field( $id );
			},
		) );
		if ( $consents ) {
			$consents = '<div class="elementor-field-group elementor-column elementor-col-100">' . $consents . '</div>';
		}
		return self::before_submit( $html, $consents, '/<div class="[^"]*elementor-field-type-submit/' );
	}

	public function validate( $record, $handler ) {
		foreach ( $this->errors( $record->get_form_settings( 'id' ) ) as $id => $message ) {
			$handler->add_error( self::field( $id ), esc_html( $message ) );
		}
	}

	public function save( $record ) {
		$fields = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $f ) {
			$fields[ ( isset( $f['type'] ) ? $f['type'] : '' ) . '-' . $id ] = isset( $f['value'] ) ? $f['value'] : '';
		}
		$this->record( $record->get_form_settings( 'id' ), array(
			'source_title' => $record->get_form_settings( 'form_name' ),
			'email'        => self::email_in( $fields ),
		) );
	}
}
