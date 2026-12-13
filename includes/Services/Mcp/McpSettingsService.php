<?php

/**
 * MCP settings service.
 *
 * Reads and writes the MCP server settings (on/off and access mode). They are
 * kept in their own option, apart from the NCF settings page, because the MCP
 * page and the setup wizard change them directly.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since 1.4.0
 */

namespace AgentMod\Services\Mcp;

use AgentMod\Common\Constants;

defined('ABSPATH') || exit;

final class McpSettingsService
{
	/**
	 * Option key.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	public const OPTION = 'agent_mod_mcp';

	/**
	 * Read-only: only abilities annotated read-only are exposed.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	public const MODE_READONLY = 'readonly';

	/**
	 * Drafts only: read-only abilities plus content writes that are kept as
	 * drafts. Nothing visible on the live site changes.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	public const MODE_DRAFTS = 'drafts';

	/**
	 * Full access: every exposable ability.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	public const MODE_FULL = 'full';

	/**
	 * Valid access modes.
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	public const MODES = [self::MODE_READONLY, self::MODE_DRAFTS, self::MODE_FULL];

	/**
	 * Returns the saved settings merged with the defaults.
	 *
	 * @return array{enabled: bool, access_mode: string, extra_abilities: string[]}
	 * @since 1.4.0
	 */
	public function get(): array
	{
		$saved = get_option(self::OPTION, []);
		$saved = is_array($saved) ? $saved : [];

		$mode = isset($saved['access_mode']) ? (string) $saved['access_mode'] : Constants::MCP_ACCESS_MODE_DEFAULT;

		return [
			'enabled'     => ! empty($saved['enabled']),
			'access_mode' => in_array($mode, self::MODES, true) ? $mode : Constants::MCP_ACCESS_MODE_DEFAULT,
			'extra_abilities' => self::sanitizeNames($saved['extra_abilities'] ?? []),
		];
	}

	/**
	 * Whether the MCP server is turned on.
	 *
	 * @return bool
	 * @since 1.4.0
	 */
	public function isEnabled(): bool
	{
		return (bool) apply_filters('agent_mod_mcp_enabled', $this->get()['enabled']);
	}

	/**
	 * The current access mode.
	 *
	 * @return string One of the MODE_* constants.
	 * @since 1.4.0
	 */
	public function getAccessMode(): string
	{
		$mode = (string) apply_filters('agent_mod_mcp_access_mode', $this->get()['access_mode']);

		return in_array($mode, self::MODES, true) ? $mode : Constants::MCP_ACCESS_MODE_DEFAULT;
	}

	/**
	 * Saves the given settings. Unknown keys are ignored; missing keys keep
	 * their current value.
	 *
	 * @param array<string, mixed> $data Raw input (enabled, access_mode, extra_abilities).
	 *
	 * @return array{enabled: bool, access_mode: string, extra_abilities: string[]} The saved settings.
	 * @since 1.4.0
	 */
	public function update(array $data): array
	{
		$settings = $this->get();

		if (array_key_exists('enabled', $data)) {
			$settings['enabled'] = rest_sanitize_boolean($data['enabled']);
		}

		if (isset($data['access_mode'])) {
			$mode = sanitize_key((string) $data['access_mode']);
			if (in_array($mode, self::MODES, true)) {
				$settings['access_mode'] = $mode;
			}
		}

		if (array_key_exists('extra_abilities', $data)) {
			$settings['extra_abilities'] = self::sanitizeNames($data['extra_abilities']);
		}

		update_option(self::OPTION, $settings, false);

		return $settings;
	}
	/**
	 * Abilities of other plugins the site administrator chose to expose.
	 *
	 * @return string[] Ability names.
	 * @since 1.4.0
	 */
	public function getExtraAbilities(): array
	{
		return $this->get()['extra_abilities'];
	}

	/**
	 * Sanitizes a list of ability names.
	 *
	 * @param mixed $names Raw list.
	 *
	 * @return string[]
	 * @since 1.4.0
	 */
	private static function sanitizeNames($names): array
	{
		$names = array_map(static function ($name): string {
			return (string) preg_replace('/[^a-z0-9\/_-]/', '', strtolower((string) $name));
		}, (array) $names);

		return array_values(array_unique(array_filter($names, static function (string $name): bool {
			return false !== strpos($name, '/');
		})));
	}
}
