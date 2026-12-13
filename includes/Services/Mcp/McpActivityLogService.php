<?php

/**
 * MCP activity log storage.
 *
 * Keeps the most recent MCP tool calls (newest first) in a non-autoloaded
 * option. It has no dependency on the MCP Adapter, so the settings page can
 * read it whether or not the adapter is loaded.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since 1.4.0
 */

namespace AgentMod\Services\Mcp;

use AgentMod\Common\Constants;

defined('ABSPATH') || exit;

final class McpActivityLogService
{
	/**
	 * Option key.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	public const OPTION = 'agent_mod_mcp_log';

	/**
	 * Longest error message kept per entry (characters).
	 *
	 * @var int
	 * @since 1.4.0
	 */
	private const MAX_ERROR_LENGTH = 300;

	/**
	 * Adds one tool call to the log.
	 *
	 * @param string     $tool        Ability name, or the MCP tool name.
	 * @param string     $status      'success' or 'error'.
	 * @param string     $error       Error message, '' on success.
	 * @param float|null $durationMs  Call duration in milliseconds.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function append(string $tool, string $status, string $error = '', ?float $durationMs = null): void
	{
		$entries = $this->all();

		array_unshift($entries, [
			'time'        => time(),
			'user_id'     => get_current_user_id(),
			'tool'        => sanitize_text_field($tool),
			'status'      => 'error' === $status ? 'error' : 'success',
			'error'       => mb_substr(sanitize_text_field($error), 0, self::MAX_ERROR_LENGTH),
			'duration_ms' => null !== $durationMs ? (int) round($durationMs) : null,
		]);

		$entries = array_slice($entries, 0, Constants::MCP_LOG_MAX_ENTRIES);

		if (false === get_option(self::OPTION, false)) {
			add_option(self::OPTION, $entries, '', false);
			return;
		}

		update_option(self::OPTION, $entries, false);
	}

	/**
	 * Every logged entry, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 * @since 1.4.0
	 */
	public function all(): array
	{
		$entries = get_option(self::OPTION, []);

		return is_array($entries) ? array_values($entries) : [];
	}

	/**
	 * Logged entries with the user's display name, for the settings page.
	 *
	 * @return array<int, array<string, mixed>>
	 * @since 1.4.0
	 */
	public function describe(): array
	{
		return array_map(static function (array $entry): array {
			$user          = ! empty($entry['user_id']) ? get_userdata((int) $entry['user_id']) : false;
			$entry['user'] = $user ? $user->display_name : '';

			return $entry;
		}, $this->all());
	}

	/**
	 * Empties the log.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function clear(): void
	{
		delete_option(self::OPTION);
	}
}
