<?php
/**
 * Minimal WordPress function stubs for unit tests.
 *
 * The unit suite runs without WordPress. Only the functions the tested code
 * actually calls are stubbed, and the option store emulates core behaviour:
 * `add_option()` is atomic (it fails when the option already exists) and
 * `update_option()` reports success or failure.
 *
 * @package GiftFlow
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- Test stubs intentionally combine minimal WordPress functions and value objects.
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test stubs intentionally keep their related structures together.
// phpcs:disable Generic.Commenting.DocComment.MissingShort -- Compact stub property type documentation is intentional.
// phpcs:disable Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- Stub signature mirrors WordPress core.
// phpcs:disable WordPress.WP.AlternativeFunctions.parse_url_parse_url,WordPress.WP.AlternativeFunctions.json_encode_json_encode -- These stubs implement the WordPress alternatives themselves.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Compatibility stub signatures intentionally retain unused WordPress arguments.

/**
 * In-memory WordPress option store used by the unit suite.
 */
final class GiftFlow_Test_Option_Store {

	/**
	 * Stored option values.
	 *
	 * @var array<string, mixed>
	 */
	public static $options = array();

	/**
	 * Autoload flags per option.
	 *
	 * @var array<string, bool>
	 */
	public static $autoload = array();

	/**
	 * When true every write fails, simulating an unwritable database.
	 *
	 * @var bool
	 */
	public static $fail_writes = false;

	/**
	 * Write counters per option name.
	 *
	 * @var array<string, int>
	 */
	public static $writes = array();

	/**
	 * Stored transients as name => array( value, expires_at ).
	 *
	 * @var array<string, array{value: mixed, expires_at: int}>
	 */
	public static $transients = array();

	/** @var callable|null HTTP transport callback. */
	public static $http_callback = null;

	/**
	 * Reset the store between tests.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$options     = array();
		self::$autoload    = array();
		self::$fail_writes = false;
		self::$writes      = array();
		self::$transients  = array();
		self::$http_callback = null;
	}

	/**
	 * Count a write attempt.
	 *
	 * @param string $name Option name.
	 * @return void
	 */
	public static function count_write( string $name ): void {
		self::$writes[ $name ] = ( self::$writes[ $name ] ?? 0 ) + 1;
	}
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- WordPress core function stubs.

/**
 * Get an option value.
 *
 * @param string $name    Option name.
 * @param mixed  $default Default value.
 * @return mixed
 */
function get_option( $name, $default = false ) {
	return array_key_exists( $name, GiftFlow_Test_Option_Store::$options )
		? GiftFlow_Test_Option_Store::$options[ $name ]
		: $default;
}

/**
 * Update an option value.
 *
 * @param string $name     Option name.
 * @param mixed  $value    New value.
 * @param mixed  $autoload Autoload flag.
 * @return bool
 */
function update_option( $name, $value, $autoload = null ) {
	GiftFlow_Test_Option_Store::count_write( $name );

	if ( GiftFlow_Test_Option_Store::$fail_writes ) {
		return false;
	}

	GiftFlow_Test_Option_Store::$options[ $name ]  = $value;
	GiftFlow_Test_Option_Store::$autoload[ $name ] = null === $autoload ? true : (bool) $autoload;

	// Core returns false only when the stored value is unchanged; tests always
	// need to know whether the write was accepted.
	return true;
}

/**
 * Add an option atomically.
 *
 * @param string $name     Option name.
 * @param mixed  $value    Option value.
 * @param mixed  $deprecated Deprecated argument.
 * @param mixed  $autoload Autoload flag.
 * @return bool
 */
function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	GiftFlow_Test_Option_Store::count_write( $name );

	if ( GiftFlow_Test_Option_Store::$fail_writes ) {
		return false;
	}

	if ( '' === $value || null === $value ) {
		return delete_option( $name );
	}

	if ( array_key_exists( $name, GiftFlow_Test_Option_Store::$options ) ) {
		return false;
	}

