<?php
/**
 * Must-use plugin of the test site: every e-mail goes to the local "mail"
 * container and none leaves the machine. Installed by setup.sh.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// "localhost" is not a valid domain for a sender.
add_filter( 'wp_mail_from', function ( $from ) {
	return 'wordpress@localhost' === $from ? 'wordpress@example.test' : $from;
} );

// Last, so that no mail plugin can choose another server.
add_action( 'phpmailer_init', function ( $mailer ) {
	// phpcs:disable WordPress.NamingConventions.ValidVariableName
	$mailer->isSMTP();
	$mailer->Host        = 'mail';
	$mailer->Port        = 1025;
	$mailer->SMTPAuth    = false;
	$mailer->SMTPSecure  = '';
	$mailer->SMTPAutoTLS = false;
	// phpcs:enable
}, PHP_INT_MAX );
