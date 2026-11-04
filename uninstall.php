<?php
/**
 * Emma by Stimhaus — uninstall: removes the saved Emma code.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'emma_by_stimhaus' );
