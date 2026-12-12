<?php
final class CCG_Log {
	const TABLE          = 'ccg_consent_log';
	const DB_VER         = '1';
	const RETENTION_DAYS = 730;
	const RATE_LIMIT     = 120;

	public static function init() {
		register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );
		register_deactivation_hook( __FILE__, array( __CLASS__, 'deactivate' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'ccg_purge', array( __CLASS__, 'purge' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_ccg_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
	}

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	public static function activate() {
		self::create_table();
		self::import_old();
		if ( ! wp_next_scheduled( 'ccg_purge' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ccg_purge' );
		}
	}

	/** One-off copy of entries from the earlier Putney Rotary log plugin. The old table is left alone. */
	private static function import_old() {
		global $wpdb;
		$old = $wpdb->prefix . 'prc_consent_log';
		if ( get_option( 'ccg_imported' ) || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) !== $old ) {
			return;
		}
		$new = self::table();
		if ( false !== $wpdb->query( "INSERT INTO $new (logged_at, consent_id, choice, banner_version) SELECT logged_at, consent_id, choice, banner_version FROM $old" ) ) {
			update_option( 'ccg_imported', 1 );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'ccg_purge' );
	}

	private static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		$sql     = "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			logged_at datetime NOT NULL,
			consent_id varchar(32) NOT NULL,
			choice varchar(8) NOT NULL,
			banner_version varchar(24) NOT NULL,
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY logged_at (logged_at)
		) $charset;";
		dbDelta( $sql );
		update_option( 'ccg_db_ver', self::DB_VER );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'ccg_db_ver' ) !== self::DB_VER ) {
			self::create_table();
		}
		if ( ! wp_next_scheduled( 'ccg_purge' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ccg_purge' );
		}
	}

	public static function routes() {
		register_rest_route(
			'ccg/v1',
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'log' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function log( $request ) {
		$id = (string) $request->get_param( 'id' );
		$c  = (string) $request->get_param( 'c' );
		$v  = (string) $request->get_param( 'v' );

		if ( ! preg_match( '/^[a-f0-9]{16,32}$/', $id ) || ! in_array( $c, array( 'yes', 'no' ), true ) || ! preg_match( '/^[A-Za-z0-9._-]{1,24}$/', $v ) ) {
			return new WP_Error( 'ccg_bad_request', 'Invalid request.', array( 'status' => 400 ) );
		}

		// Abuse limit only: a salted hash of the IP is held in a transient for one hour. It is never written to the log table.
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		$key = 'ccg_cl_' . md5( $ip . wp_salt( 'auth' ) );
		$n   = (int) get_transient( $key );
		if ( $n >= self::RATE_LIMIT ) {
			return new WP_Error( 'ccg_rate', 'Too many requests.', array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		global $wpdb;
		$ok = $wpdb->insert(
			self::table(),
			array(
				'logged_at'      => gmdate( 'Y-m-d H:i:s' ),
				'consent_id'     => $id,
				'choice'         => $c,
				'banner_version' => $v,
			),
			array( '%s', '%s', '%s', '%s' )
		);
		if ( false === $ok ) {
			return new WP_Error( 'ccg_db', 'Could not record.', array( 'status' => 500 ) );
		}
		return new WP_REST_Response( array( 'ok' => true ), 201 );
	}

	public static function purge() {
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE logged_at < %s", $cutoff ) );
	}

	public static function menu() {
		add_submenu_page( 'ccg', 'Cookie consent log', 'Consent log', 'manage_options', 'ccg-log', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		global $wpdb;
		$table = self::table();
		$cid   = isset( $_GET['cid'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( (string) wp_unslash( $_GET['cid'] ) ) ) : '';
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
		$yes   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE choice = 'yes'" );
		$first = $wpdb->get_var( "SELECT MIN(logged_at) FROM $table" );
		if ( '' !== $cid ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE consent_id = %s ORDER BY id DESC LIMIT 200", $cid ) );
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM $table ORDER BY id DESC LIMIT 100" );
		}
		$csv_url = wp_nonce_url( admin_url( 'admin-post.php?action=ccg_csv' ), 'ccg_csv' );

		echo '<div class="wrap"><h1>Cookie consent log</h1>';
		echo '<p>Each cookie choice is recorded with its date and time (UTC), the choice, the banner wording version and a random ID. No name, IP address or browser details are stored. Entries are deleted automatically after ' . (int) ( self::RETENTION_DAYS / 30 ) . ' months.</p>';
		echo '<p><strong>' . (int) $total . '</strong> entries (' . (int) $yes . ' accepted, ' . (int) ( $total - $yes ) . ' rejected). ';
		if ( $first ) {
			echo 'Oldest entry: ' . esc_html( $first ) . ' UTC. ';
		}
		echo '<a class="button" href="' . esc_url( $csv_url ) . '">Download CSV</a></p>';
		echo '<form method="get"><input type="hidden" name="page" value="ccg-log" />';
		echo '<label for="ccg-cid">Look up a consent ID: </label><input id="ccg-cid" type="text" name="cid" value="' . esc_attr( $cid ) . '" size="34" /> ';
		echo '<button class="button">Search</button></form>';
		echo '<table class="widefat striped" style="margin-top:12px;max-width:900px"><thead><tr><th>Date and time (UTC)</th><th>Choice</th><th>Banner version</th><th>Consent ID</th></tr></thead><tbody>';
		if ( $rows ) {
			foreach ( $rows as $r ) {
				echo '<tr><td>' . esc_html( $r->logged_at ) . '</td><td>' . esc_html( 'yes' === $r->choice ? 'Accepted' : 'Rejected' ) . '</td><td>' . esc_html( $r->banner_version ) . '</td><td><code>' . esc_html( $r->consent_id ) . '</code></td></tr>';
			}
		} else {
			echo '<tr><td colspan="4">No entries.</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'ccg_csv' );
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( "SELECT logged_at, choice, banner_version, consent_id FROM $table ORDER BY id ASC", ARRAY_A );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cookie-consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'logged_at_utc', 'choice', 'banner_version', 'consent_id' ) );
		foreach ( (array) $rows as $r ) {
			fputcsv( $out, $r );
		}
		fclose( $out );
		exit;
	}
}

