<?php

/**
 * MCP integration registry.
 *
 * Known plugins whose tools AgentMod's MCP server offers as a group: the
 * plugin's own abilities (Yoast SEO, Rank Math, WooCommerce, ACF… register
 * them with the Abilities API) plus AgentMod's tools for it. Each group is
 * exposed automatically while the plugin is active and can be turned off on
 * the MCP Server page. A group's tools follow the access mode like every
 * other tool; the drafts map lists the writes that are safe on drafts.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since x.x.x
 */

namespace AgentMod\Services\Mcp;

defined('ABSPATH') || exit;

final class McpIntegrationRegistry
{
	/**
	 * Returns the integrations.
	 *
	 * Keys of each entry:
	 *  - label:    Plugin name.
	 *  - detect:   Callable that tells whether the plugin is active.
	 *  - prefixes: Ability name prefixes of its tools. A prefix without "/"
	 *              also matches longer namespaces ("aioseo" matches
	 *              "aioseo/…" and "aioseo-posts/…").
	 *  - drafts:   Write abilities allowed in drafts-only mode, with their
	 *              checks (see McpAbilityPolicyService::DRAFTS_ABILITIES;
	 *              "post:<key>" checks the post ID in <key> and refuses the
	 *              call when it is missing).
	 *
	 * @return array<string, array{label: string, detect: callable, prefixes: string[], drafts: array<string, string[]>}>
	 * @since x.x.x
	 */
	public static function all(): array
	{
		$integrations = [
			// Native Custom Fields is our own plugin; listed first. Detected by
			// the standalone plugin, not the copy AgentMod bundles (the bundled
			// library registers no abilities).
			'native-custom-fields' => [
				'label'    => 'Native Custom Fields',
				'detect'   => static function (): bool {
					if (! function_exists('is_plugin_active')) {
						require_once ABSPATH . 'wp-admin/includes/plugin.php';
					}

					return is_plugin_active('native-custom-fields/native-custom-fields.php');
				},
				'prefixes' => ['native-custom-fields/'],
				'drafts'   => [],
			],
			'woocommerce' => [
				'label'    => 'WooCommerce',
				'detect'   => static function (): bool {
					return class_exists('WooCommerce');
				},
				'prefixes' => ['woocommerce/', 'agent-mod/wc-'],
				'drafts'   => [],
			],
			'yoast-seo'   => [
				'label'    => 'Yoast SEO',
				'detect'   => static function (): bool {
					return defined('WPSEO_VERSION');
				},
				'prefixes' => ['yoast-seo/'],
				'drafts'   => ['yoast-seo/update-post-seo-data' => ['post:post_id']],
			],
			'rank-math'   => [
				'label'    => 'Rank Math SEO',
				'detect'   => static function (): bool {
					return class_exists('RankMath') || defined('RANK_MATH_VERSION');
				},
				'prefixes' => ['rank-math'],
				'drafts'   => [],
			],
			'aioseo'      => [
				'label'    => 'All in One SEO',
				'detect'   => static function (): bool {
					return defined('AIOSEO_VERSION') || function_exists('aioseo');
				},
				'prefixes' => ['aioseo'],
				'drafts'   => [],
			],
			'seopress'    => [
				'label'    => 'SEOPress',
				'detect'   => static function (): bool {
					return defined('SEOPRESS_VERSION');
				},
				'prefixes' => ['seopress'],
				'drafts'   => [],
			],
			'acf'         => [
				'label'    => 'Advanced Custom Fields',
				'detect'   => static function (): bool {
					return class_exists('ACF');
				},
				'prefixes' => ['acf/', 'agent-mod/get-acf-fields', 'agent-mod/update-acf-fields'],
				'drafts'   => [],
			],
			'elementor'   => [
				'label'    => 'Elementor',
				'detect'   => static function (): bool {
					return defined('ELEMENTOR_VERSION');
				},
				'prefixes' => ['elementor'],
				'drafts'   => [],
			],
			'fluentform'  => [
				'label'    => 'Fluent Forms',
				'detect'   => static function (): bool {
					return defined('FLUENTFORM') || defined('FLUENTFORM_VERSION');
				},
				'prefixes' => ['fluentform', 'fluent-forms'],
				'drafts'   => [],
			],
			'wpforms'     => [
				'label'    => 'WPForms',
				'detect'   => static function (): bool {
					return function_exists('wpforms');
				},
				'prefixes' => ['wpforms'],
				'drafts'   => [],
			],
			'cf7'         => [
				'label'    => 'Contact Form 7',
				'detect'   => static function (): bool {
					return defined('WPCF7_VERSION');
				},
				'prefixes' => [
					'agent-mod/list-contact-forms',
					'agent-mod/get-contact-form',
					'agent-mod/create-contact-form',
					'agent-mod/update-contact-form',
					'agent-mod/delete-contact-form',
					'agent-mod/list-form-messages',
				],
				'drafts'   => [],
			],
			'redirection' => [
				'label'    => 'Redirection',
				'detect'   => static function (): bool {
					return defined('REDIRECTION_VERSION');
				},
				'prefixes' => [
					'agent-mod/list-redirects',
					'agent-mod/create-redirect',
					'agent-mod/update-redirect',
					'agent-mod/delete-redirects',
					'agent-mod/list-404-errors',
				],
				'drafts'   => [],
			],
		];

		/**
		 * Filters the plugin integrations of AgentMod's MCP server. Add an
		 * entry to group a plugin's abilities on the MCP Server page.
		 *
		 * @since x.x.x
		 *
		 * @param array<string, array<string, mixed>> $integrations See McpIntegrationRegistry::all().
		 */
		$integrations = (array) apply_filters('agent_mod_mcp_integrations', $integrations);

		return array_filter($integrations, static function ($integration): bool {
			return is_array($integration)
				&& ! empty($integration['prefixes'])
				&& isset($integration['detect'])
				&& is_callable($integration['detect']);
		});
	}

