<?php

/**
 * Admin controller for the MCP Server page.
 *
 * Registers the "MCP Server" submenu under AgentMod, enqueues its React
 * bundle only on that page, and renders the PHP wrapper template.
 *
 * @package    AgentMod
 * @subpackage Presentation\Admin\Controllers
 * @since      1.4.0
 */

namespace AgentMod\Presentation\Admin\Controllers;

use AgentMod\Common\Constants;
use Exception;

defined('ABSPATH') || exit;

final class McpController
{
	/**
	 * Submenu page slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	public const PAGE_SLUG = 'agent-mod-mcp';

	/**
	 * Registers admin hooks.
	 *
	 * @since 1.4.0
	 */
	public function __construct()
	{
		add_action('admin_menu', [$this, 'addSubMenu']);
		add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
	}

	/**
	 * URL of the MCP Server page.
	 *
	 * @return string
	 * @since 1.4.0
	 */
	public static function pageUrl(): string
	{
		return admin_url('admin.php?page=' . self::PAGE_SLUG);
	}

	/**
	 * Registers the MCP Server submenu page.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function addSubMenu(): void
	{
		add_submenu_page(
			'agent-mod',
			esc_html__('MCP Server', 'agent-mod'),
			esc_html__('MCP Server', 'agent-mod'),
			'manage_options',
			self::PAGE_SLUG,
			[$this, 'renderPage']
		);
	}

	/**
	 * Enqueues the MCP Server React bundle on its page only.
	 *
	 * @param string $hookSuffix Current admin page hook suffix.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function enqueueAssets(string $hookSuffix): void
	{
		if ('agentmod_page_' . self::PAGE_SLUG !== $hookSuffix) {
			return;
		}

		$assetFile = AGENT_MOD_PATH . 'build/mcp-settings/index.asset.php';

		if (! is_readable($assetFile)) {
			return;
		}

		$asset = require $assetFile;

		wp_enqueue_script(
			'agent-mod-mcp-settings',
			AGENT_MOD_URL . 'build/mcp-settings/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_set_script_translations('agent-mod-mcp-settings', 'agent-mod', AGENT_MOD_PATH . 'languages');

		wp_enqueue_style('wp-components');

		if (is_readable(AGENT_MOD_PATH . 'build/mcp-settings/style-index.css')) {
			wp_enqueue_style(
				'agent-mod-mcp-settings',
				AGENT_MOD_URL . 'build/mcp-settings/style-index.css',
				['wp-components'],
				$asset['version']
			);
		}
	}

	/**
	 * Renders the PHP wrapper template.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function renderPage(): void
	{
		ob_start();
		try {
			include Constants::INCLUDES_PATH . 'Presentation/Admin/Views/mcp-content.php';
			echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted internal admin view template.
		} catch (Exception $e) {
			ob_end_clean();
		}
	}
}
