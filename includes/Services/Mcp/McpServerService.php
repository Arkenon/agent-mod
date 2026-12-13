<?php

/**
 * AgentMod MCP server.
 *
 * Registers AgentMod's own MCP server with the MCP Adapter, at
 * /wp-json/agent-mod/mcp. Abilities are listed as tools under their own names
 * (not through the adapter's discover/execute proxy), filtered by the access
 * mode. Every tool call still runs the ability's own permission check as the
 * connected user.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since 1.4.0
 */

namespace AgentMod\Services\Mcp;

use AgentMod\Common\Constants;
use WP_REST_Request;

defined('ABSPATH') || exit;

final class McpServerService
{
	/**
	 * MCP settings.
	 *
	 * @var McpSettingsService
	 * @since 1.4.0
	 */
	private McpSettingsService $settings;

	/**
	 * Ability policy (which tools each mode exposes).
	 *
	 * @var McpAbilityPolicyService
	 * @since 1.4.0
	 */
	private McpAbilityPolicyService $policy;

	/**
	 * Constructor. Binds the adapter's init hook when MCP is turned on.
	 *
	 * @param McpSettingsService      $settings MCP settings.
	 * @param McpAbilityPolicyService $policy   Ability policy.
	 *
	 * @since 1.4.0
	 */
	public function __construct(McpSettingsService $settings, McpAbilityPolicyService $policy)
	{
		$this->settings = $settings;
		$this->policy   = $policy;

		if ($this->settings->isEnabled()) {
			add_action('mcp_adapter_init', [$this, 'registerServer']);
		}
	}

	/**
	 * The server's endpoint URL.
	 *
	 * @return string
	 * @since 1.4.0
	 */
	public static function endpointUrl(): string
	{
		return rest_url(Constants::MCP_ROUTE_NAMESPACE . '/' . Constants::MCP_ROUTE);
	}

	/**
	 * Creates the AgentMod server on the adapter.
	 *
	 * @param object $adapter The \WP\MCP\Core\McpAdapter instance.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function registerServer($adapter): void
	{
		if (! is_object($adapter) || ! method_exists($adapter, 'create_server')) {
			return;
		}

		$result = $adapter->create_server(
			Constants::MCP_SERVER_ID,
			Constants::MCP_ROUTE_NAMESPACE,
			Constants::MCP_ROUTE,
			__('AgentMod', 'agent-mod'),
			__('WordPress site management tools from AgentMod: posts, pages, templates, patterns, navigation, terms, plugins, themes, users and settings.', 'agent-mod'),
			AGENT_MOD_VERSION,
			[\WP\MCP\Transport\HttpTransport::class],
			\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class,
			McpActivityLogger::class,
			$this->policy->serverToolNames(),
			[],
			[],
			[$this, 'checkTransportPermission']
		);

		if (is_wp_error($result)) {
			_doing_it_wrong(
				__METHOD__,
				esc_html(sprintf('AgentMod: the MCP server could not be created: %s', $result->get_error_message())),
				esc_html(AGENT_MOD_VERSION)
			);
		}
	}

	/**
	 * Transport permission: the MCP server is on and the authenticated user
	 * may connect. Marks the request as an AgentMod MCP request.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return bool
	 * @since 1.4.0
	 */
	public function checkTransportPermission($request): bool
	{
		if (! $this->settings->isEnabled() || ! is_user_logged_in()) {
			return false;
		}

		/**
		 * Filters the capability a user needs to connect to the MCP server.
		 *
		 * @since 1.4.0
		 *
		 * @param string          $capability Capability. Default 'edit_posts'.
		 * @param WP_REST_Request $request    The request.
		 */
		$capability = (string) apply_filters('agent_mod_mcp_required_capability', Constants::MCP_REQUIRED_CAPABILITY, $request);

		if (! current_user_can('' !== $capability ? $capability : Constants::MCP_REQUIRED_CAPABILITY)) {
			return false;
		}

		McpContext::enter();

		return true;
	}
}
