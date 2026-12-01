<?php
/**
 * Remove AWD Scheduled Visibility data on uninstall.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'awd_sv_rules' );
wp_clear_scheduled_hook( 'awd_sv_transition' );