	/**
	 * The integration an ability belongs to.
	 *
	 * @param string $name Ability name.
	 *
	 * @return string Integration ID, or '' when it belongs to none.
	 * @since x.x.x
	 */
	public static function of(string $name): string
	{
		foreach (self::all() as $id => $integration) {
			foreach ((array) $integration['prefixes'] as $prefix) {
				if (self::matches($name, (string) $prefix)) {
					return (string) $id;
				}
			}
		}

		return '';
	}

	/**
	 * Whether an integration's plugin is active.
	 *
	 * @param string $id Integration ID.
	 *
	 * @return bool
	 * @since x.x.x
	 */
	public static function isActive(string $id): bool
	{
		$integration = self::all()[$id] ?? null;

		return $integration && (bool) call_user_func($integration['detect']);
	}

	/**
	 * Drafts-mode writes of all integrations, with their checks.
	 *
	 * @return array<string, string[]>
	 * @since x.x.x
	 */
	public static function draftsAbilities(): array
	{
		$map = [];

		foreach (self::all() as $integration) {
			foreach ((array) ($integration['drafts'] ?? []) as $name => $checks) {
				$map[(string) $name] = array_values(array_map('strval', (array) $checks));
			}
		}

		return $map;
	}

	/**
	 * Whether an ability name matches an integration prefix.
	 *
	 * @param string $name   Ability name.
	 * @param string $prefix Prefix.
	 *
	 * @return bool
	 * @since x.x.x
	 */
	private static function matches(string $name, string $prefix): bool
	{
		if ('' === $prefix || 0 !== strpos($name, $prefix)) {
			return false;
		}

		// A bare namespace ("aioseo") must not match a different plugin that
		// only starts with the same letters ("aioseoplus/…").
		if (false === strpos($prefix, '/')) {
			$rest = substr($name, strlen($prefix));

			return '' !== $rest && ('/' === $rest[0] || '-' === $rest[0]);
		}

		return true;
	}
}
