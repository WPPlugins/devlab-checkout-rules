<?php
/**
 * Clear the temporary rule editor notice for the uninstalling user.
 *
 * @package DevLab_Checkout_Rules
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Preserve merchant rules and saved order answers for reinstallation.
delete_transient( 'dlcr_config_error_' . get_current_user_id() );
