<?php
/**
 * Render every settings tab as an administrator and fail on any PHP error.
 *
 * Added by the ClassicPress fork: there is no browser test here, so this is
 * the check that the settings screens still work on ClassicPress.
 *
 * @package automattic/wp-super-cache
 */
class AdminTabsRenderTest extends WP_UnitTestCase {

	/**
	 * PHP errors raised while a tab renders.
	 *
	 * @var string[]
	 */
	private $php_errors = array();

	/**
	 * The wp-config.php this test created, if any.
	 *
	 * @var string
	 */
	private static $created_config = '';

	/**
	 * The plugin edits wp-config.php and stops when it cannot find one.
	 * A test install has only wp-tests-config.php, so create a small one.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		$config = dirname( ABSPATH ) . '/wp-config.php';
		if ( ! file_exists( ABSPATH . 'wp-config.php' ) && ! file_exists( $config ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $config, "<?php\ndefine( 'WP_CACHE', true );\n" );
			self::$created_config = $config;
		}
	}

	public static function tear_down_after_class() {
		if ( self::$created_config ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			unlink( self::$created_config );
		}
		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();
		// The settings page stops with an error when the site has no permalinks.
		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'settings_page_classic-cache' );
	}

	public function tear_down() {
		unset( $_GET['tab'] );
		parent::tear_down();
	}

	/**
	 * The settings tabs.
	 *
	 * @return array[]
	 */
	public function tab_provider() {
		return array(
			'easy'     => array( 'easy' ),
			'settings' => array( 'settings' ),
			'cdn'      => array( 'cdn' ),
			'contents' => array( 'contents' ),
			'preload'  => array( 'preload' ),
			'plugins'  => array( 'plugins' ),
			'debug'    => array( 'debug' ),
		);
	}

	/**
	 * @dataProvider tab_provider
	 *
	 * @param string $tab The tab to render.
	 */
	public function test_tab_renders_without_php_errors( $tab ) {
		if ( ! WP_CACHE ) {
			$this->markTestSkipped( 'Needs define( \'WP_CACHE\', true ) in wp-tests-config.php, like a real cache site.' );
		}

		$this->load_plugin_config();
		$_GET['tab'] = $tab;

		$output = $this->render_settings_page();

		$this->assertSame( array(), $this->php_errors );
		$this->assertStringContainsString( 'wpsc-settings-table', $output );
	}

	/**
	 * Loads wp-cache-config.php into globals and creates the cache folder.
	 *
	 * On a real site advanced-cache.php does this at boot, at global scope.
	 */
	private function load_plugin_config() {
		global $wp_cache_config_file;

		ob_start();
		wp_cache_verify_config_file();
		ob_end_clean();

		$settings = ( static function ( $config_file ) {
			include $config_file;
			return get_defined_vars();
		} )( $wp_cache_config_file );
		unset( $settings['config_file'] );

		foreach ( $settings as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}

		wp_mkdir_p( $GLOBALS['cache_path'] );
	}

	/**
	 * Renders the settings page and records PHP errors instead of throwing them.
	 *
	 * @return string The page HTML.
	 */
	private function render_settings_page() {
		$this->php_errors = array();

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- test needs to collect every error.
		set_error_handler(
			function ( $errno, $errstr, $errfile, $errline ) {
				$this->php_errors[] = "$errstr in $errfile:$errline";
				return true;
			}
		);

		ob_start();
		try {
			wp_cache_manager();
		} finally {
			$output = ob_get_clean();
			restore_error_handler();
		}

		return $output;
	}
}
