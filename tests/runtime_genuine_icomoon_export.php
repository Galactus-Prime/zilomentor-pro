<?php
/**
 * Genuine modern IcoMoon beta archive, containing a self-authored glyph.
 * Disposable WordPress only; the harness stages the pinned original ZIP.
 */
if ( ! defined( 'ABSPATH' ) || 'yes' !== getenv( 'ZMP_ISOLATED_QA' ) ) {
	exit( 2 );
}
use ElementorPro\Modules\AssetsManager\AssetTypes\Icons\Custom_Icons;
use ElementorPro\Modules\AssetsManager\AssetTypes\Icons_Manager;
$fixture = WP_CONTENT_DIR . '/zmp-qa-genuine-icomoon/icomoon-export.zip';
if ( ! is_file( $fixture ) || is_link( $fixture ) || hash_file( 'sha256', $fixture ) !== '39474db6e4549190e9a62774fc05dd3ceff016c1c399088f372ccce67cfb12fa' ) {
	throw new \RuntimeException( 'Pinned modern IcoMoon fixture missing or changed' );
}
$workspace = trailingslashit( sys_get_temp_dir() ) . 'zmp-genuine-icomoon-' . strtolower( wp_generate_password( 12, false, false ) );
$zip = $workspace . '/input.zip';
$extracted = $workspace . '/extracted/';
$manager = ( new \ReflectionClass( Custom_Icons::class ) )->newInstanceWithoutConstructor();
$filesystem = Custom_Icons::get_wp_filesystem();
$uploads = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'elementor/custom-icons';
$post_id = 0;
$checks = [];
try {
	wp_mkdir_p( $extracted );
	if ( ! copy( $fixture, $zip ) ) {
		throw new \RuntimeException( 'Could not copy pinned modern archive' );
	}
	$result = ( new \ReflectionMethod( $manager, 'extract_zip' ) )->invoke( $manager, $zip, $extracted );
	$checks['modern_zip_extraction'] = true === $result && ! file_exists( $zip );
	if ( true !== $result ) {
		throw new \RuntimeException( 'Modern ZIP extraction failed' );
	}
	$post_id = wp_insert_post( [ 'post_type' => Icons_Manager::CPT, 'post_status' => 'draft', 'post_title' => 'ZMP Modern IcoMoon QA' ], true );
	if ( is_wp_error( $post_id ) || ! $post_id ) {
		throw new \RuntimeException( 'Could not create disposable post' );
	}
	$manager->current_post_id = $post_id;
	$result = ( new \ReflectionMethod( $manager, 'handle_extracted_icon_set' ) )->invoke( $manager, [ 'directory' => $extracted, 'extracted_to' => $extracted ] );
	$config = is_array( $result ) ? ( $result['config'] ?? [] ) : [];
	$checks['actual_modern_importer_config'] = ! is_wp_error( $result ) && 'icomoon' === strtolower( $config['custom_icon_type'] ?? '' )
		&& 'zmp-untitled-project-' === ( $config['prefix'] ?? '' ) && [ 'zmp-star' ] === ( $config['icons'] ?? [] );
	if ( ! $checks['actual_modern_importer_config'] ) {
		throw new \RuntimeException( 'Modern import failed: ' . ( is_wp_error( $result ) ? $result->get_error_code() : 'configuration mismatch' ) );
	}
	$path = get_post_meta( $post_id, '_elementor_icon_set_path', true );
	if ( ! Custom_Icons::is_safe_icon_set_directory( $path ) || ! str_starts_with( basename( rtrim( $path, '/' ) ), 'untitled-project' ) ) {
		throw new \RuntimeException( 'Unexpected modern icon destination' );
	}
	$path = trailingslashit( $path );
	$css = file_get_contents( $path . 'style.css' );
	$checks['modern_generated_glyph_and_existing_font_fallback'] =
		is_string( $css ) && str_contains( $css, '.zmp-untitled-project-zmp-star:before' )
		&& str_contains( $css, '\f000' ) && str_contains( $css, 'fonts/Untitled.woff' )
		&& ! str_contains( $css, 'Untitled.woff2' )
		&& 'wOFF' === file_get_contents( $path . 'fonts/Untitled.woff', false, null, 0, 4 );
	$checks['modern_unrelated_formats_and_demo_not_published'] =
		! file_exists( $path . 'demo.html' ) && ! file_exists( $path . 'svg' )
		&& ! file_exists( $path . 'untitled-project.icomoon.json' ) && ! file_exists( $path . 'WOFF2_ERROR.txt' )
		&& ! file_exists( $extracted );
	$checks['modern_attachment_records_created'] = count( get_attached_media( '', $post_id ) ) > 0;
	if ( 'yes' === getenv( 'ZMP_QA_ICON_BROWSER_SEED' ) ) {
		if ( 5 !== count( $checks ) || in_array( false, $checks, true ) ) {
			throw new \RuntimeException( 'Cannot seed failed modern importer' );
		}
		update_post_meta( $post_id, Custom_Icons::META_KEY, wp_slash( wp_json_encode( $config ) ) );
		$published = wp_update_post( [ 'ID' => $post_id, 'post_status' => 'publish' ], true );
		if ( is_wp_error( $published ) || ! $published ) {
			throw new \RuntimeException( 'Cannot publish disposable modern icon set' );
		}
		Custom_Icons::clear_icon_list_option();
		$page = wp_insert_post( [
			'post_type' => 'page', 'post_status' => 'publish',
			'post_title' => 'ZMP Genuine Modern IcoMoon Browser Fixture',
		], true );
		if ( is_wp_error( $page ) || ! $page ) {
			throw new \RuntimeException( 'Cannot seed disposable modern icon widget' );
		}
		$elements = [ [
			'id' => '8a0b1c00', 'elType' => 'container', 'settings' => [],
			'elements' => [ [
				'id' => '8a0b1c01', 'elType' => 'widget', 'widgetType' => 'icon',
				'settings' => [ 'selected_icon' => [ 'value' => $config['prefix'] . 'zmp-star', 'library' => $config['name'] ] ],
				'elements' => [],
			] ],
		] ];
		update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
		update_post_meta( $page, '_elementor_edit_mode', 'builder' );
		update_post_meta( $page, '_elementor_version', ELEMENTOR_VERSION );
		echo 'ZMP_ICON_BROWSER_SEED=' . wp_json_encode( [ 'page' => (int) $page ] ) . PHP_EOL;
		$post_id = 0; // Disposable runner destroys the entire site after browser checks.
		return;
	}
	// Import the same genuine export again into a different draft. Both
	// packs must remain independently addressable and renderable.
	$second_post = wp_insert_post( [
		'post_type' => Icons_Manager::CPT, 'post_status' => 'draft',
		'post_title' => 'ZMP Modern IcoMoon Repeated Import QA',
	], true );
	if ( is_wp_error( $second_post ) || ! $second_post ) {
		throw new \RuntimeException( 'Could not create repeated-import fixture' );
	}
	try {
		$second_zip = $workspace . '/second.zip';
		$second_extracted = $workspace . '/second/';
		wp_mkdir_p( $second_extracted );
		if ( ! copy( $fixture, $second_zip ) || true !== ( new \ReflectionMethod( $manager, 'extract_zip' ) )->invoke( $manager, $second_zip, $second_extracted ) ) {
			throw new \RuntimeException( 'Repeated modern ZIP extraction failed' );
		}
		$manager->current_post_id = $second_post;
		$second_result = ( new \ReflectionMethod( $manager, 'handle_extracted_icon_set' ) )->invoke( $manager, [
			'directory' => $second_extracted, 'extracted_to' => $second_extracted,
		] );
		$second_config = is_array( $second_result ) ? ( $second_result['config'] ?? [] ) : [];
		$second_path = get_post_meta( $second_post, '_elementor_icon_set_path', true );
		if ( ! Custom_Icons::is_safe_icon_set_directory( $second_path ) || trailingslashit( $second_path ) === $path ) {
			throw new \RuntimeException( 'Repeated import has invalid or shared destination' );
		}
		$second_css = file_get_contents( trailingslashit( $second_path ) . 'style.css' );
		$checks['modern_repeated_import_has_independent_css_and_deletion'] =
			! is_wp_error( $second_result )
			&& $second_config['name'] !== $config['name']
			&& $second_config['prefix'] !== $config['prefix']
			&& $second_config['icons'] === $config['icons']
			&& is_string( $second_css )
			&& str_contains( $second_css, '.' . $second_config['prefix'] . 'zmp-star:before' )
			&& str_contains( $second_css, 'font-family:"zmp-' . $second_config['name'] . '"' )
			&& ! str_contains( $second_css, 'font-family:"zmp-' . $config['name'] . '"' );
		$manager->handle_delete_icon_set( $second_post );
		$checks['modern_repeated_import_has_independent_css_and_deletion'] =
			$checks['modern_repeated_import_has_independent_css_and_deletion']
			&& ! file_exists( $second_path ) && is_file( $path . 'style.css' )
			&& count( get_attached_media( '', $post_id ) ) > 0;
	} finally {
		wp_delete_post( $second_post, true );
		$manager->current_post_id = $post_id;
	}
	$manager->handle_delete_icon_set( $post_id );
	$checks['modern_scoped_delete'] = ! file_exists( $path ) && is_dir( $uploads ) && ! get_attached_media( '', $post_id );
} finally {
	if ( is_int( $post_id ) && $post_id > 0 ) {
		wp_delete_post( $post_id, true );
	}
	$resolved = realpath( $workspace );
	if ( $resolved && dirname( $resolved ) === realpath( sys_get_temp_dir() )
		&& str_starts_with( basename( $resolved ), 'zmp-genuine-icomoon-' ) ) {
		$filesystem->rmdir( $resolved, true );
	}
}
foreach ( $checks as $name => $passed ) {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $name . PHP_EOL;
}
if ( 7 !== count( $checks ) || in_array( false, $checks, true ) ) {
	exit( 4 );
}
