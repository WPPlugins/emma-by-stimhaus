<?php
/**
 * Emma by Stimhaus — uninstall: removes the saved Emma code and any pending activation token.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'emma_by_stimhaus' );
delete_option( 'emma_by_stimhaus_pending' );
