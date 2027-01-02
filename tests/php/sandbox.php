<?php
/**
 * Keep options in memory during a test. Nothing reaches the database, so a test
 * neither disturbs whoever is using the site nor undoes what they save meanwhile.
 *
 * @param string[] $names Options to keep apart, starting from their present value.
 * @param string[] $blank Options that must look as if they had never been saved.
 */
function liberonda_privacy_sandbox( $names, $blank = array() ) {
	$held = array();
	foreach ( $names as $name ) {
		$value         = get_option( $name, null );
		$held[ $name ] = in_array( $name, $blank, true ) ? null : $value;
	}
	foreach ( $names as $name ) {
		add_filter( "pre_option_$name", function ( $pre, $option, $default ) use ( &$held, $name ) {
			// Null and not false: false would send WordPress to the database.
			return null !== $held[ $name ] ? $held[ $name ] : ( false === $default ? null : $default );
		}, 10, 3 );
		add_filter( "pre_update_option_$name", function ( $new, $old ) use ( &$held, $name ) {
			$held[ $name ] = $new;
			return $old;
		}, 10, 2 );
	}
	Liberonda_Privacy_Settings::flush();
	Liberonda_Privacy_Services::flush();
}

/**
 * Give this test an empty table of the same shape and name, which only its own
 * connection sees and which disappears with it. The table of the site rests.
 */
function liberonda_privacy_own_table( $table ) {
	global $wpdb;
	$wpdb->query( "CREATE TEMPORARY TABLE {$table}_t LIKE $table" );
	$wpdb->query( "ALTER TABLE {$table}_t RENAME TO $table" );
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ) === 0;
}
