<?php
/**
 * Emma by Stimhaus — uninstall: removes the saved Emma code and any pending activation token.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'emma_by_stimhaus' );
delete_option( 'emma_by_stimhaus_pending' );
delete_option( 'emma_by_stimhaus_review' ); // 1.3.0 — review request (start date, already answered)
