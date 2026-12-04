<?php
/**
 * Disposable WordPress only: malformed persisted and submitted icon metadata.
 */
if ( ! defined( 'ABSPATH' ) || 'yes' !== getenv( 'ZMP_ISOLATED_QA' ) ) {
	exit( 2 );
}
use ElementorPro\Modules\AssetsManager\AssetTypes\Icons\Custom_Icons;
use ElementorPro\Modules\AssetsManager\AssetTypes\Icons_Manager;
$manager = ( new \ReflectionClass( Custom_Icons::class ) )->newInstanceWithoutConstructor();
$ids = [];
$checks = [];
$original_cache = get_option( Custom_Icons::OPTION_NAME, false );
$original_user = get_current_user_id();
$original_post = $_POST;
$admins = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
if ( ! $admins ) {
	throw new \RuntimeException( 'Missing disposable administrator' );
}
wp_set_current_user( (int) $admins[0] );
set_error_handler( static function ( $severity, $message, $file, $line ) {
	if ( error_reporting() & $severity ) {
		throw new \ErrorException( $message, 0, $severity, $file, $line );
	}
	return false;
}, E_WARNING | E_NOTICE );
try {
	$valid = [ 'name' => 'zmp-metadata-qa', 'prefix' => 'zmp-metadata-', 'icons' => [ 'star' ], 'count' => 1 ];
	$invalid = [ '{broken', 'null', '"scalar"', '[1,2]', '{"name":[],"prefix":"bad-"}', [ 'name' => 'serialized-array' ] ];
	foreach ( array_merge( [ wp_json_encode( $valid ) ], $invalid ) as $value ) {
		$id = wp_insert_post( [ 'post_type' => Icons_Manager::CPT, 'post_status' => 'publish', 'post_title' => 'ZMP Metadata QA' ], true );
		if ( is_wp_error( $id ) || ! $id ) {
			throw new \RuntimeException( 'Cannot create disposable icon metadata' );
		}
		$ids[] = $id;
		update_post_meta( $id, Custom_Icons::META_KEY, $value );
	}
	Custom_Icons::clear_icon_list_option();
	$config = Custom_Icons::get_custom_icons_config();
	$checks['malformed_records_skipped_without_warnings'] = isset( $config['zmp-metadata-qa'] ) && count( array_intersect( $ids, array_column( $config, 'custom_icon_post_id' ) ) ) === 1;
	update_option( Custom_Icons::OPTION_NAME, 'invalid-cache-scalar' );
	$checks['scalar_cache_rebuilt'] = isset( Custom_Icons::get_custom_icons_config()['zmp-metadata-qa'] );
	update_option( Custom_Icons::OPTION_NAME, [ 'valid' => $valid, 'invalid' => 'bad', 'bad-prefix' => [ 'name' => 'bad', 'prefix' => [] ] ] );
	$checks['invalid_cache_entries_skipped'] = array_keys( Custom_Icons::get_custom_icons_config() ) === [ 'valid' ];
	$id = $ids[0];
	$before = Custom_Icons::get_icon_set_config( $id );
	$nonce = wp_create_nonce( Icons_Manager::CPT );
	foreach ( $invalid as $value ) {
		$_POST = [ Icons_Manager::CPT . '_nonce' => $nonce, Custom_Icons::META_KEY => $value ];
		$manager->save_post_meta( $id, get_post( $id ), true );
		if ( $before !== Custom_Icons::get_icon_set_config( $id ) ) {
			throw new \RuntimeException( 'Malformed submission overwrote valid metadata' );
		}
	}
	$checks['malformed_submissions_preserve_existing_metadata'] = true;
	$_POST = [ Icons_Manager::CPT . '_nonce' => [ $nonce ], Custom_Icons::META_KEY => wp_json_encode( $valid ) ];
	$manager->save_post_meta( $id, get_post( $id ), true );
	$checks['array_nonce_ignored'] = $before === Custom_Icons::get_icon_set_config( $id );
	$valid['prefix'] = 'zmp-updated-';
	$_POST = [ Icons_Manager::CPT . '_nonce' => $nonce, Custom_Icons::META_KEY => wp_slash( wp_json_encode( $valid ) ) ];
	$manager->save_post_meta( $id, get_post( $id ), true );
	$updated = json_decode( Custom_Icons::get_icon_set_config( $id ), true );
	$checks['valid_submission_updates_and_refreshes_cache'] = 'zmp-updated-' === ( $updated['prefix'] ?? null ) && false === get_option( Custom_Icons::OPTION_NAME, false );
	Custom_Icons::get_custom_icons_config();
	$_POST = [ Icons_Manager::CPT . '_nonce' => $nonce ];
	$manager->save_post_meta( $id, get_post( $id ), true );
	$checks['metadata_removal_invalidates_cache'] = '' === Custom_Icons::get_icon_set_config( $id ) && false === get_option( Custom_Icons::OPTION_NAME, false );
} finally {
	restore_error_handler();
	$_POST = $original_post;
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
	if ( false === $original_cache ) {
		Custom_Icons::clear_icon_list_option();
	} else {
		update_option( Custom_Icons::OPTION_NAME, $original_cache );
	}
	wp_set_current_user( $original_user );
}
foreach ( $checks as $name => $passed ) {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $name . PHP_EOL;
}
if ( 7 !== count( $checks ) || in_array( false, $checks, true ) ) {
	exit( 4 );
}
