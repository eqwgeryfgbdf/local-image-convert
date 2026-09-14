<?php
/**
 * Serve WebP via picture tags when a sibling file exists.
 *
 * @package LocalImageConvert
 */

namespace LocalImageConvert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rewrites front-end HTML so browsers can pick WebP with JPEG/PNG fallback.
 */
class Display {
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
		if ( ! $this->plugin->getSetting( 'rewrite_html', true ) ) {
			return;
		}
		add_filter( 'wpfc_buffer_callback_filter', array( $this, 'filterWpfcBuffer' ), 10, 2 );
		add_filter( 'wp_content_img_tag', array( $this, 'wrapImgTag' ), 20, 1 );
		add_filter( 'post_thumbnail_html', array( $this, 'rewriteHtml' ), 20, 1 );
		add_filter( 'the_content', array( $this, 'rewriteHtml' ), 30, 1 );
		add_action( 'template_redirect', array( $this, 'startBuffer' ), 1 );
	}

	/**
	 * Catch theme template images that skip the_content.
	 *
	 * @return void
	 */
	public function startBuffer() {
		if ( is_admin() || wp_doing_ajax() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$activePlugins = (array) get_option( 'active_plugins', array() );
		if ( in_array( 'wp-fastest-cache/wpFastestCache.php', $activePlugins, true ) && ! is_user_logged_in() ) {
			return;
		}
		ob_start( array( $this, 'rewriteHtml' ) );
	}

	/**
	 * @param string $buffer HTML.
	 * @param string $extension Buffer type.
	 * @return string
	 */
	public function filterWpfcBuffer( $buffer, $extension = 'html' ) {
		if ( $extension !== 'html' && $extension !== 'cache' ) {
			return $buffer;
		}
		return $this->rewriteHtml( $buffer );
	}

	/**
	 * @param string $html HTML fragment.
	 * @return string
	 */
	public function rewriteHtml( $html ) {
		if ( ! is_string( $html ) || $html === '' || stripos( $html, '<img' ) === false ) {
			return $html;
		}

		$rewritten = preg_replace_callback(
			'/<picture\b[^>]*>.*?<\/picture>|<img\b[^>]*>/is',
			array( $this, 'replaceMatch' ),
			$html
		);
		if ( ! is_string( $rewritten ) ) {
			error_log( 'Local Image Convert: HTML rewrite failed.' );
			return $html;
		}
		return $rewritten;
	}

	/**
	 * @param string $imgTag Raw img tag.
	 * @return string
	 */
	public function wrapImgTag( $imgTag ) {
		if ( ! is_string( $imgTag ) || $imgTag === '' ) {
			return $imgTag;
		}
		return $this->wrapSingleImg( $imgTag );
	}

	/**
	 * @param array<int, string> $match Regex match.
	 * @return string
	 */
	private function replaceMatch( $match ) {
		$tag = $match[0];
		if ( stripos( $tag, '<picture' ) === 0 ) {
			return $tag;
		}
		return $this->wrapSingleImg( $tag );
	}

	/**
	 * @param string $imgTag Img HTML.
	 * @return string
	 */
	private function wrapSingleImg( $imgTag ) {
		if ( strpos( $imgTag, 'data-lic-webp' ) !== false ) {
			return $imgTag;
		}

		$src = $this->attributeValue( $imgTag, 'src' );
		if ( $src === '' ) {
			$src = $this->attributeValue( $imgTag, 'data-src' );
		}
		if ( $src === '' ) {
			return $imgTag;
		}

		$webpSrc = $this->webpUrlFor( $src );
		if ( $webpSrc === '' ) {
			return $imgTag;
		}

		$srcset     = $this->attributeValue( $imgTag, 'srcset' );
		if ( $srcset === '' ) {
			$srcset = $this->attributeValue( $imgTag, 'data-srcset' );
		}
		$webpSrcset = $this->webpSrcset( $srcset );
		$sizes      = $this->attributeValue( $imgTag, 'sizes' );

		$source  = '<source type="image/webp" srcset="' . esc_attr( $webpSrcset !== '' ? $webpSrcset : $webpSrc ) . '"';
		if ( $sizes !== '' ) {
			$source .= ' sizes="' . esc_attr( $sizes ) . '"';
		}
		$source .= '>';

		$img = preg_replace( '/<img\b/i', '<img data-lic-webp="1"', $imgTag, 1 );
		if ( ! is_string( $img ) ) {
			error_log( 'Local Image Convert: failed to mark img tag.' );
			return $imgTag;
		}

		return '<picture>' . $source . $img . '</picture>';
	}

	/**
	 * @param string $srcset Original srcset.
	 * @return string
	 */
	private function webpSrcset( $srcset ) {
		if ( $srcset === '' ) {
			return '';
		}
		$parts  = explode( ',', $srcset );
		$mapped = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( $part === '' ) {
				continue;
			}
			$bits = preg_split( '/\s+/', $part );
			if ( ! is_array( $bits ) || $bits === array() ) {
				continue;
			}
			$webpUrl = $this->webpUrlFor( $bits[0] );
			if ( $webpUrl === '' ) {
				continue;
			}
			$bits[0]  = $webpUrl;
			$mapped[] = implode( ' ', $bits );
		}
		return implode( ', ', $mapped );
	}

	/**
	 * @param string $url Image URL.
	 * @return string WebP URL or empty.
	 */
	private function webpUrlFor( $url ) {
		$url = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );
		if ( $url === '' || strpos( $url, 'data:' ) === 0 ) {
			return '';
		}

		$timthumb = $this->timthumbWebpUrl( $url );
		if ( $timthumb !== null ) {
			return $timthumb;
		}

		$path = $this->urlToUploadsPath( $url );
		if ( $path === '' ) {
			return '';
		}
		$webpPath = Converter::webpPathFor( $path );
		if ( $webpPath === '' || ! is_readable( $webpPath ) ) {
			return '';
		}
		return $this->pathToUploadsUrl( $webpPath );
	}

	/**
	 * @param string $url Possibly a timthumb URL.
	 * @return string|null WebP timthumb URL, empty string if none, null if not timthumb.
	 */
	private function timthumbWebpUrl( $url ) {
		if ( strpos( $url, 'timthumb.php' ) === false ) {
			return null;
		}
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		if ( ! is_string( $query ) || $query === '' ) {
			return '';
		}
		parse_str( $query, $params );
		if ( empty( $params['src'] ) || ! is_string( $params['src'] ) ) {
			return '';
		}
		$innerWebp = $this->webpUrlFor( $params['src'] );
		if ( $innerWebp === '' ) {
			return '';
		}
		$params['src'] = $innerWebp;
		$parts         = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
			return '';
		}
		$queryParts = array();
		foreach ( $params as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$queryParts[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
		}
		$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '';
		$host   = isset( $parts['host'] ) ? $parts['host'] : '';
		return $scheme . $host . $parts['path'] . '?' . implode( '&', $queryParts );
	}

	/**
	 * @param string $url Uploads URL.
	 * @return string Absolute path or empty.
	 */
	private function urlToUploadsPath( $url ) {
		$uploadDir = wp_upload_dir();
		if ( ! empty( $uploadDir['error'] ) || empty( $uploadDir['basedir'] ) || empty( $uploadDir['baseurl'] ) ) {
			return '';
		}
		$normalized = $this->normalizeUrl( $url );
		$baseUrl    = $this->normalizeUrl( $uploadDir['baseurl'] );
		if ( $normalized === '' || strpos( $normalized, $baseUrl ) !== 0 ) {
			return '';
		}
		$relative = substr( $normalized, strlen( $baseUrl ) );
		$relative = rawurldecode( $relative );
		$path     = trailingslashit( $uploadDir['basedir'] ) . ltrim( $relative, '/' );
		return $path;
	}

	/**
	 * @param string $path Absolute uploads path.
	 * @return string
	 */
	private function pathToUploadsUrl( $path ) {
		$uploadDir = wp_upload_dir();
		if ( ! empty( $uploadDir['error'] ) || empty( $uploadDir['basedir'] ) || empty( $uploadDir['baseurl'] ) ) {
			return '';
		}
		$baseDir = wp_normalize_path( trailingslashit( $uploadDir['basedir'] ) );
		$norm    = wp_normalize_path( $path );
		if ( strpos( $norm, $baseDir ) !== 0 ) {
			return '';
		}
		$relative = substr( $norm, strlen( $baseDir ) );
		return trailingslashit( $uploadDir['baseurl'] ) . str_replace( '\\', '/', $relative );
	}

	/**
	 * @param string $url URL.
	 * @return string
	 */
	private function normalizeUrl( $url ) {
		if ( strpos( $url, '//' ) === 0 ) {
			$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
		}
		$stripped = preg_replace( '/\?.*$/', '', $url );
		return is_string( $stripped ) ? $stripped : $url;
	}

	/**
	 * @param string $tag HTML tag.
	 * @param string $name Attribute name.
	 * @return string
	 */
	private function attributeValue( $tag, $name ) {
		$pattern = '/\s' . preg_quote( $name, '/' ) . '\s*=\s*([\'"])(.*?)\1/i';
		if ( ! preg_match( $pattern, $tag, $matches ) ) {
			return '';
		}
		return html_entity_decode( $matches[2], ENT_QUOTES, 'UTF-8' );
	}
}
