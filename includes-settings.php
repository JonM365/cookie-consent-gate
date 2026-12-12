<?php
final class CCG_Settings {
	public static function defaults() {
		return array(
			'ga_id'          => '',
			'privacy_url'    => '/privacy-policy/',
			'banner_text'    => 'We use cookies for visitor statistics (Google Analytics and Microsoft Clarity) and to show content from Facebook, X, Donorbox, YouTube and Vimeo. They are only set if you accept.',
			'banner_version' => 'v1',
			'colour'         => '#17458F',
			'float_button'   => 1,
		);
	}

	public static function get() {
		return array_merge( self::defaults(), (array) get_option( 'ccg_settings', array() ) );
	}

	public static function clean( $in ) {
		$d = self::defaults();
		return array(
			'ga_id'          => preg_match( '/^G-[A-Z0-9]{4,16}$/', trim( $in['ga_id'] ?? '' ) ) ? trim( $in['ga_id'] ) : '',
			'privacy_url'    => esc_url_raw( $in['privacy_url'] ?? $d['privacy_url'] ),
			'banner_text'    => sanitize_textarea_field( $in['banner_text'] ?? $d['banner_text'] ),
			'banner_version' => preg_match( '/^[A-Za-z0-9_-]{1,24}$/', $in['banner_version'] ?? '' ) ? $in['banner_version'] : $d['banner_version'],
			'colour'         => sanitize_hex_color( $in['colour'] ?? '' ) ?: $d['colour'],
			'float_button'   => empty( $in['float_button'] ) ? 0 : 1,
		);
	}

	public static function init() {
		add_action( 'admin_head', array( __CLASS__, 'icon' ) );
		add_action( 'admin_init', function () {
			register_setting( 'ccg', 'ccg_settings', array( 'sanitize_callback' => array( __CLASS__, 'clean' ) ) );
		} );
		add_action( 'admin_menu', function () {
			add_menu_page( 'Cookie Consent Gate', 'Cookie Consent', 'manage_options', 'ccg', array( __CLASS__, 'page' ), 'none', 81 );
			add_submenu_page( 'ccg', 'Cookie Consent Gate', 'Settings', 'manage_options', 'ccg', array( __CLASS__, 'page' ) );
		} );
	}

	/** Cookie emoji as the menu icon. */
	public static function icon() {
		echo '<style>#adminmenu #toplevel_page_ccg .wp-menu-image::before{content:"\\1F36A";font-family:-apple-system,"Segoe UI Emoji","Noto Color Emoji",sans-serif;font-size:17px;opacity:1}</style>';
	}

	public static function page() {
		$o      = self::get();
		$labels = array(
			'ga_id'          => 'Google Analytics ID (G-...)',
			'privacy_url'    => 'Privacy policy URL',
			'banner_text'    => 'Banner wording',
			'banner_version' => 'Banner version (change it to ask everyone again)',
			'colour'         => 'Colour (#RRGGBB)',
			'float_button'   => 'Show a floating "Cookie settings" button',
		);
		echo '<div class="wrap"><h1>Cookie Consent Gate</h1>';
		settings_errors();
		echo '<form method="post" action="options.php">';
		settings_fields( 'ccg' );
		echo '<table class="form-table">';
		foreach ( $labels as $k => $label ) {
			$n = 'ccg_settings[' . $k . ']';
			echo '<tr><th>' . esc_html( $label ) . '</th><td>';
			if ( 'banner_text' === $k ) {
				echo '<textarea class="large-text" rows="3" name="' . esc_attr( $n ) . '">' . esc_textarea( $o[ $k ] ) . '</textarea>';
			} elseif ( 'float_button' === $k ) {
				echo '<input type="checkbox" value="1" name="' . esc_attr( $n ) . '"' . checked( $o[ $k ], 1, false ) . '>';
			} else {
				echo '<input class="regular-text" name="' . esc_attr( $n ) . '" value="' . esc_attr( $o[ $k ] ) . '">';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		submit_button();
		echo '</form></div>';
	}
}
