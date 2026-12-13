<?php

/**
 * MCP request context.
 *
 * Marks the current request as one served by AgentMod's MCP server. The
 * transport permission callback sets it, so ability code can apply MCP-only
 * rules (such as drafts-only mode) without touching the admin chat.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since 1.4.0
 */

namespace AgentMod\Services\Mcp;

defined('ABSPATH') || exit;

final class McpContext
{
	/**
	 * Whether the current request is an AgentMod MCP request.
	 *
	 * @var bool
	 * @since 1.4.0
	 */
	private static bool $active = false;

	/**
	 * Marks the current request as an MCP request.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public static function enter(): void
	{
		self::$active = true;
	}

	/**
	 * Whether the current request is an AgentMod MCP request.
	 *
	 * @return bool
	 * @since 1.4.0
	 */
	public static function isActive(): bool
	{
		return self::$active;
	}
}
