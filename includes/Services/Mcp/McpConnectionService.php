<?php

/**
 * MCP connection service.
 *
 * Creates, lists and revokes the Application Passwords MCP clients use to
 * sign in to AgentMod's MCP server. AgentMod names them with a fixed prefix,
 * so it only ever lists or revokes its own.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since 1.4.0
 */

namespace AgentMod\Services\Mcp;

use WP_Application_Passwords;
use WP_Error;

defined('ABSPATH') || exit;

final class McpConnectionService
{
	/**
	 * Name prefix of the Application Passwords AgentMod creates.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	public const PASSWORD_NAME_PREFIX = 'AgentMod MCP';

	/**
	 * Whether the given user can use Application Passwords on this site.
	 *
	 * @param int $userId User ID.
	 *
	 * @return true|WP_Error
	 * @since 1.4.0
	 */
	public function availability(int $userId)
	{
		if (! function_exists('wp_is_application_passwords_available') || ! wp_is_application_passwords_available()) {
			return new WP_Error(
				'agent_mod_app_passwords_unavailable',
				__('Application Passwords are not available on this site. WordPress turns them off on sites served over plain HTTP outside a local environment; serve the site over HTTPS, or check whether a security plugin disabled them.', 'agent-mod')
			);
		}

		$user = get_userdata($userId);

		if (! $user || ! wp_is_application_passwords_available_for_user($user)) {
			return new WP_Error(
				'agent_mod_app_passwords_unavailable_for_user',
				__('Application Passwords are turned off for your account.', 'agent-mod')
			);
		}

		return true;
	}

	/**
	 * Creates an Application Password for the given user.
	 *
	 * @param int $userId User ID.
	 *
	 * @return array{username: string, password: string, token: string, uuid: string}|WP_Error
	 *         The plain password is returned only here; WordPress stores a hash.
	 * @since 1.4.0
	 */
	public function createPassword(int $userId)
	{
		$available = $this->availability($userId);

		if (is_wp_error($available)) {
			return $available;
		}

		$user    = get_userdata($userId);
		$created = WP_Application_Passwords::create_new_application_password($userId, [
			'name' => sprintf('%s (%s)', self::PASSWORD_NAME_PREFIX, wp_date('Y-m-d H:i')),
		]);

		if (is_wp_error($created)) {
			return $created;
		}

		[$password, $item] = $created;

		return [
			'username' => $user->user_login,
			'password' => $password,
			'token'    => base64_encode($user->user_login . ':' . $password), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic credentials, not obfuscation.
			'uuid'     => (string) $item['uuid'],
		];
	}

	/**
	 * The user's AgentMod Application Passwords, newest first.
	 *
	 * @param int $userId User ID.
	 *
	 * @return array<int, array{uuid: string, name: string, created: int, last_used: int|null}>
	 * @since 1.4.0
	 */
	public function listPasswords(int $userId): array
	{
		$passwords = [];

		foreach (WP_Application_Passwords::get_user_application_passwords($userId) as $item) {
			if (0 !== strpos((string) $item['name'], self::PASSWORD_NAME_PREFIX)) {
				continue;
			}

			$passwords[] = [
				'uuid'      => (string) $item['uuid'],
				'name'      => (string) $item['name'],
				'created'   => (int) $item['created'],
				'last_used' => ! empty($item['last_used']) ? (int) $item['last_used'] : null,
			];
		}

		usort($passwords, static function (array $a, array $b): int {
			return $b['created'] <=> $a['created'];
		});

		return $passwords;
	}

	/**
	 * Revokes one of the user's AgentMod Application Passwords.
	 *
	 * @param int    $userId User ID.
	 * @param string $uuid   Password UUID.
	 *
	 * @return true|WP_Error
	 * @since 1.4.0
	 */
	public function revokePassword(int $userId, string $uuid)
	{
		$item = WP_Application_Passwords::get_user_application_password($userId, $uuid);

		if (! $item || 0 !== strpos((string) $item['name'], self::PASSWORD_NAME_PREFIX)) {
			return new WP_Error('agent_mod_app_password_not_found', __('That connection password was not found.', 'agent-mod'), ['status' => 404]);
		}

		return WP_Application_Passwords::delete_application_password($userId, $uuid);
	}
}
