<?php

/**
 * MCP Adapter bootstrap.
 *
 * AgentMod bundles the WordPress MCP Adapter under libraries/mcp-adapter/ and
 * loads that copy only when no other copy is available: the standalone
 * "MCP Adapter" plugin, another plugin that bundles it (WooCommerce does) or
 * WordPress core once it ships the adapter. The bundled copy is not part of
 * Composer's autoloader on purpose: that autoloader is registered before
 * plugins_loaded and would load AgentMod's copy of the WP\MCP classes ahead of
 * the standalone plugin's, mixing two versions.
 *
 * Bundled version: MCP Adapter 0.7.3. Update with bin/update-mcp-adapter.sh.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since 1.4.0
 */

namespace AgentMod\Services\Mcp;

defined('ABSPATH') || exit;

final class McpBootstrap
{
	/**
	 * The standalone MCP Adapter plugin's basename.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	public const PLUGIN_BASENAME = 'mcp-adapter/mcp-adapter.php';

	/**
	 * The adapter's main class, used to detect any loaded copy.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const ADAPTER_CLASS = '\WP\MCP\Core\McpAdapter';

	/**
	 * Where the adapter came from: 'plugin', 'external', 'bundled' or ''.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private static string $source = '';

	/**
	 * MCP settings.
	 *
	 * @var McpSettingsService
	 * @since 1.4.0
	 */
	private McpSettingsService $settings;

	/**
	 * Constructor. Runs on plugins_loaded (App::initPluginServices), after
	 * every active plugin's main file has been included.
	 *
	 * @param McpSettingsService $settings MCP settings.
	 *
	 * @since 1.4.0
	 */
	public function __construct(McpSettingsService $settings)
	{
		$this->settings = $settings;
		$this->load();
	}

	/**
	 * Makes the MCP Adapter available when the MCP server is turned on.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function load(): void
	{
		if (! $this->settings->isEnabled()) {
			return;
		}

		if (self::isPluginActive()) {
			self::$source = 'plugin';
			return;
		}

		// Another plugin (or core) provides the adapter. class_exists() also
		// lets a Jetpack-autoloaded copy, such as WooCommerce's, load here.
		if (class_exists(self::ADAPTER_CLASS)) {
			self::$source = 'external';
			return;
		}

		// The bundled Jetpack autoloader is required directly, never the
		// adapter's own includes/Autoloader.php: that file declares
		// WP\MCP\Autoloader unconditionally, so having it loaded would make
		// activating the standalone plugin later in the same request a fatal
		// "Cannot declare class" error. Without it, the standalone plugin's
		// autoloader finds this copy loaded and steps aside.
		$autoloader = self::bundledPath() . 'vendor/autoload_packages.php';

		if (! is_readable($autoloader)) {
			return;
		}

		require_once $autoloader;

		if (! class_exists(\WP\MCP\Plugin::class)) {
			return;
		}

		if (! defined('WP_MCP_DIR')) {
			define('WP_MCP_DIR', self::bundledPath());
		}

		\WP\MCP\Plugin::instance();
		self::$source = 'bundled';
	}

	/**
	 * Directory of the bundled adapter copy, with a trailing slash.
	 *
	 * @return string
	 * @since 1.4.0
	 */
	public static function bundledPath(): string
	{
		return AGENT_MOD_PATH . 'libraries/mcp-adapter/';
	}

	/**
	 * Whether the standalone MCP Adapter plugin is active.
	 *
	 * @return bool
	 * @since 1.4.0
	 */
	public static function isPluginActive(): bool
	{
		if (! function_exists('is_plugin_active')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active(self::PLUGIN_BASENAME);
	}

	/**
	 * Where the loaded adapter came from.
	 *
	 * @return string 'plugin', 'external', 'bundled', or '' when not loaded.
	 * @since 1.4.0
	 */
	public static function source(): string
	{
		return self::$source;
	}

	/**
	 * Version of the loaded adapter, or '' when none is loaded.
	 *
	 * @return string
	 * @since 1.4.0
	 */
	public static function version(): string
	{
		if (! class_exists(self::ADAPTER_CLASS, false)) {
			return '';
		}

		return defined('\WP\MCP\Core\McpAdapter::VERSION') ? (string) \WP\MCP\Core\McpAdapter::VERSION : '';
	}
}