	GiftFlow_Test_Option_Store::$options[ $name ]  = $value;
	GiftFlow_Test_Option_Store::$autoload[ $name ] = 'no' === $autoload ? false : (bool) $autoload;

	return true;
}

/**
 * Delete an option.
 *
 * @param string $name Option name.
 * @return bool
 */
function delete_option( $name ) {
	$existed = array_key_exists( $name, GiftFlow_Test_Option_Store::$options );

	unset( GiftFlow_Test_Option_Store::$options[ $name ], GiftFlow_Test_Option_Store::$autoload[ $name ] );

	return $existed;
}

/**
 * Current blog id.
 *
 * @return int
 */
function get_current_blog_id() {
	return 1;
}

/**
 * Read a transient, honouring its expiry.
 *
 * @param string $name Transient name.
 * @return mixed Stored value, or false when missing or expired.
 */
function get_transient( $name ) {
	if ( ! array_key_exists( $name, GiftFlow_Test_Option_Store::$transients ) ) {
		return false;
	}

	$entry = GiftFlow_Test_Option_Store::$transients[ $name ];

	if ( $entry['expires_at'] > 0 && $entry['expires_at'] <= time() ) {
		unset( GiftFlow_Test_Option_Store::$transients[ $name ] );

		return false;
	}

	return $entry['value'];
}

/**
 * Store a transient.
 *
 * @param string $name       Transient name.
 * @param mixed  $value      Value.
 * @param int    $expiration Lifetime in seconds; 0 means no expiry.
 * @return bool
 */
function set_transient( $name, $value, $expiration = 0 ) {
	$expiration = (int) $expiration;

	GiftFlow_Test_Option_Store::$transients[ $name ] = array(
		'value'      => $value,
		'expires_at' => $expiration > 0 ? time() + $expiration : 0,
	);

	return true;
}

/**
 * Delete a transient.
 *
 * @param string $name Transient name.
 * @return bool
 */
function delete_transient( $name ) {
	$existed = array_key_exists( $name, GiftFlow_Test_Option_Store::$transients );

	unset( GiftFlow_Test_Option_Store::$transients[ $name ] );

	return $existed;
}

/**
 * Site home URL, overridable through the option store for URL tests.
 *
 * @param string $path Optional path.
 * @return string
 */
function home_url( $path = '' ) {
	$base = isset( GiftFlow_Test_Option_Store::$options['home_url'] )
		? (string) GiftFlow_Test_Option_Store::$options['home_url']
		: 'https://example.test';

	if ( '' === $path ) {
		return $base;
	}

	return rtrim( $base, '/' ) . '/' . ltrim( (string) $path, '/' );
}

/**
 * Admin URL, overridable through the option store for URL tests.
 *
 * @param string $path Optional path.
 * @return string
 */
function admin_url( $path = '' ) {
	$base = isset( GiftFlow_Test_Option_Store::$options['admin_url'] )
		? (string) GiftFlow_Test_Option_Store::$options['admin_url']
		: 'https://example.test/wp-admin/';

	if ( '' === $path ) {
		return $base;
	}

	return rtrim( $base, '/' ) . '/' . ltrim( (string) $path, '/' );
}

/**
 * Whether the current request is served over HTTPS.
 *
 * @return bool
 */
function is_ssl() {
	return 0 === strpos( (string) home_url(), 'https://' );
}

/**
 * Swap the scheme of a URL.
 *
 * @param string      $url    URL.
 * @param string|null $scheme Target scheme.
 * @return string
 */
function set_url_scheme( $url, $scheme = null ) {
	$url = (string) $url;

	if ( null === $scheme || '' === $scheme ) {
		return $url;
	}

	return (string) preg_replace( '#^https?://#i', strtolower( (string) $scheme ) . '://', $url );
}

/**
 * Parse a URL with the given component.
 *
 * @param string $url   URL.
 * @param int    $component Component constant.
 * @return mixed
 */
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

