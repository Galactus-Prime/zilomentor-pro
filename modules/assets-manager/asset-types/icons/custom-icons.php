<?php
namespace ElementorPro\Modules\AssetsManager\AssetTypes\Icons;

use Elementor\Core\Utils\Exceptions;
use ElementorPro\Core\Utils;
use ElementorPro\Modules\AssetsManager\Classes\Assets_Base;
use ElementorPro\Modules\AssetsManager\AssetTypes\Icons_Manager;
use Elementor\Core\Common\Modules\Ajax\Module as Ajax;
use ElementorPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Custom_Icons extends  Assets_Base {

	const META_KEY = 'elementor_custom_icon_set_config';
	const OPTION_NAME = 'elementor_custom_icon_sets_config';

	public $current_post_id = 0;

	public function get_name() {
		return esc_html__( 'Custom Icons', 'elementor-pro' );
	}

	public function get_type() {
		return 'custom-icons';
	}

	public function add_meta_box() {
		add_meta_box(
			'elementor-custom-icons-metabox',
			__( 'Icon Set', 'elementor-pro' ),
			[ $this, 'render_metabox' ],
			Icons_Manager::CPT,
			'normal',
			'default'
		);
	}

	public static function get_icon_set_config( $id ) {
		$value = get_post_meta( $id, self::META_KEY, true );
		return is_string( $value ) ? $value : '';
	}

	public function render_metabox( $post ) {
		wp_enqueue_media();

		$save_data = self::get_icon_set_config( $post->ID );

		$fields = [
			[
				'id' => 'open_div',
				'field_type' => 'html_tag',
				'label' => false,
				'tag' => 'div',
				'attributes' => [
					'class' => 'elementor-custom-icons-metabox',
				],
			],
			[
				'id' => 'zip_upload',
				'field_type' => 'dropzone',
				'accept' => 'zip,application/octet-stream,application/zip,application/x-zip,application/x-zip-compressed',
				'label' => false,
				'sub-label' => esc_html__( 'Your Fontello, IcoMoon or Fontastic .zip file', 'elementor-pro' ),
			],
			[
				'id' => 'close_div',
				'field_type' => 'html_tag',
				'label' => false,
				'tag' => 'div',
				'close' => true,
			],
			[
				'id' => self::META_KEY,
				'name' => self::META_KEY,
				'field_type' => 'input',
				'input_type' => 'hidden',
				'label' => false,
				'value' => $save_data,
				'saved' => $save_data,
			],
			[
				'id' => Icons_Manager::CPT . '_nonce',
				'name' => Icons_Manager::CPT . '_nonce',
				'field_type' => 'input',
				'input_type' => 'hidden',
				'label' => false,
				'value' => wp_create_nonce( Icons_Manager::CPT ),
			],
		];

		foreach ( $fields as $field ) {
			$field['saved'] = isset( $field['saved'] ) ? $field['saved'] : '';
		}

		$this->print_metabox( $fields );
	}

	public function save_post_meta( $post_id, $post, $update ) {
		// If this is an autosave, our form has not been submitted,
		// so we don't want to do anything.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return $post_id;
		}

		// Check the user's permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $post_id;
		}

		// Check if our nonce is set.
		if ( ! isset( $_POST[ Icons_Manager::CPT . '_nonce' ] ) || ! is_string( $_POST[ Icons_Manager::CPT . '_nonce' ] ) ) {
			return $post_id;
		}

		// Verify that the nonce is valid.
		if ( ! wp_verify_nonce(
			Utils::_unstable_get_super_global_value( $_POST, Icons_Manager::CPT . '_nonce' ),
			Icons_Manager::CPT
		) ) {
			return $post_id;
		}

		if ( ! isset( $_POST[ self::META_KEY ] ) ) {
			self::clear_icon_list_option();
			return delete_post_meta( $post_id, self::META_KEY );
		}

		// Ignore malformed submissions rather than replacing a working icon set.
		$json = self::decode_icon_config( is_string( $_POST[ self::META_KEY ] ) ? wp_unslash( $_POST[ self::META_KEY ] ) : null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( null === $json ) {
			return $post_id;
		}
		foreach ( $json as $property => $value ) {
			$json[ $property ] = $this->sanitize_text_field_recursive( $value );
		}

		if ( ! self::is_icon_config_shape( $json ) ) {
			return $post_id;
		}
		// All good save the files array.
		update_post_meta( $post_id, self::META_KEY, wp_slash( wp_json_encode( $json ) ) );

		// Force refresh of list in Options Table
		self::clear_icon_list_option();
	}

	/**
	 * A corrupt/imported post or cache entry must not break all icon libraries.
	 * This checks structure only; archive/public-asset checks are separate.
	 */
	private static function is_icon_config_shape( $config ) {
		return is_array( $config )
			&& isset( $config['name'], $config['prefix'] )
			&& is_string( $config['name'] ) && '' !== trim( $config['name'] )
			&& is_string( $config['prefix'] ) && '' !== trim( $config['prefix'] );
	}

	private static function decode_icon_config( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 8 * 1024 * 1024 ) {
			return null;
		}
		$config = json_decode( $value, true );
		return self::is_icon_config_shape( $config ) ? $config : null;
	}

	public static function get_supported_icon_sets() {
		$icon_sets = [
			'fontastic' => __NAMESPACE__ . '\IconSets\Fontastic',
			'fontello' => __NAMESPACE__ . '\IconSets\Fontello',
			'icomoon' => __NAMESPACE__ . '\IconSets\Icomoon',
		];

		$additional_icon_sets = [];

		/**
		 * Additional icon sets.
		 *
		 * Filters the icon types supported by Elementor Pro.
		 *
		 * By default Elementor Pro supports 'fontastic', 'fontello' and 'icomoon'.
		 * This hook allows developers to add additional icon sets.
		 *
		 * @param array $additional_icon_sets Additional icon sets.
		 */
		$additional_icon_sets = apply_filters( 'elementor_pro/icons_manager/custom_icons/additional_supported_types', $additional_icon_sets );

		return array_merge( $additional_icon_sets, $icon_sets );
	}

	private function get_active_icon_sets() {
		$icons = new \WP_Query( [
			'post_type' => Icons_Manager::CPT,
			'posts_per_page' => -1,
		] );
		$custom_icon_sets = [];
		foreach ( $icons->posts as $icon_set ) {
			$set_config = self::decode_icon_config( self::get_icon_set_config( $icon_set->ID ) );
			if ( null === $set_config ) {
				continue;
			}
			$set_config['custom_icon_post_id'] = $icon_set->ID;
			$set_config['label'] = $icon_set->post_title;
			$custom_icon_sets[ $set_config['name'] ] = $set_config;
		}
		return $custom_icon_sets;
	}

	/**
	 * get_wp_filesystem
	 * @return \WP_Filesystem_Base
	 */
	public static function get_wp_filesystem() {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . '/wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem;
	}

	private function upload() {
		$file = Utils::_unstable_get_super_global_value( $_FILES, 'zip_upload' );
		if ( ! is_array( $file ) || ! isset( $file['name'], $file['tmp_name'], $file['error'] )
			|| ! is_string( $file['name'] ) || ! is_string( $file['tmp_name'] )
			|| UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new \WP_Error( 'upload_error', esc_html__( 'Could not upload the ZIP file.', 'elementor-pro' ) );
		}

		$ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( 'zip' !== $ext ) {
			// The client-provided name is NOT a server path: never unlink it.
			return new \WP_Error( 'unsupported_file', esc_html__( 'Only zip files are allowed', 'elementor-pro' ) );
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$upload_result = wp_handle_upload( $file, [ 'test_form' => false ] );
		if ( ! is_array( $upload_result ) || isset( $upload_result['error'] ) ) {
			// PHP/WordPress owns and cleans the temporary upload; never delete a submitted filename.
			$message = is_array( $upload_result ) && isset( $upload_result['error'] )
				? $upload_result['error']
				: esc_html__( 'Could not upload the ZIP file.', 'elementor-pro' );
			return new \WP_Error( 'upload_error', $message );
		}

		return $upload_result['file'];
	}

	private function extract_zip( $file, $to ) {
		// Icon ZIPs are admin-provided but may still be corrupted or untrusted.
		// Inspect the central directory before extracting any bytes to disk.
		$max_archive_bytes = 32 * 1024 * 1024;
		$max_expanded_bytes = 128 * 1024 * 1024;
		$max_entry_bytes = 64 * 1024 * 1024;
		$max_entries = 4096;
		$valid_field_types = [
			'css',
			'eot',
			'html',
			'json',
			'otf',
			'svg',
			'ttf',
			'txt',
			'woff',
			'woff2',
		];

		if ( ! class_exists( '\ZipArchive' ) || ! is_file( $file )
			|| false === filesize( $file ) || filesize( $file ) > $max_archive_bytes ) {
			@unlink( $file );
			return new \WP_Error( 'invalid_icon_archive', esc_html__( 'Invalid or oversized icon ZIP file.', 'elementor-pro' ) );
		}

		$zip = new \ZipArchive();
		if ( true !== $zip->open( $file, \ZipArchive::RDONLY ) ) {
			@unlink( $file );
			return new \WP_Error( 'invalid_icon_archive', esc_html__( 'Could not open the icon ZIP file.', 'elementor-pro' ) );
		}

		try {
			if ( $zip->numFiles < 1 || $zip->numFiles > $max_entries ) {
				return new \WP_Error( 'invalid_icon_archive', esc_html__( 'Icon ZIP contains too many entries.', 'elementor-pro' ) );
			}

			$valid_entries = [];
			$total_expanded = 0;

			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$stat = $zip->statIndex( $i );
				if ( ! is_array( $stat ) || ! isset( $stat['name'], $stat['size'], $stat['comp_size'] ) ) {
					return new \WP_Error( 'invalid_icon_archive', esc_html__( 'Invalid icon ZIP entry.', 'elementor-pro' ) );
				}

				$name = $stat['name'];
				$size = $stat['size'];
				$compressed = $stat['comp_size'];
				if ( ! is_string( $name ) || '' === $name || strlen( $name ) > 512
					|| ! is_int( $size ) || ! is_int( $compressed ) || $size < 0 || $compressed < 0
					|| $size > $max_entry_bytes || $total_expanded > $max_expanded_bytes - $size
					|| ( $size > 1024 * 1024 && $size > 500 * max( 1, $compressed ) ) ) {
					return new \WP_Error( 'invalid_icon_archive', esc_html__( 'Unsafe or oversized icon ZIP entry.', 'elementor-pro' ) );
				}
				$total_expanded += $size;

				// Reject traversal, absolute paths, Windows paths and archive symlinks.
				if ( '/' === $name[0] || false !== strpos( $name, '\\' )
					|| preg_match( '~^[A-Za-z]:|(?:^|/)\.{1,2}(?:/|$)|//~', $name ) ) {
					return new \WP_Error( 'invalid_icon_archive', esc_html__( 'Unsafe icon ZIP path.', 'elementor-pro' ) );
				}
				$opsys = 0;
				$external_attributes = 0;
				if ( $zip->getExternalAttributesIndex( $i, $opsys, $external_attributes )
					&& 3 === $opsys && 0120000 === ( ( $external_attributes >> 16 ) & 0170000 ) ) {
					return new \WP_Error( 'invalid_icon_archive', esc_html__( 'ZIP symlinks are not supported.', 'elementor-pro' ) );
				}

				// Apache can interpret dangerous intermediate suffixes, for example
				// icon.php.css. Never extract executable multi-extension names.
				if ( preg_match( '~\.(?:php[0-9]*|phtml?|pht|phar|cgi|pl|py|rb|jsp|aspx?|shtml)(?:\.|$)~i', $name ) ) {
					return new \WP_Error( 'invalid_icon_archive', esc_html__( 'Executable files are not permitted in icon ZIPs.', 'elementor-pro' ) );
				}

				// Ignore ancillary files that have no part in the icon set.
				if ( 0 === strpos( $name, '__MACOSX/' ) || '/' === substr( $name, -1 ) ) {
					continue;
				}

				$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
				if ( in_array( $extension, $valid_field_types, true ) ) {
					$valid_entries[] = $name;
				}
			}

			if ( ! $valid_entries || ! $zip->extractTo( $to, $valid_entries ) ) {
				return new \WP_Error( 'invalid_icon_archive', esc_html__( 'Could not unzip or empty archive.', 'elementor-pro' ) );
			}

			return true;
		} finally {
			$zip->close();
			@unlink( $file );
		}
	}

	private function upload_and_extract_zip() {
		$zip_file = $this->upload();
		if ( is_wp_error( $zip_file ) ) {
			return $zip_file;
		}
		$filesystem = self::get_wp_filesystem();
		$extract_to = trailingslashit( get_temp_dir() . pathinfo( $zip_file, PATHINFO_FILENAME ) );

		$unzipped = $this->extract_zip( $zip_file, $extract_to );
		if ( is_wp_error( $unzipped ) ) {
			return $unzipped;
		}

		// Find the right folder.
		$source_files = array_keys( $filesystem->dirlist( $extract_to ) );
		if ( count( $source_files ) === 0 ) {
			return new \WP_Error( 'incompatible_archive', esc_html__( 'Incompatible archive', 'elementor-pro' ) );
		}

		if ( 1 === count( $source_files ) && $filesystem->is_dir( $extract_to . $source_files[0] ) ) {
			$directory = $extract_to . trailingslashit( $source_files[0] );
		} else {
			$directory = $extract_to;
		}
		return [
			'directory' => $directory,
			'extracted_to' => $extract_to,
		];
	}

	public function custom_icons_upload_handler( $data ) {
		if ( ! current_user_can( Icons_Manager::CAPABILITY ) ) {
			return new \WP_Error( Exceptions::FORBIDDEN, 'Access denied.' );
		}

		$this->current_post_id = $data['post_id'];
		$results = $this->upload_and_extract_zip();
		if ( is_wp_error( $results ) ) {
			return $results;
		}

		return $this->handle_extracted_icon_set( $results );
	}

	private function handle_extracted_icon_set( $results ) {
		$supported_icon_sets = self::get_supported_icon_sets();
		foreach ( $supported_icon_sets as $key => $handler ) {
			/**
			 * @var IconSets\Icon_Set_Base $icon_set_handler
			 */
			$icon_set_handler = new $handler( $results['directory'] );

			if ( ! $icon_set_handler ) {
				continue;
			}
			if ( ! $icon_set_handler->is_valid() ) {
				continue;
			}

			$name_validation = $icon_set_handler->validate_name();

			if ( is_wp_error( $name_validation ) ) {
				self::get_wp_filesystem()->rmdir( $results['extracted_to'], true );

				return $name_validation;
			}
			$icon_set_handler->handle_new_icon_set();
			// A ZIP containing the expected filenames may still have malformed
			// stylesheet/JSON data. Reject it before publishing public files,
			// instead of allowing count(false) or invalid generated CSS paths.
			if ( $icon_set_handler instanceof IconSets\Icon_Set_Base ) {
				$contents_validation = $icon_set_handler->validate_icon_contents();
				if ( is_wp_error( $contents_validation ) ) {
					self::get_wp_filesystem()->rmdir( $results['extracted_to'], true );
					return $contents_validation;
				}
				$asset_validation = $icon_set_handler->validate_public_icon_assets();
				if ( is_wp_error( $asset_validation ) ) {
					self::get_wp_filesystem()->rmdir( $results['extracted_to'], true );
					return $asset_validation;
				}
			}
			$icon_set_handler->move_files( $this->current_post_id );
			$config = $icon_set_handler->build_config();
			if ( is_wp_error( $config ) ) {
				return $config;
			}

			// Notify about duplicate prefix
			if ( self::icon_set_prefix_exists( $config['prefix'] ) ) {
				$config['duplicate_prefix'] = true;
			}
			return [
				'config' => $config,
			];
		}
		return new \WP_Error( 'unsupported_zip_format', esc_html__( 'The zip file provided is not supported!', 'elementor-pro' ) );
	}

	/**
	 * Check a saved icon-set directory before any recursive deletion.
	 * Import metadata may have originated on another site. Never trust it as
	 * an arbitrary filesystem path, and never remove the shared icon root.
	 *
	 * @param mixed $path Potential icon set directory from post meta.
	 */
	public static function is_safe_icon_set_directory( $path ): bool {
		if ( ! is_string( $path ) || '' === $path || is_link( rtrim( $path, '/\\' ) ) ) {
			return false;
		}

		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return false;
		}

		$root_path = apply_filters(
			'elementor_pro/icons_manager/custom_icons/dir',
			trailingslashit( $uploads['basedir'] ) . 'elementor/custom-icons'
		);

		if ( ! is_string( $root_path ) || '' === $root_path ) {
			return false;
		}

		$root = realpath( $root_path );
		$target = realpath( $path );
		// The icon importer creates one direct child directory per set.
		// This also excludes the shared root, uploads root and sibling files.
		return false !== $root && false !== $target
			&& is_dir( $target )
			&& dirname( $target ) === $root;
	}

	public function handle_delete_icon_set( $post_id ) {
		if ( Icons_Manager::CPT !== get_post_type( $post_id ) ) {
			return;
		}

		// remove all assets related to this icon set
		$attachments = get_attached_media( '', $post_id );

		foreach ( $attachments as $attachment ) {
			wp_delete_attachment( $attachment->ID, 'true' );
		}

		// remove icon set assets directory
		$icon_set_dir = get_post_meta( $post_id, '_elementor_icon_set_path', true );
		if ( self::is_safe_icon_set_directory( $icon_set_dir ) ) {
			$this::get_wp_filesystem()->rmdir( $icon_set_dir, true );
		}

		// Force refresh of list in Options Table
		self::clear_icon_list_option();
	}

	public static function clear_icon_list_option() {
		delete_option( self::OPTION_NAME );
	}

	public function display_post_states( $post_states, $post ) {
		if ( 'publish' !== $post->post_status || Icons_Manager::CPT !== $post->post_type ) {
			return $post_states;
		}

		$data = json_decode( self::get_icon_set_config( $post->ID ) );
		if ( ! empty( $data->count ) ) {
			echo sprintf( '<span class="font-variations-count">%d</span>', esc_html( $data->count ) );
		}

		return $post_states;
	}

	/**
	 * Render preview column in font manager admin listing
	 *
	 * @param $column
	 * @param $post_id
	 */
	public function render_columns( $column, $post_id ) {
		if ( 'icons_prefix' === $column ) {
			$data = json_decode( self::get_icon_set_config( $post_id ) );
			if ( ! empty( $data->prefix ) ) {
				echo '<pre>' . esc_html( '.' . $data->prefix ) . '</pre>';
			}
		}
	}

	/**
	 * Define which columns to display in font manager admin listing
	 *
	 * @param $columns
	 *
	 * @return array
	 */
	public function manage_columns( $columns ) {
		return [
			'cb' => '<input type="checkbox" />',
			'title' => esc_html__( 'Icon Set', 'elementor-pro' ),
			'icons_prefix' => esc_html__( 'CSS Prefix', 'elementor-pro' ),
		];
	}

	public function update_enter_title_here( $title, $post ) {
		if ( isset( $post->post_type ) && Icons_Manager::CPT === $post->post_type ) {
			return esc_html__( 'Enter Icon Set Name', 'elementor-pro' );
		}

		return $title;
	}

	public function register_ajax_actions( Ajax $ajax ) {
		$ajax->register_ajax_action( 'pro_assets_manager_custom_icon_upload', [ $this, 'custom_icons_upload_handler' ] );
	}

	public function register_icon_libraries_control( $additional_sets ) {
		return array_replace( $additional_sets, self::get_custom_icons_config() );
	}

	public function add_custom_icon_templates( $current_screen ) {
		if ( 'elementor_icons' !== $current_screen->id || 'post' !== $current_screen->base ) {
			return;
		}
		Plugin::elementor()->common->add_template( __DIR__ . '/templates.php' );
	}

	public function add_custom_icons_url( $config ) {
		$config['customIconsURL'] = admin_url( 'edit.php?post_type=' . Icons_Manager::CPT );
		return $config;
	}

	public static function get_custom_icons_config() {
		$config = get_option( self::OPTION_NAME, false );
		if ( ! is_array( $config ) ) {
			$icons = new \WP_Query( [
				'post_type' => Icons_Manager::CPT,
				'posts_per_page' => -1,
				'post_status' => 'publish',
			] );
			$config = [];
			foreach ( $icons->posts as $icon_set ) {
				$set_config = self::decode_icon_config( self::get_icon_set_config( $icon_set->ID ) );
				if ( null === $set_config ) {
					continue;
				}
				$set_config['custom_icon_post_id'] = $icon_set->ID;
				$set_config['label'] = $icon_set->post_title;
				if ( isset( $set_config['fetchJson'] ) ) {
					unset( $set_config['icons'] );
				}
				$config[ $set_config['name'] ] = $set_config;
			}
			update_option( self::OPTION_NAME, $config );
		}
		return array_filter( $config, [ self::class, 'is_icon_config_shape' ] );
	}

	public static function icon_set_prefix_exists( $prefix ) {
		$config = self::get_custom_icons_config();
		if ( empty( $config ) ) {
			return false;
		}
		foreach ( $config as $icon_set_name => $icon_config ) {
			if ( $prefix === $icon_config['prefix'] ) {
				return true;
			}
		}
		return false;
	}

	public function transition_post_status( $new_status, $old_status, $post ) {
		if ( Icons_Manager::CPT !== $post->post_type ) {
			return;
		}

		if ( 'publish' === $old_status && 'publish' !== $new_status ) {
			$this->clear_icon_list_option();
		}
	}

	protected function actions() {

		parent::actions();
		if ( is_admin() ) {
			add_action( 'add_meta_boxes_' . Icons_Manager::CPT, [ $this, 'add_meta_box' ] );
			add_action( 'save_post_' . Icons_Manager::CPT, [ $this, 'save_post_meta' ], 10, 3 );
			add_filter( 'display_post_states', [ $this, 'display_post_states' ], 10, 2 );
			add_action( 'manage_' . Icons_Manager::CPT . '_posts_custom_column', [ $this, 'render_columns' ], 10, 2 );
			add_filter( 'enter_title_here', [ $this, 'update_enter_title_here' ], 10, 2 );
			add_filter( 'manage_' . Icons_Manager::CPT . '_posts_columns', [ $this, 'manage_columns' ], 100 );
			add_action( 'current_screen', [ $this, 'add_custom_icon_templates' ] );
		}

		add_action( 'transition_post_status', [ $this, 'transition_post_status' ], 10, 3 );
		add_action( 'before_delete_post', [ $this, 'handle_delete_icon_set' ] );
		add_filter( 'elementor/icons_manager/additional_tabs', [ $this, 'register_icon_libraries_control' ] );
		add_filter( 'elementor/editor/localize_settings', [ $this, 'add_custom_icons_url' ] );

		// Ajax.
		add_action( 'elementor/ajax/register_actions', [ $this, 'register_ajax_actions' ] );
	}
}
