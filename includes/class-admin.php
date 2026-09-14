<?php
/**
 * Settings and bulk convert screen.
 *
 * @package LocalImageConvert
 */

namespace LocalImageConvert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media tools for Local Image Convert.
 */
class Admin {
	/**
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * @var Converter
	 */
	private $converter;

	/**
	 * @param Plugin    $plugin Plugin instance.
	 * @param Converter $converter Converter.
	 */
	public function __construct( Plugin $plugin, Converter $converter ) {
		$this->plugin    = $plugin;
		$this->converter = $converter;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'addMenu' ) );
		add_action( 'admin_post_local_image_convert_save', array( $this, 'handleSave' ) );
		add_action( 'admin_post_local_image_convert_bulk', array( $this, 'handleBulk' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LOCAL_IMAGE_CONVERT_FILE ), array( $this, 'actionLinks' ) );
	}

	/**
	 * @param array<int, string> $links Plugin links.
	 * @return array<int, string>
	 */
	public function actionLinks( $links ) {
		if ( ! is_array( $links ) ) {
			$links = array();
		}
		$links[] = '<a href="' . esc_url( admin_url( 'upload.php?page=local-image-convert' ) ) . '">' . esc_html__( 'Settings', 'local-image-convert' ) . '</a>';
		return $links;
	}

	/**
	 * @return void
	 */
	public function addMenu() {
		add_media_page(
			__( 'Local Image Convert', 'local-image-convert' ),
			__( 'Local Image Convert', 'local-image-convert' ),
			'manage_options',
			'local-image-convert',
			array( $this, 'renderPage' )
		);
	}

	/**
	 * @return void
	 */
	public function handleSave() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'local-image-convert' ) );
		}
		check_admin_referer( 'local_image_convert_save' );
		$result = $this->plugin->saveSettings(
			array(
				'quality'      => isset( $_POST['quality'] ) ? (int) $_POST['quality'] : 82,
				'rewrite_html' => ! empty( $_POST['rewrite_html'] ),
			)
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		wp_safe_redirect( admin_url( 'upload.php?page=local-image-convert&updated=1' ) );
		exit;
	}

	/**
	 * @return void
	 */
	public function handleBulk() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to convert images.', 'local-image-convert' ) );
		}
		check_admin_referer( 'local_image_convert_bulk' );
		$result = $this->converter->convertAllAttachments();
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		set_transient(
			'local_image_convert_bulk',
			$result,
			MINUTE_IN_SECONDS * 5
		);
		if ( class_exists( 'WpFastestCache' ) ) {
			$cache = new \WpFastestCache();
			if ( method_exists( $cache, 'deleteCache' ) ) {
				$cache->deleteCache( true );
			}
		}
		wp_safe_redirect( admin_url( 'upload.php?page=local-image-convert&converted=1' ) );
		exit;
	}

	/**
	 * @return void
	 */
	public function renderPage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this page.', 'local-image-convert' ) );
		}
		$bulk = get_transient( 'local_image_convert_bulk' );
		if ( $bulk !== false ) {
			delete_transient( 'local_image_convert_bulk' );
		}
		$quality = (int) $this->plugin->getSetting( 'quality', 82 );
		$rewrite = (bool) $this->plugin->getSetting( 'rewrite_html', true );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Local Image Convert', 'local-image-convert' ); ?></h1>
			<p><?php echo esc_html__( 'Converts JPEG and PNG files to WebP on this NAS. Originals are kept.', 'local-image-convert' ); ?></p>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Settings saved.', 'local-image-convert' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['converted'] ) && is_array( $bulk ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: converted files, 2: skipped, 3: failed, 4: megabytes saved */
							__( 'Converted %1$d files, skipped %2$d, failed %3$d. Saved about %4$s MB.', 'local-image-convert' ),
							(int) $bulk['converted'],
							(int) $bulk['skipped'],
							(int) $bulk['failed'],
							number_format_i18n( (int) $bulk['saved_bytes'] / 1048576, 2 )
						)
					);
					?>
				</p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'local_image_convert_save' ); ?>
				<input type="hidden" name="action" value="local_image_convert_save">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="lic-quality"><?php echo esc_html__( 'WebP quality', 'local-image-convert' ); ?></label></th>
						<td>
							<input name="quality" id="lic-quality" type="number" min="50" max="100" value="<?php echo esc_attr( (string) $quality ); ?>">
							<p class="description"><?php echo esc_html__( '82 is a good default. Higher is larger.', 'local-image-convert' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Front-end', 'local-image-convert' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="rewrite_html" value="1" <?php checked( $rewrite ); ?>>
								<?php echo esc_html__( 'Wrap images in picture tags so browsers can use WebP.', 'local-image-convert' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'local-image-convert' ) ); ?>
			</form>
			<hr>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'local_image_convert_bulk' ); ?>
				<input type="hidden" name="action" value="local_image_convert_bulk">
				<p><?php echo esc_html__( 'Convert every existing JPEG and PNG in the media library. New uploads convert automatically.', 'local-image-convert' ); ?></p>
				<?php submit_button( __( 'Convert existing images', 'local-image-convert' ), 'secondary' ); ?>
			</form>
		</div>
		<?php
	}
}
