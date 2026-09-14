<?php
/**
 * Local JPEG/PNG to WebP conversion.
 *
 * @package LocalImageConvert
 */

namespace LocalImageConvert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes sibling .webp files next to WordPress media originals.
 */
class Converter {
	/**
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * @param Plugin $plugin Plugin instance.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'onGenerateMetadata' ), 20, 2 );
		add_action( 'delete_attachment', array( $this, 'onDeleteAttachment' ), 10, 1 );
	}

	/**
	 * @param mixed $metadata Attachment metadata.
	 * @param int   $attachmentId Attachment ID.
	 * @return mixed
	 */
	public function onGenerateMetadata( $metadata, $attachmentId ) {
		$attachmentId = (int) $attachmentId;
		if ( $attachmentId <= 0 ) {
			return $metadata;
		}
		$result = $this->convertAttachment( $attachmentId, is_array( $metadata ) ? $metadata : array() );
		if ( is_wp_error( $result ) ) {
			error_log( 'Local Image Convert: attachment ' . $attachmentId . ' failed: ' . $result->get_error_message() );
		}
		return $metadata;
	}

	/**
	 * @param int $attachmentId Attachment ID.
	 * @return void
	 */
	public function onDeleteAttachment( $attachmentId ) {
		$attachmentId = (int) $attachmentId;
		if ( $attachmentId <= 0 ) {
			return;
		}
		$paths = $this->collectPaths( $attachmentId, array() );
		foreach ( $paths as $path ) {
			$webpPath = self::webpPathFor( $path );
			if ( $webpPath !== '' && is_file( $webpPath ) && ! unlink( $webpPath ) ) {
				error_log( 'Local Image Convert: failed to delete ' . $webpPath );
			}
		}
		delete_post_meta( $attachmentId, '_local_image_convert' );
	}

	/**
	 * @return array{converted:int,skipped:int,failed:int,saved_bytes:int}|\WP_Error
	 */
	public function convertAllAttachments() {
		$query = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( is_wp_error( $query ) ) {
			return new \WP_Error( 'lic_query', __( 'Could not query attachments for conversion.', 'local-image-convert' ) );
		}

		$converted  = 0;
		$skipped    = 0;
		$failed     = 0;
		$savedBytes = 0;
		foreach ( $query->posts as $attachmentId ) {
			$result = $this->convertAttachment( (int) $attachmentId );
			if ( is_wp_error( $result ) ) {
				$failed++;
				error_log( 'Local Image Convert: bulk failed for #' . (int) $attachmentId . ': ' . $result->get_error_message() );
				continue;
			}
			$converted += (int) $result['converted'];
			$skipped   += (int) $result['skipped'];
			$savedBytes += (int) $result['saved_bytes'];
		}

		return array(
			'converted'   => $converted,
			'skipped'     => $skipped,
			'failed'      => $failed,
			'saved_bytes' => $savedBytes,
		);
	}

	/**
	 * @param int                  $attachmentId Attachment ID.
	 * @param array<string, mixed> $metadata Optional metadata.
	 * @return array{converted:int,skipped:int,saved_bytes:int}|\WP_Error
	 */
	public function convertAttachment( $attachmentId, $metadata = array() ) {
		if ( ! wp_attachment_is_image( $attachmentId ) ) {
			return array(
				'converted'   => 0,
				'skipped'     => 1,
				'saved_bytes' => 0,
			);
		}

		$mime = get_post_mime_type( $attachmentId );
		if ( $mime !== 'image/jpeg' && $mime !== 'image/png' ) {
			return array(
				'converted'   => 0,
				'skipped'     => 1,
				'saved_bytes' => 0,
			);
		}

		if ( $metadata === array() ) {
			$stored = wp_get_attachment_metadata( $attachmentId );
			if ( is_array( $stored ) ) {
				$metadata = $stored;
			}
		}

		$converted  = 0;
		$skipped    = 0;
		$savedBytes = 0;
		$webpFiles  = array();
		foreach ( $this->collectPaths( $attachmentId, $metadata ) as $path ) {
			$result = $this->convertFile( $path );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( $result['status'] === 'converted' ) {
				$converted++;
				$savedBytes += (int) $result['saved_bytes'];
				$webpFiles[] = $result['webp_path'];
			} else {
				$skipped++;
				if ( ! empty( $result['webp_path'] ) ) {
					$webpFiles[] = $result['webp_path'];
				}
			}
		}

		$metaUpdated = update_post_meta(
			$attachmentId,
			'_local_image_convert',
			array(
				'converted'   => $converted,
				'skipped'     => $skipped,
				'saved_bytes' => $savedBytes,
				'files'       => $webpFiles,
				'updated_at'  => time(),
			)
		);
		if ( false === $metaUpdated ) {
			error_log( 'Local Image Convert: failed to store conversion meta for attachment ' . $attachmentId );
		}

		return array(
			'converted'   => $converted,
			'skipped'     => $skipped,
			'saved_bytes' => $savedBytes,
		);
	}

