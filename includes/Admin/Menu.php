<?php
/**
 * Admin menu and React SPA asset enqueuing.
 *
 * Registers the top-level MediaShield menu and enqueues the React admin
 * bundle only on MediaShield admin pages.
 *
 * @package MediaShield\Admin
 */

namespace MediaShield\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Menu
 *
 * Admin menu and React SPA asset enqueuing.
 *
 * @since 1.0.0
 */
class Menu {

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'scope_creator_video_list' ) );
		add_filter( 'wp_count_posts', array( __CLASS__, 'scope_creator_video_counts' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_pro_notice' ) );
		add_action( 'wp_ajax_ms_dismiss_pro_notice', array( __CLASS__, 'dismiss_pro_notice' ) );
	}

	/**
	 * Register the top-level admin menu.
	 */
	public static function register_menu(): void {
		add_menu_page(
			__( 'MediaShield', 'mediashield' ),
			__( 'MediaShield', 'mediashield' ),
			'manage_options',
			'mediashield',
			array( __CLASS__, 'render_page' ),
			'dashicons-video-alt3',
			30
		);

		// A creator granted upload_mediashield (FIRST_HOUR C1) is not an admin
		// and cannot open the MediaShield screen, and the video type is kept
		// out of the menu, so the capability had no way in (Basecamp
		// 10499285740). Give them the classic Videos list and Add New.
		if ( ! current_user_can( 'manage_options' ) && current_user_can( 'upload_mediashield' ) ) {
			add_menu_page(
				__( 'Videos', 'mediashield' ),
				__( 'Videos', 'mediashield' ),
				'upload_mediashield',
				'edit.php?post_type=mediashield_video',
				'',
				'dashicons-video-alt3',
				30
			);
			add_submenu_page( 'edit.php?post_type=mediashield_video', __( 'All videos', 'mediashield' ), __( 'All videos', 'mediashield' ), 'upload_mediashield', 'edit.php?post_type=mediashield_video' );
			add_submenu_page( 'edit.php?post_type=mediashield_video', __( 'Add New Video', 'mediashield' ), __( 'Add New', 'mediashield' ), 'upload_mediashield', 'post-new.php?post_type=mediashield_video' );
		}
	}

	/**
	 * A creator who cannot edit others' videos sees only their own in the
	 * Videos list (Basecamp 10499285740, FIRST_HOUR C2), the same rule as the
	 * core "Mine" view. Editors and admins keep the full list.
	 *
	 * @param \WP_Query $query The main admin list query.
	 */
	public static function scope_creator_video_list( \WP_Query $query ): void {
		if ( $query->is_main_query() && 'mediashield_video' === $query->get( 'post_type' ) && self::creator_list_is_scoped() ) {
			$query->set( 'author', get_current_user_id() );
		}
	}

	/**
	 * The status links above that list (All, Published, Drafts, Trash) count
	 * the same videos the list shows (Basecamp 10499835623). Core counts every
	 * author's, so a creator read "Drafts (6)" and got an empty list.
	 *
	 * @param object $counts Core's counts by status.
	 * @param string $type   Post type counted.
	 * @return object
	 */
	public static function scope_creator_video_counts( $counts, $type ) {
		if ( 'mediashield_video' !== $type || ! self::creator_list_is_scoped() ) {
			return $counts;
		}
		return \MediaShield\CPT\VideoPostType::count_by_author( get_current_user_id() );
	}

	/**
	 * Is this the Videos list of someone who may not edit others' videos?
	 *
	 * @return bool
	 */
	private static function creator_list_is_scoped(): bool {
		global $pagenow;
		return is_admin() && 'edit.php' === $pagenow && ! current_user_can( 'edit_others_posts' );
	}

	/**
	 * Render the admin SPA root.
	 */
	public static function render_page(): void {
		// Hardcoded HTML containers — no dynamic content, safe to output directly.
		echo '<div id="mediashield-admin-root" class="mediashield-admin"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static HTML.
		echo '<noscript><p style="padding:20px;">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static HTML.
		echo esc_html__( 'JavaScript is required for the MediaShield admin dashboard.', 'mediashield' );
		echo '</p></noscript>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static HTML.
	}

	/**
	 * Enqueue admin SPA assets only on MediaShield pages.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_mediashield' !== $hook_suffix ) {
			return;
		}

		$ver       = MEDIASHIELD_VERSION;
		$build_dir = MEDIASHIELD_PATH . 'build/admin/';
		$build_url = MEDIASHIELD_URL . 'build/admin/';

		\MediaShield\Core\Assets::enqueue_admin_bundle( 'mediashield-admin' );

		// Pro-notice dismiss handler (replaces the former inline script).
		wp_enqueue_script(
			'mediashield-admin-notice',
			MEDIASHIELD_URL . 'assets/js/admin-notice.js',
			array( 'mediashield-request' ),
			$ver,
			true
		);

		// CSS: webpack outputs index.css (not style-index.css).
		$css_file = file_exists( $build_dir . 'style-index.css' ) ? 'style-index.css' : 'index.css';
		wp_enqueue_style(
			'mediashield-admin',
			$build_url . $css_file,
			array( 'wp-components' ),
			// Its own file time: a CSS-only change leaves the JS hash alone.
			(string) filemtime( $build_dir . $css_file )
		);

		// Localize config.
		wp_localize_script(
			'mediashield-admin',
			'mediashieldAdmin',
			array(
				'restUrl'               => rest_url( 'mediashield/v1/' ),
				'wpRestUrl'             => rest_url( 'wp/v2/' ),
				'nonce'                 => wp_create_nonce( 'wp_rest' ),
				'version'               => $ver,
				'userId'                => get_current_user_id(),
				// The signed-in admin's own address: tests such as Pro's test digest go there.
				'userEmail'             => wp_get_current_user()->user_email,
				'adminUrl'              => admin_url(),
				'siteUrl'               => home_url(),
				'isProActive'           => defined( 'MEDIASHIELD_PRO_VERSION' ),
				// Settings shows "Require X% watched" when an LMS that enforces
				// it is active: Learnomy (Free) or LearnDash (Pro).
				'isLearnomyActive'      => function_exists( '\\Learnomy\\table' ),
				// Learnomy 2.4.1+ sets "watch to complete" on each lesson, so
				// once it has moved the site-wide % onto them, Settings
				// explains that instead of offering the site-wide %.
				'learnomyOwnsWatchRule' => \MediaShield\Integrations\Learnomy::owns_watch_rule(),
				// Video Ads shows only where WB Ad Manager's video ads are
				// installed (the class AdManagerBridge reads them from).
				'isAdManagerActive'     => class_exists( '\\WBAM_Pro\\Modules\\AdTypes\\Video_Ad_Resolver' ),
				// The Analytics screens' first-run notice (Basecamp 10478806397).
				'firstRun'              => \MediaShield\REST\AnalyticsController::first_run_state(),
				'newVideoUrl'           => admin_url( 'post-new.php?post_type=mediashield_video' ),
				'newPageUrl'            => admin_url( 'post-new.php?post_type=page' ),
			) + self::vocabulary()
		);
	}

	/**
	 * The words every admin screen shares, printed with each admin bundle.
	 *
	 * The protection levels and the refusal for a link that cannot play come
	 * from PHP so the edit screen, the SPA, the wizard and the block say the
	 * same thing (Basecamp 10545260510, 10545260436).
	 *
	 * @since 1.4.4
	 *
	 * @return array<string, mixed>
	 */
	public static function vocabulary(): array {
		return array(
			'defaultProtection' => \MediaShield\Player\Protection::default_level(),
			'protectionLevels'  => \MediaShield\Player\Protection::levels(),
			'siteDefaultLabel'  => \MediaShield\Player\Protection::site_default_label(),
			'unplayableMessage' => \MediaShield\Support\Platforms::unplayable_message(),
			'wizardLinkHint'    => \MediaShield\Support\Platforms::wizard_link_hint(),
			'linkHint'          => \MediaShield\Support\Platforms::link_hint(),
		);
	}

	/**
	 * Show a dismissible Pro upsell notice after 7 days.
	 *
	 * Only displays on the MediaShield admin page and only when Pro is not active.
	 */
	public static function maybe_show_pro_notice(): void {
		if ( defined( 'MEDIASHIELD_PRO_VERSION' ) ) {
			return;
		}

		if ( get_option( 'ms_pro_notice_dismissed' ) ) {
			return;
		}

		$activated = get_option( 'ms_activated_at' );
		if ( ! $activated ) {
			update_option( 'ms_activated_at', time() );
			return;
		}

		// Show after 7 days.
		if ( time() - (int) $activated < 7 * DAY_IN_SECONDS ) {
			return;
		}

		// Only on MediaShield admin pages.
		$screen = get_current_screen();
		if ( ! $screen || 'toplevel_page_mediashield' !== $screen->base ) {
			return;
		}

		$nonce = wp_create_nonce( 'ms_dismiss_pro' );
		?>
		<div class="notice notice-info is-dismissible ms-pro-notice" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<p>
				<strong><?php esc_html_e( 'Unlock the full power of MediaShield', 'mediashield' ); ?></strong> &mdash;
				<?php esc_html_e( 'Heatmap analytics, LMS integration, platform imports, and more.', 'mediashield' ); ?>
				<a href="https://wbcomdesigns.com/downloads/mediashield-pro/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get MediaShield Pro', 'mediashield' ); ?> &rarr;</a>
			</p>
		</div>
		<?php
		// Dismiss behavior lives in assets/js/admin-notice.js (enqueued on this screen).
	}

	/**
	 * AJAX handler: dismiss the Pro upsell notice permanently.
	 */
	public static function dismiss_pro_notice(): void {
		check_ajax_referer( 'ms_dismiss_pro', 'nonce' );

		// Nonce proves intent, not authorization — gate on capability too so a
		// low-privilege logged-in user cannot dismiss the admin-only notice.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'mediashield' ) ), 403 );
		}

		update_option( 'ms_pro_notice_dismissed', true );
		wp_send_json_success();
	}
}
