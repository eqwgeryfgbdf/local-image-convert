<?php
/**
 * Remove plugin settings. WebP files in uploads are kept.
 *
 * @package LocalImageConvert
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'local_image_convert' );
delete_transient( 'local_image_convert_bulk' );

$metaDeleted = delete_post_meta_by_key( '_local_image_convert' );
if ( false === $metaDeleted ) {
	error_log( 'Local Image Convert: uninstall could not delete attachment meta.' );
}