/**
 * Encode a value as JSON.
 *
 * @param mixed $value Value.
 * @param int   $flags Encode flags.
 * @param int   $depth Depth.
 * @return string|false
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, $flags, $depth );
}

/**
 * Current time in the requested format.
 *
 * @param string $type Format: 'mysql', 'timestamp' or a date format.
 * @param bool   $gmt  Unused.
 * @return string|int
 */
function current_time( $type, $gmt = false ) {
	if ( 'timestamp' === $type || 'U' === $type ) {
		return time();
	}

	return gmdate( 'mysql' === $type ? 'Y-m-d H:i:s' : $type );
}

/**
 * Generate a UUID v4.
 *
 * @return string
 */
function wp_generate_uuid4() {
	return sprintf(
		'%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
		wp_rand( 0, 0xffff ),
		wp_rand( 0, 0xffff ),
		wp_rand( 0, 0xffff ),
		wp_rand( 0, 0x0fff ) | 0x4000,
		wp_rand( 0, 0x3fff ) | 0x8000,
		wp_rand( 0, 0xffff ),
		wp_rand( 0, 0xffff ),
		wp_rand( 0, 0xffff )
	);
}

/**
 * Deterministic pseudo random integer.
 *
 * @param int $min Minimum.
 * @param int $max Maximum.
 * @return int
 */
function wp_rand( $min = 0, $max = 0 ) {
	static $seed = 424242;

	$seed = ( $seed * 1103515245 + 12345 ) % 2147483647;

	return 0 === $max ? $seed : $min + ( $seed % max( 1, $max - $min + 1 ) );
}

/**
 * Apply a filter, returning the first value unless a callback is attached.
 *
 * @param string $hook      Filter name.
 * @param mixed  $value     Value.
 * @param mixed  ...$args   Extra arguments.
 * @return mixed
 */
function apply_filters( $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['gf_stub_hooks'][ $hook ] ) ) {
		return $value;
	}

	foreach ( $GLOBALS['gf_stub_hooks'][ $hook ] as $callback ) {
		$value = call_user_func_array( $callback, array_merge( array( $value ), $args ) );
	}

	return $value;
}

/**
 * Run an action: every callback registered with add_action() in unit tests.
 *
 * @param string $hook Hook name.
 * @param mixed  ...$args Arguments.
 * @return void
 */
function do_action( $hook, ...$args ) {
	if ( empty( $GLOBALS['gf_stub_hooks'][ $hook ] ) ) {
		return;
	}

	foreach ( $GLOBALS['gf_stub_hooks'][ $hook ] as $callback ) {
		call_user_func_array( $callback, $args );
	}
}

/**
 * Read post meta from the unit-test store.
 *
 * @param int    $post_id Post ID.
 * @param string $key     Meta key.
 * @param bool   $single  Single value.
 * @return mixed
 */
function get_post_meta( $post_id, $key = '', $single = false ) {
	$value = $GLOBALS['gf_stub_meta'][ (int) $post_id ][ $key ] ?? '';

	return $single ? $value : array( $value );
}

/**
 * Write post meta to the unit-test store.
 *
 * @param int    $post_id Post ID.
 * @param string $key     Meta key.
 * @param mixed  $value   Value.
 * @return bool
 */
function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['gf_stub_meta'][ (int) $post_id ][ $key ] = $value;

	// Tests that also keep the rows in SQLite (SqliteWpdbTestCase) mirror the write there.
	if ( isset( $GLOBALS['gf_stub_meta_write_hook'] ) && is_callable( $GLOBALS['gf_stub_meta_write_hook'] ) ) {
		call_user_func( $GLOBALS['gf_stub_meta_write_hook'], (int) $post_id, (string) $key, $value );
	}

	return true;
}

/**
 * Register an action (no-op in unit tests).
 *
 * @param string $hook     Hook name.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @param int    $accepted Accepted args.
 * @return bool
 */
function add_action( $hook, $callback, $priority = 10, $accepted = 1 ) {
	$GLOBALS['gf_stub_hooks'][ $hook ][] = $callback;

	return true;
}

