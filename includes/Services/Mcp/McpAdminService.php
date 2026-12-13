<?php

/**
 * MCP admin service.
 *
 * Builds the state the MCP Server page and the setup wizard show: settings,
 * where the adapter comes from, the endpoint, the exposed tools, the user's
 * connection passwords and the activity log.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since 1.4.0
 */

namespace AgentMod\Services\Mcp;

defined('ABSPATH') || exit;

final class McpAdminService
{
	/**
	 * MCP settings.
	 *
	 * @var McpSettingsService
	 * @since 1.4.0
	 */
	private McpSettingsService $settings;

	/**
	 * Ability policy.
	 *
	 * @var McpAbilityPolicyService
	 * @since 1.4.0
	 */
	private McpAbilityPolicyService $policy;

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
	 * Constructor (PHP-DI autowired).
	 *
	 * @param McpSettingsService      $settings   MCP settings.
	 * @param McpAbilityPolicyService $policy     Ability policy.
	 * @param McpConnectionService    $connection Connection passwords.
	 * @param McpActivityLogService   $log        Activity log.
	 *
	 * @since 1.4.0
	 */
	public function __construct(
		McpSettingsService $settings,
		McpAbilityPolicyService $policy,
		McpConnectionService $connection,
		McpActivityLogService $log
	) {
		$this->settings   = $settings;
		$this->policy     = $policy;
		$this->connection = $connection;
		$this->log        = $log;
	}

	/**
	 * Full page state for the given user.
	 *
	 * @param int $userId User ID.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function state(int $userId): array
	{
		$settings     = $this->settings->get();
		$availability = $this->connection->availability($userId);

		return [
			'settings'     => $settings,
			'endpoint'     => McpServerService::endpointUrl(),
			'adapter'      => $this->adapterStatus(),
			'tools'        => $this->policy->describeTools($settings['access_mode']),
			'extraTools'   => $this->policy->describeExtraCandidates(),
			'integrations' => $this->policy->describeIntegrations(),
			'passwords'    => $this->connection->listPasswords($userId),
			'appPasswords' => [
				'available' => true === $availability,
				'message'   => is_wp_error($availability) ? $availability->get_error_message() : '',
			],
			'log'          => $this->log->describe(),
		];
	}

	/**
	 * Where the MCP Adapter comes from on this site.
	 *
	 * When MCP is off nothing is loaded in this request, so the source that
	 * would be used is reported instead.
	 *
	 * @return array{source: string, version: string}
	 * @since 1.4.0
	 */
	private function adapterStatus(): array
	{
		$source = McpBootstrap::source();

		if ('' === $source) {
			$source = McpBootstrap::isPluginActive() ? 'plugin' : 'bundled';
		}

		return [
			'source'  => $source,
			'version' => McpBootstrap::version(),
		];
	}
}
