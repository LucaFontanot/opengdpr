<?php
/**
 * Consent log — DB table management and inserts.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the choices are kept in a table of their own and must be read as they are stored.

class WPOG_Logger {

    public static function table_name() {
        global $wpdb;
        return $wpdb->prefix . 'wpog_consent_log';
    }

    public static function install() {
        global $wpdb;
        $table           = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            consent_id VARCHAR(64) NOT NULL,
            consent_date DATETIME NOT NULL,
            ip_address VARCHAR(45),
            user_agent VARCHAR(255),
            necessary TINYINT(1) DEFAULT 1,
            functional TINYINT(1) DEFAULT 0,
            analytics TINYINT(1) DEFAULT 0,
            marketing TINYINT(1) DEFAULT 0,
            services TEXT,
            action VARCHAR(20) NOT NULL,
            policy_version VARCHAR(20),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY consent_id (consent_id),
            KEY consent_date (consent_date),
            KEY action (action)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    public static function anonymize_ip( $ip ) {
        if ( empty( $ip ) ) {
            return '';
        }
        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
            $parts = explode( '.', $ip );
            $parts[3] = '0';
            return implode( '.', $parts );
        }
        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
            $packed = inet_pton( $ip );
            if ( false !== $packed ) {
                // Zero the last 80 bits (last 10 bytes) of the 16-byte IPv6 address.
                $packed = substr( $packed, 0, 6 ) . str_repeat( "\0", 10 );
                return inet_ntop( $packed );
            }
        }
        return '';
    }

    /**
     * Address of the visitor. Any visitor can send proxy headers, so they are
     * read only when the site declares its proxy with 'wpog_trust_proxy_headers':
     * true for one proxy, or the number of proxies in a row. Each proxy adds the
     * address it saw at the end of X-Forwarded-For; what stands before was sent
     * by the visitor.
     */
    public static function get_client_ip() {
        $ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $hops = (int) apply_filters( 'wpog_trust_proxy_headers', false );
        if ( $hops > 0 && isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $list = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
            $seen = isset( $list[ count( $list ) - $hops ] ) ? trim( $list[ count( $list ) - $hops ] ) : '';
            // Some proxies add the port: 192.0.2.1:4711 or [2001:db8::1]:4711.
            $seen = preg_replace( '/^(?:\[([0-9a-f:.]+)\]|([\d.]+))(?::\d+)?$/i', '$1$2', $seen );
            if ( filter_var( $seen, FILTER_VALIDATE_IP ) ) {
                return $seen;
            }
        }
        return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
    }

    /** What a limit counts: the address, or for IPv6 the /64 network, which one customer has whole. */
    public static function client_network() {
        $ip     = self::get_client_ip();
        $packed = false !== strpos( $ip, ':' ) ? inet_pton( $ip ) : '';
        if ( ! $packed ) {
            return $ip;
        }
        // An IPv4 address written as IPv6.
        return 0 === strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ? inet_ntop( substr( $packed, 12 ) ) : bin2hex( substr( $packed, 0, 8 ) );
    }

    public static function log( $data ) {
        global $wpdb;

        if ( ! WPOG_Settings::get( 'general', 'log_enabled' ) ) {
            return false;
        }

        $ip = self::anonymize_ip( self::get_client_ip() );

        $ua = isset( $_SERVER['HTTP_USER_AGENT'] )
            ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 )
            : '';

        $row = array(
            'consent_id'     => substr( (string) ( $data['id'] ?? '' ), 0, 64 ),
            'consent_date'   => current_time( 'mysql' ),
            'ip_address'     => $ip,
            'user_agent'     => $ua,
            'necessary'      => 1,
            'functional'     => ! empty( $data['categories']['functional'] ) ? 1 : 0,
            'analytics'      => ! empty( $data['categories']['analytics'] ) ? 1 : 0,
            'marketing'      => ! empty( $data['categories']['marketing'] ) ? 1 : 0,
            'services'       => WPOG_Consent::short_list( isset( $data['services'] ) ? $data['services'] : array() ),
            'action'         => in_array( $data['action'] ?? '', array( 'accept_all', 'reject_all', 'custom' ), true ) ? $data['action'] : 'custom',
            'policy_version' => substr( (string) ( $data['version'] ?? '' ), 0, 20 ),
        );

        return $wpdb->insert( self::table_name(), $row );
    }

    public static function purge_old() {
        global $wpdb;
        $days = (int) WPOG_Settings::get( 'general', 'log_retention_days', 365 );
        if ( $days <= 0 ) {
            return;
        }
        // In pieces, so that visitors can go on writing while a long log is shortened.
        do {
            $gone = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE consent_date < (NOW() - INTERVAL %d DAY) LIMIT 5000', self::table_name(), $days ) );
        } while ( 5000 === $gone );
    }

    /** With 'before' (the last row of the page before) nothing is counted or skipped: for exports. */
    public static function query( $args = array() ) {
        global $wpdb;
        $defaults = array(
            'from'     => '',
            'to'       => '',
            'action'   => '',
            'per_page' => 50,
            'page'     => 1,
            'before'   => null,
        );
        $args = array_merge( $defaults, $args );
        $where = array( '1=1' );
        $params = array( self::table_name() );
        if ( ! empty( $args['from'] ) ) {
            $where[] = 'consent_date >= %s';
            $params[] = $args['from'] . ' 00:00:00';
        }
        if ( ! empty( $args['to'] ) ) {
            $where[] = 'consent_date <= %s';
            $params[] = $args['to'] . ' 23:59:59';
        }
        if ( ! empty( $args['action'] ) && in_array( $args['action'], array( 'accept_all', 'reject_all', 'custom' ), true ) ) {
            $where[] = 'action = %s';
            $params[] = $args['action'];
        }
        if ( $args['before'] ) {
            $where[] = '( consent_date < %s OR ( consent_date = %s AND id < %d ) )';
            array_push( $params, $args['before']->consent_date, $args['before']->consent_date, $args['before']->id );
        }
        $where_sql = implode( ' AND ', $where );

        $per_page = max( 1, (int) $args['per_page'] );
        $page     = max( 1, (int) $args['page'] );
        $offset   = ( $page - 1 ) * $per_page;

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the conditions are the literals above, each with its placeholders and values.
        $total = $args['before'] ? 0 : (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", $params ) );
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where_sql} ORDER BY consent_date DESC, id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return array( 'rows' => $rows, 'total' => $total );
    }

    public static function stats() {
        global $wpdb;
        $out = array( 'accept_all' => 0, 'reject_all' => 0, 'custom' => 0, 'total' => 0 );
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT action, COUNT(*) AS c FROM %i GROUP BY action', self::table_name() ) );
        foreach ( (array) $rows as $r ) {
            if ( isset( $out[ $r->action ] ) ) {
                $out[ $r->action ] = (int) $r->c;
            }
            $out['total'] += (int) $r->c;
        }
        return $out;
    }
}