/**
 * Register a filter in unit tests.
 *
 * @param string $hook     Hook name.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @param int    $accepted Accepted args.
 * @return bool
 */
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) {
	$GLOBALS['gf_stub_hooks'][ $hook ][] = $callback;

	return true;
}

/**
 * Translate a string.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 * @return string
 */
function __( $text, $domain = 'default' ) {
	return $text;
}

/**
 * Translate a singular or plural string.
 *
 * @param string $single Singular text.
 * @param string $plural Plural text.
 * @param int    $number Count.
 * @param string $domain Text domain.
 * @return string
 */
function _n( $single, $plural, $number, $domain = 'default' ) {
	return 1 === (int) $number ? $single : $plural;
}

/**
 * Translate and escape a string.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 * @return string
 */
function esc_html__( $text, $domain = 'default' ) {
	return $text;
}

/**
 * Escape HTML.
 *
 * @param string $text Text.
 * @return string
 */
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * Non-negative integer.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	function absint( $value ) {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'get_post_type' ) ) {
	/**
	 * Post type from the post store.
	 *
	 * @param int $post_id Post ID.
	 * @return string|false
	 */
	function get_post_type( $post_id ) {
		return $GLOBALS['gf_stub_posts'][ (int) $post_id ]['post_type'] ?? false;
	}
}

if ( ! function_exists( 'get_post_status' ) ) {
	/**
	 * Post status from the post store.
	 *
	 * @param int $post_id Post ID.
	 * @return string|false
	 */
	function get_post_status( $post_id ) {
		return $GLOBALS['gf_stub_posts'][ (int) $post_id ]['post_status'] ?? false;
	}
}

if ( ! function_exists( 'get_the_title' ) ) {
	/**
	 * Title from the post store.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	function get_the_title( $post_id = 0 ) {
		return (string) ( $GLOBALS['gf_stub_posts'][ (int) $post_id ]['post_title'] ?? '' );
	}
}

if ( ! function_exists( 'get_user_meta' ) ) {
	/**
	 * User meta from $GLOBALS['gf_stub_user_meta'].
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @param bool   $single  Single value.
	 * @return mixed
	 */
	function get_user_meta( $user_id, $key = '', $single = false ) {
		$value = $GLOBALS['gf_stub_user_meta'][ (int) $user_id ][ $key ] ?? null;

		if ( null === $value ) {
			return $single ? '' : array();
		}

		return $single ? $value : array( $value );
	}
}

