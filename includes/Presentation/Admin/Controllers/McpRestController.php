<?php

/**
 * REST controller for the MCP Server page and the setup wizard.
 *
 * Routes (agent-mod/v1, administrators only):
 * - GET    /mcp                  page state
 * - POST   /mcp/settings         save enabled / access_mode / extra_abilities / tool_mode / disabled_integrations
 * - POST   /mcp/passwords        create a connection password
 * - DELETE /mcp/passwords/<uuid> revoke a connection password
 * - DELETE /mcp/log              clear the activity log
 *
 * @package    AgentMod
 * @subpackage Presentation\Admin\Controllers
 * @since      1.4.0
 */

namespace AgentMod\Presentation\Admin\Controllers;

use AgentMod\Common\Constants;
use AgentMod\Services\Mcp\McpActivityLogService;
use AgentMod\Services\Mcp\McpAdminService;
use AgentMod\Services\Mcp\McpConnectionService;
use AgentMod\Services\Mcp\McpSettingsService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

final class McpRestController
{
	/**
	 * MCP settings.
	 *
	 * @var McpSettingsService
	 * @since 1.4.0
	 */
	private McpSettingsService $settings;

	/**
	 * Page state builder.
	 *
	 * @var McpAdminService
	 * @since 1.4.0
	 */
	private McpAdminService $admin;

	/**
	 * Connection passwords.
	 *
	 * @var McpConnectionService
	 * @since 1.4.0
	 */
	private McpConnectionService $connection;

	/**
	 * Activity log.
	 *
	 * @var McpActivityLogService
	 * @since 1.4.0
	 */
	private McpActivityLogService $log;

	/**
	 * Constructor. Binds the route registration.
	 *
	 * @param McpSettingsService    $settings   MCP settings.
	 * @param McpAdminService       $admin      Page state builder.
	 * @param McpConnectionService  $connection Connection passwords.
	 * @param McpActivityLogService $log        Activity log.
	 *
	 * @since 1.4.0
	 */
	public function __construct(
		McpSettingsService $settings,
		McpAdminService $admin,
		McpConnectionService $connection,
		McpActivityLogService $log
	) {
		$this->settings   = $settings;
		$this->admin      = $admin;
		$this->connection = $connection;
		$this->log        = $log;

		add_action('rest_api_init', [$this, 'registerRoutes']);
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function registerRoutes(): void
	{
		$permission = [$this, 'canManage'];

		register_rest_route(Constants::REST_NAMESPACE, '/mcp', [
			'methods'             => 'GET',
			'callback'            => [$this, 'getState'],
			'permission_callback' => $permission,
		]);

		register_rest_route(Constants::REST_NAMESPACE, '/mcp/settings', [
			'methods'             => 'POST',
			'callback'            => [$this, 'saveSettings'],
			'permission_callback' => $permission,
			'args'                => [
				'enabled'     => ['type' => 'boolean'],
				'access_mode' => ['type' => 'string', 'enum' => McpSettingsService::MODES],
				'extra_abilities' => ['type' => 'array', 'items' => ['type' => 'string']],
				'tool_mode'       => ['type' => 'string', 'enum' => McpSettingsService::TOOL_MODES],
				'disabled_integrations' => ['type' => 'array', 'items' => ['type' => 'string']],
			],
		]);

		register_rest_route(Constants::REST_NAMESPACE, '/mcp/passwords', [
			'methods'             => 'POST',
			'callback'            => [$this, 'createPassword'],
			'permission_callback' => $permission,
		]);

		register_rest_route(Constants::REST_NAMESPACE, '/mcp/passwords/(?P<uuid>[a-f0-9-]{36})', [
			'methods'             => 'DELETE',
			'callback'            => [$this, 'revokePassword'],
			'permission_callback' => $permission,
		]);

		register_rest_route(Constants::REST_NAMESPACE, '/mcp/log', [
			'methods'             => 'DELETE',
			'callback'            => [$this, 'clearLog'],
			'permission_callback' => $permission,
		]);
	}

	/**
	 * Only administrators manage the MCP server.
	 *
	 * @return bool
	 * @since 1.4.0
	 */
	public function canManage(): bool
	{
		return current_user_can('manage_options');
	}

	/**
	 * GET /mcp
	 *
	 * @return WP_REST_Response
	 * @since 1.4.0
	 */
	public function getState(): WP_REST_Response
	{
		return new WP_REST_Response($this->admin->state(get_current_user_id()));
	}

	/**
	 * POST /mcp/settings
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 * @since 1.4.0
	 */
	public function saveSettings(WP_REST_Request $request): WP_REST_Response
	{
		$data = [];

		foreach (['enabled', 'access_mode', 'extra_abilities', 'tool_mode', 'disabled_integrations'] as $key) {
			if ($request->has_param($key)) {
				$data[$key] = $request->get_param($key);
			}
		}

		$this->settings->update($data);

		return new WP_REST_Response($this->admin->state(get_current_user_id()));
	}

	/**
	 * POST /mcp/passwords
	 *
	 * @return WP_REST_Response|WP_Error
	 * @since 1.4.0
	 */
	public function createPassword()
	{
		$created = $this->connection->createPassword(get_current_user_id());

		if (is_wp_error($created)) {
			$created->add_data(['status' => 400]);
			return $created;
		}

		return new WP_REST_Response($created);
	}

	/**
	 * DELETE /mcp/passwords/<uuid>
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 * @since 1.4.0
	 */
	public function revokePassword(WP_REST_Request $request)
	{
		$result = $this->connection->revokePassword(get_current_user_id(), (string) $request->get_param('uuid'));

		if (is_wp_error($result)) {
			return $result;
		}

		return new WP_REST_Response(['passwords' => $this->connection->listPasswords(get_current_user_id())]);
	}

	/**
	 * DELETE /mcp/log
	 *
	 * @return WP_REST_Response
	 * @since 1.4.0
	 */
	public function clearLog(): WP_REST_Response
	{
		$this->log->clear();

		return new WP_REST_Response(['log' => []]);
	}
}
