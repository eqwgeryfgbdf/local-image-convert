<?php
/**
 * Plugin bootstrap.
 *
 * @package LocalImageConvert
 */

namespace LocalImageConvert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates conversion, HTML rewriting, and admin tools.
 */
class Plugin {
	/**
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * @var array<string, mixed>
	 */
	private $settings = array();

	/**
	 * @return Plugin
	 */
	public static function instance() {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * @return void
	 */
	public static function activate() {
		$plugin = self::instance();
		$plugin->ensureSettings();
		if ( get_option( 'local_image_convert', null ) === null ) {
			add_option( 'local_image_convert', $plugin->getSettings(), '', false );
		}

		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active( 'imagify/imagify.php' ) ) {
			deactivate_plugins( 'imagify/imagify.php', false, false );
		}

		$converter = new Converter( $plugin );
		$result    = $converter->convertAllAttachments();
		if ( is_wp_error( $result ) ) {
			error_log( 'Local Image Convert: activation bulk convert failed: ' . $result->get_error_message() );
		}
	}

	/**
	 * @return void
	 */
	public function boot() {
		load_plugin_textdomain( 'local-image-convert', false, dirname( plugin_basename( LOCAL_IMAGE_CONVERT_FILE ) ) . '/languages' );
		$this->ensureSettings();

		$converter = new Converter( $this );
		$display   = new Display( $this );
		$admin     = new Admin( $this, $converter );
		$converter->register();
		$display->register();
		$admin->register();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getSettings() {
		return $this->settings;
	}

	/**
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function getSetting( $key, $default = null ) {
		if ( array_key_exists( $key, $this->settings ) ) {
			return $this->settings[ $key ];
		}
		return $default;
	}

	/**
	 * @param array<string, mixed> $settings New settings.
	 * @return true|\WP_Error
	 */
	public function saveSettings( $settings ) {
		$quality = isset( $settings['quality'] ) ? (int) $settings['quality'] : 82;
		if ( $quality < 50 || $quality > 100 ) {
			return new \WP_Error( 'lic_quality', __( 'Quality must be between 50 and 100.', 'local-image-convert' ) );
		}
		$this->settings['quality']       = $quality;
		$this->settings['rewrite_html']  = ! empty( $settings['rewrite_html'] );
		$updated                         = update_option( 'local_image_convert', $this->settings, false );
		if ( false === $updated && get_option( 'local_image_convert' ) !== $this->settings ) {
			return new \WP_Error( 'lic_save', __( 'Could not save Local Image Convert settings.', 'local-image-convert' ) );
		}
		return true;
	}

	/**
	 * @return void
	 */
	private function ensureSettings() {
		$stored = get_option( 'local_image_convert', array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$this->settings = array_merge(
			array(
				'quality'      => 82,
				'rewrite_html' => true,
			),
			$stored
		);
	}
}