	/**
	 * @param string $absolutePath Source image path.
	 * @return array{status:string,webp_path:string,saved_bytes:int}|\WP_Error
	 */
	public function convertFile( $absolutePath ) {
		if ( ! is_string( $absolutePath ) || $absolutePath === '' || ! is_readable( $absolutePath ) ) {
			return new \WP_Error( 'lic_unreadable', sprintf( __( 'Image is not readable: %s', 'local-image-convert' ), $absolutePath ) );
		}

		$webpPath = self::webpPathFor( $absolutePath );
		if ( $webpPath === '' ) {
			return array(
				'status'      => 'skipped',
				'webp_path'   => '',
				'saved_bytes' => 0,
			);
		}

		$sourceMtime = filemtime( $absolutePath );
		if ( is_file( $webpPath ) ) {
			$webpMtime = filemtime( $webpPath );
			if ( $webpMtime !== false && $sourceMtime !== false && $webpMtime >= $sourceMtime ) {
				$sourceSize = filesize( $absolutePath );
				$webpSize   = filesize( $webpPath );
				return array(
					'status'      => 'skipped',
					'webp_path'   => $webpPath,
					'saved_bytes' => ( $sourceSize !== false && $webpSize !== false && $sourceSize > $webpSize ) ? ( $sourceSize - $webpSize ) : 0,
				);
			}
		}

		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}

		$editor = wp_get_image_editor( $absolutePath );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		$quality = (int) $this->plugin->getSetting( 'quality', 82 );
		$editor->set_quality( $quality );
		$saved = $editor->save( $webpPath, 'image/webp' );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		if ( ! is_file( $webpPath ) ) {
			return new \WP_Error( 'lic_missing_webp', sprintf( __( 'WebP was not written: %s', 'local-image-convert' ), $webpPath ) );
		}

		if ( ! chmod( $webpPath, 0644 ) ) {
			error_log( 'Local Image Convert: could not chmod ' . $webpPath );
		}

		$sourceSize = filesize( $absolutePath );
		$webpSize   = filesize( $webpPath );
		if ( $sourceSize === false || $webpSize === false ) {
			return new \WP_Error( 'lic_size', sprintf( __( 'Could not read file sizes after converting %s', 'local-image-convert' ), $absolutePath ) );
		}

		if ( $webpSize >= $sourceSize ) {
			if ( ! unlink( $webpPath ) ) {
				error_log( 'Local Image Convert: failed to remove larger WebP ' . $webpPath );
			}
			return array(
				'status'      => 'skipped',
				'webp_path'   => '',
				'saved_bytes' => 0,
			);
		}

		return array(
			'status'      => 'converted',
			'webp_path'   => $webpPath,
			'saved_bytes' => $sourceSize - $webpSize,
		);
	}

	/**
	 * @param string $absolutePath Source path.
	 * @return string WebP path or empty.
	 */
	public static function webpPathFor( $absolutePath ) {
		if ( ! is_string( $absolutePath ) || $absolutePath === '' ) {
			return '';
		}
		$replaced = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $absolutePath );
		if ( ! is_string( $replaced ) || $replaced === $absolutePath ) {
			return '';
		}
		return $replaced;
	}

	/**
	 * @param int                  $attachmentId Attachment ID.
	 * @param array<string, mixed> $metadata Metadata.
	 * @return array<int, string>
	 */
	private function collectPaths( $attachmentId, $metadata ) {
		$paths    = array();
		$original = get_attached_file( $attachmentId );
		if ( is_string( $original ) && $original !== '' ) {
			$paths[] = $original;
		}

		$baseDir = '';
		if ( is_string( $original ) && $original !== '' ) {
			$baseDir = trailingslashit( dirname( $original ) );
		}

		if ( isset( $metadata['file'] ) && is_string( $metadata['file'] ) && $metadata['file'] !== '' ) {
			$uploadDir = wp_upload_dir();
			if ( empty( $uploadDir['error'] ) && ! empty( $uploadDir['basedir'] ) ) {
				$full = trailingslashit( $uploadDir['basedir'] ) . ltrim( $metadata['file'], '/' );
				$paths[] = $full;
				$baseDir = trailingslashit( dirname( $full ) );
			}
		}

		if ( isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) && $baseDir !== '' ) {
			foreach ( $metadata['sizes'] as $size ) {
				if ( isset( $size['file'] ) && is_string( $size['file'] ) && $size['file'] !== '' ) {
					$paths[] = $baseDir . $size['file'];
				}
			}
		}

		if ( function_exists( 'wp_get_original_image_path' ) ) {
			$fullOriginal = wp_get_original_image_path( $attachmentId, false );
			if ( is_string( $fullOriginal ) && $fullOriginal !== '' ) {
				$paths[] = $fullOriginal;
			}
		}

		if ( isset( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) && $metadata['original_image'] !== '' && $baseDir !== '' ) {
			$paths[] = $baseDir . $metadata['original_image'];
		}

		$unique = array();
		foreach ( $paths as $path ) {
			$real = realpath( $path );
			$key  = $real !== false ? $real : $path;
			$unique[ $key ] = $path;
		}
		return array_values( $unique );
	}
}
