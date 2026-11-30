<?php
/**
 * The Supercache rewrite rules must go above the CMS rewrite rules.
 *
 * Added by the ClassicPress fork: ClassicPress writes its rules between
 * "# BEGIN ClassicPress" markers, not "# BEGIN WordPress".
 *
 * @package automattic/wp-super-cache
 */
class HtaccessCmsMarkerTest extends WP_UnitTestCase {

	/**
	 * Temporary folder that holds the test .htaccess.
	 *
	 * @var string
	 */
	private $dir = '';

	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';

		$this->dir = trailingslashit( get_temp_dir() ) . 'wpsc-htaccess-' . wp_rand() . '/';
		wp_mkdir_p( $this->dir );

		$GLOBALS['htaccess_path']            = $this->dir;
		$GLOBALS['wp_cache_mobile_enabled']  = 0;
		$GLOBALS['wp_cache_mobile_browsers'] = '';
		$GLOBALS['wp_cache_mobile_prefixes'] = '';
		$GLOBALS['wp_cache_disable_utf8']    = 0;
		update_option( 'permalink_structure', '/%postname%/' );
	}

	public function tear_down() {
		unset( $GLOBALS['htaccess_path'] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		@unlink( $this->dir . '.htaccess' );
		rmdir( $this->dir );
		parent::tear_down();
	}

	/**
	 * The CMS markers that the rules must stay below.
	 *
	 * @return array[]
	 */
	public function marker_provider() {
		return array(
			'ClassicPress' => array( 'ClassicPress', 'WordPress' ),
			'WordPress'    => array( 'WordPress', 'ClassicPress' ),
		);
	}

	/**
	 * @dataProvider marker_provider
	 *
	 * @param string $marker       The marker the CMS block uses.
	 * @param string $other_marker The marker that must not appear.
	 */
	public function test_supercache_rules_go_above_cms_rules( $marker, $other_marker ) {
		$cms_rules = "RewriteEngine On\nRewriteRule . /index.php [L]";
		insert_with_markers( $this->dir . '.htaccess', $marker, explode( "\n", $cms_rules ) );

		$this->assertTrue( wpsc_update_htaccess() );

		$htaccess = file_get_contents( $this->dir . '.htaccess' );
		$this->assertSame( 1, substr_count( $htaccess, '# BEGIN WPSuperCache' ) );
		$this->assertSame( 1, substr_count( $htaccess, "# BEGIN $marker" ) );
		$this->assertStringNotContainsString( "# BEGIN $other_marker", $htaccess );
		$this->assertStringContainsString( 'RewriteRule . /index.php [L]', $htaccess );
		$this->assertLessThan(
			strpos( $htaccess, "# BEGIN $marker" ),
			strpos( $htaccess, '# BEGIN WPSuperCache' ),
			'The Supercache rules must come before the CMS rules.'
		);
	}
}