if ( ! function_exists( 'update_user_meta' ) ) {
	/**
	 * Store user meta.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Value.
	 * @return bool
	 */
	function update_user_meta( $user_id, $key, $value ) {
		$GLOBALS['gf_stub_user_meta'][ (int) $user_id ][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_user_meta' ) ) {
	/**
	 * Delete user meta.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @return bool
	 */
	function delete_user_meta( $user_id, $key ) {
		unset( $GLOBALS['gf_stub_user_meta'][ (int) $user_id ][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Capabilities from $GLOBALS['gf_stub_caps'].
	 *
	 * @param string $capability Capability.
	 * @return bool
	 */
	function current_user_can( $capability ) {
		return in_array( $capability, (array) ( $GLOBALS['gf_stub_caps'] ?? array() ), true );
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	/**
	 * Valid when the nonce equals "valid-{action}".
	 *
	 * @param string $nonce  Nonce.
	 * @param string $action Action.
	 * @return int|false
	 */
	function wp_verify_nonce( $nonce, $action = -1 ) {
		return 'valid-' . $action === $nonce ? 1 : false;
	}
}

if ( ! function_exists( 'get_edit_post_link' ) ) {
	/**
	 * Edit link of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	function get_edit_post_link( $post_id ) {
		return 'post.php?post=' . (int) $post_id . '&action=edit';
	}
}

/**
 * Escape an attribute.
 *
 * @param string $text Text.
 * @return string
 */
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}

if ( ! function_exists( 'esc_attr__' ) ) {
	/**
	 * Translate and escape an attribute.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 * @return string
	 */
	function esc_attr__( $text, $domain = 'default' ) {
		return esc_attr( $text );
	}
}

/**
 * Format a local date, using UTC in the stub environment.
 *
 * @param string $format    Date format.
 * @param int    $timestamp Timestamp.
 * @return string
 */
function date_i18n( $format, $timestamp = false ) {
	$timestamp = false === $timestamp ? time() : (int) $timestamp;

	return gmdate( $format, $timestamp );
}

/**
 * Sanitize a text field value.
 *
 * @param string $value Value.
 * @return string
 */
function sanitize_text_field( $value ) {
	return is_string( $value ) ? trim( preg_replace( '/[\r\n\t]+/', ' ', $value ) ) : '';
}

/**
 * Sanitize a key.
 *
 * @param string $value Value.
 * @return string
 */
function sanitize_key( $value ) {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) );
}

/**
 * Dispatch an HTTP request through the configured unit-test transport.
 *
 * @param string $url  URL.
 * @param array  $args Request arguments.
 * @return array|WP_Error
 */
function wp_remote_request( $url, $args = array() ) {
	$callback = GiftFlow_Test_Option_Store::$http_callback;
	if ( is_callable( $callback ) ) {
		return $callback( (string) ( $args['method'] ?? 'GET' ), (string) $url, (array) $args );
	}
	return new WP_Error( 'http_not_configured', 'HTTP transport is not configured.' );
}

/**
 * Retrieve an HTTP response status code.
 *
 * @param array $response Response array.
 * @return int
 */
function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
}

/**
 * Retrieve an HTTP response body.
 *
 * @param array $response Response array.
 * @return string
 */
function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

/**
 * Whether a value is a WP_Error.
 *
 * @param mixed $thing Value.
 * @return bool
 */
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/**
 * Minimal WP_Error stand-in.
 */
class WP_Error {

	/**
	 * Error code.
	 *
	 * @var string
	 */
	public $code;

	/**
	 * Error message.
	 *
	 * @var string
	 */
	public $message;

	/**
	 * Constructor.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 */
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	/**
	 * Error code.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Error message.
	 *
	 * @return string
	 */
	public function get_error_message() {
		return $this->message;
	}
}

// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound.

/**
 * Query posts from the unit-test store `$GLOBALS['gf_stub_posts']` (id => post_type, post_status, post_date).
 *
 * Supports post_type, post_status, meta_query clauses with `=` (default), EXISTS and NOT EXISTS against
 * `$GLOBALS['gf_stub_meta']`, orderby date (newest first, then ID) or ID, posts_per_page and fields ids.
 *
 * @param array $args Query arguments.
 * @return array
 */
function get_posts( $args = array() ) {
	$type     = $args['post_type'] ?? 'post';
	$statuses = (array) ( $args['post_status'] ?? array( 'publish' ) );
	$matches  = array();

	foreach ( (array) ( $GLOBALS['gf_stub_posts'] ?? array() ) as $id => $post ) {
		if ( ( $post['post_type'] ?? '' ) !== $type ) {
			continue;
		}

		if ( ! in_array( $post['post_status'] ?? 'publish', $statuses, true ) ) {
			continue;
		}

		$ok = true;

		foreach ( (array) ( $args['meta_query'] ?? array() ) as $key => $clause ) {
			if ( 'relation' === $key || ! is_array( $clause ) ) {
				continue;
			}

			$value   = $GLOBALS['gf_stub_meta'][ (int) $id ][ $clause['key'] ] ?? '';
			$exists  = '' !== $value && null !== $value;
			$compare = $clause['compare'] ?? '=';

			if ( 'EXISTS' === $compare ) {
				$ok = $ok && $exists;
			} elseif ( 'NOT EXISTS' === $compare ) {
				$ok = $ok && ! $exists;
			} else {
				$ok = $ok && $exists && (string) $value === (string) $clause['value'];
			}
		}

		if ( $ok ) {
			$matches[ (int) $id ] = $post;
		}
	}

	$by_date = isset( $args['orderby'] ) && is_array( $args['orderby'] ) && isset( $args['orderby']['date'] );

	uksort(
		$matches,
		static function ( $a, $b ) use ( $matches, $by_date ) {
			if ( $by_date ) {
				$cmp = strcmp( (string) ( $matches[ $b ]['post_date'] ?? '' ), (string) ( $matches[ $a ]['post_date'] ?? '' ) );

				return 0 !== $cmp ? $cmp : $b <=> $a;
			}

			return $a <=> $b;
		}
	);

	$limit = (int) ( $args['posts_per_page'] ?? 5 );
	$ids   = array_keys( $matches );

	if ( $limit > 0 ) {
		$ids = array_slice( $ids, 0, $limit );
	}

	return $ids;
}

/**
 * Current user ID.
 *
 * @return int
 */
function get_current_user_id() {
	return (int) ( $GLOBALS['gf_stub_user_id'] ?? 1 );
}

/**
 * Allow post HTML (identity in unit tests).
 *
 * @param string $content Content.
 * @return string
 */
function wp_kses_post( $content ) {
	return (string) $content;
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	/**
	 * Site info stub: only the version is used by the unit tests.
	 *
	 * @param string $show Field name.
	 * @return string
	 */
	function get_bloginfo( $show = '' ) {
		return 'version' === $show ? '6.9' : '';
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/**
	 * Strip tags stub.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- This is the stub of wp_strip_all_tags().
	}
}

if ( ! function_exists( 'is_email' ) ) {
	/**
	 * Email check stub.
	 *
	 * @param string $email Email.
	 * @return string|false
	 */
	function is_email( $email ) {
		return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
	}
}

if ( ! function_exists( 'get_avatar_url' ) ) {
	/**
	 * Avatar URL stub: a fake Gravatar URL that carries the requested default.
	 *
	 * @param string $id_or_email Email.
	 * @param array  $args        Arguments.
	 * @return string
	 */
	function get_avatar_url( $id_or_email, $args = array() ) {
		return 'https://avatar.test/' . md5( strtolower( trim( (string) $id_or_email ) ) ) . '?d=' . ( $args['default'] ?? 'mm' );
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	/**
	 * Echo translated, escaped text.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 * @return void
	 */
	function esc_html_e( $text, $domain = 'default' ) {
		echo esc_html( $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the stub above.
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * Escape a URL (unit-test stub: HTML-escape only).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url( $url ) {
		return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_js' ) ) {
	/**
	 * Escape text for an inline script string (unit-test stub).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function esc_js( $text ) {
		return addslashes( (string) $text );
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	/**
	 * A fixed nonce for unit tests.
	 *
	 * @param string|int $action Nonce action.
	 * @return string
	 */
	function wp_create_nonce( $action = -1 ) {
		return 'nonce-' . $action;
	}
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
	/**
	 * Echo a hidden nonce field (unit-test stub).
	 *
	 * @param string|int $action Nonce action.
	 * @param string     $name   Field name.
	 * @return string
	 */
	function wp_nonce_field( $action = -1, $name = '_wpnonce' ) {
		$field = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />';
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		return $field;
	}
}

if ( ! function_exists( 'human_time_diff' ) ) {
	/**
	 * Time difference in words: minutes only, enough for the unit tests.
	 *
	 * @param int $from From timestamp.
	 * @param int $to   To timestamp, default now.
	 * @return string
	 */
	function human_time_diff( $from, $to = 0 ) {
		$to   = $to ? (int) $to : time();
		$mins = max( 1, (int) round( abs( $to - (int) $from ) / 60 ) );
		return 1 === $mins ? '1 min' : $mins . ' mins';
	}
}

if ( ! function_exists( 'wp_date' ) ) {
	/**
	 * Format a timestamp, in UTC in the stub environment.
	 *
	 * @param string   $format    Date format.
	 * @param int|null $timestamp Timestamp, default now.
	 * @return string
	 */
	function wp_date( $format, $timestamp = null ) {
		return gmdate( $format, null === $timestamp ? time() : (int) $timestamp );
	}
}
