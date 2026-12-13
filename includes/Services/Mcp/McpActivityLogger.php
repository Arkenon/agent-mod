<?php

/**
 * MCP activity logger.
 *
 * Observability handler given to AgentMod's MCP server: the adapter reports
 * every request to it, and tool calls are written to the activity log. The
 * adapter creates this class by name, so it implements the adapter's
 * interface and must only be loaded once the adapter is available.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since 1.4.0
 */

namespace AgentMod\Services\Mcp;

use AgentMod\Common\Constants;
use AgentMod\Common\DI;
use Throwable;
use WP\MCP\Infrastructure\Observability\Contracts\McpObservabilityHandlerInterface;

defined('ABSPATH') || exit;

final class McpActivityLogger implements McpObservabilityHandlerInterface
{
	/**
	 * Records a tool call from the AgentMod server in the activity log.
	 *
	 * @param string               $event       Event name.
	 * @param array<string, mixed> $tags        Event tags.
	 * @param float|null           $duration_ms Duration in milliseconds.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function record_event(string $event, array $tags = array(), ?float $duration_ms = null): void
	{
		if ('mcp.request' !== $event || 'tools/call' !== ($tags['method'] ?? '')) {
			return;
		}

		if (Constants::MCP_SERVER_ID !== ($tags['server_id'] ?? '')) {
			return;
		}

		$tool = (string) ($tags['ability_name'] ?? $tags['tool_name'] ?? '');

		if ('' === $tool) {
			return;
		}

		try {
			DI::container()->get(McpActivityLogService::class)->append(
				$tool,
				(string) ($tags['status'] ?? 'success'),
				is_string($tags['failure_reason'] ?? null) ? $tags['failure_reason'] : '',
				$duration_ms
			);
		} catch (Throwable $e) {
			// A logging failure must never affect the tool call.
			return;
		}
	}
}
