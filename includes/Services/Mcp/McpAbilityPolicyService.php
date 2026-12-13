<?php

/**
 * MCP ability policy.
 *
 * Decides which abilities AgentMod's MCP server exposes in each access mode,
 * adds the MCP tool hints (destructive, open world) that some abilities do not
 * declare themselves, and enforces drafts-only mode on the content-writing
 * abilities it allows.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since 1.4.0
 */

namespace AgentMod\Services\Mcp;

use AgentMod\Common\Constants;
use AgentMod\Services\AI\AbilityResolver;
use WP_Ability;

defined('ABSPATH') || exit;

final class McpAbilityPolicyService
{
	/**
	 * Write abilities allowed in drafts-only mode, with the checks
	 * guardDraftsMode() runs on each: "status" refuses a post_status other than
	 * draft/pending, "post" refuses a post_id that is not a draft, "revision"
	 * refuses a revision of a post that is not a draft. Abilities with no check
	 * never change the live site (duplicate-post always creates a draft).
	 * The name list is filterable via `agent_mod_mcp_drafts_abilities`.
	 *
	 * @var array<string, string[]>
	 * @since 1.4.0
	 */
	private const DRAFTS_ABILITIES = [
		'agent-mod/create-post'        => ['status'],
		'agent-mod/update-post'        => ['status', 'post'],
		'agent-mod/duplicate-post'     => [],
		'agent-mod/upload-media'       => ['post'],
		'agent-mod/set-featured-image' => ['post'],
		'agent-mod/insert-blocks'      => ['post'],
		'agent-mod/replace-block'      => ['post'],
		'agent-mod/move-block'         => ['post'],
		'agent-mod/delete-block'       => ['post'],
		'agent-mod/restore-revision'   => ['revision'],
	];

	/**
	 * Abilities that can remove or overwrite data but do not declare the
	 * destructive annotation. MCP clients ask the user before calling a tool
	 * with destructiveHint.
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	private const DESTRUCTIVE_ABILITIES = [
		'agent-mod/bulk-replace-content',
		'agent-mod/manage-plugin',
		'agent-mod/manage-theme',
		'agent-mod/manage-user',
		'agent-mod/update-option',
		'agent-mod/update-setting',
		'agent-mod/update-global-styles',
		'agent-mod/upload-plugin',
		'agent-mod/upload-theme',
	];

	/**
	 * Abilities that reach services outside the site (WordPress.org).
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	private const OPEN_WORLD_ABILITIES = [
		'agent-mod/search-plugin-directory',
		'agent-mod/search-theme-directory',
		'agent-mod/install-plugin',
		'agent-mod/install-theme',
	];

	/**
	 * Post statuses drafts-only mode accepts.
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	private const DRAFT_STATUSES = ['draft', 'pending'];

	/**
	 * MCP settings.
	 *
	 * @var McpSettingsService
	 * @since 1.4.0
	 */
	private McpSettingsService $settings;

	/**
	 * Constructor. Binds the ability registration filter.
	 *
	 * @param McpSettingsService $settings MCP settings.
	 *
	 * @since 1.4.0
	 */
	public function __construct(McpSettingsService $settings)
	{
		$this->settings = $settings;

		add_filter('wp_register_ability_args', [$this, 'filterAbilityArgs'], 20, 2);
	}

	/**
	 * Names of the abilities exposed in the given access mode.
	 *
	 * @param string $mode Access mode; '' uses the saved one.
	 *
	 * @return string[]
	 * @since 1.4.0
	 */
	public function toolNames(string $mode = ''): array
	{
		$mode  = '' !== $mode ? $mode : $this->settings->getAccessMode();
		$names = [];

		foreach ($this->exposableAbilities() as $ability) {
			if ($this->allowedInMode($ability, $mode)) {
				$names[] = $ability->get_name();
			}
		}

		/**
		 * Filters the abilities AgentMod's MCP server exposes as tools.
		 *
		 * @since 1.4.0
		 *
		 * @param string[] $names Ability names.
		 * @param string   $mode  Access mode: readonly, drafts or full.
		 */
		$names = apply_filters('agent_mod_mcp_abilities', $names, $mode);

		return array_values(array_unique(array_filter(array_map('strval', (array) $names))));
	}

	/**
	 * Every exposable ability with whether the given mode exposes it, for the
	 * MCP settings page.
	 *
	 * @param string $mode Access mode; '' uses the saved one.
	 *
	 * @return array<int, array{name: string, label: string, category: string, readonly: bool, destructive: bool, exposed: bool}>
	 * @since 1.4.0
	 */
	public function describeTools(string $mode = ''): array
	{
		$exposed = array_flip($this->toolNames($mode));
		$tools   = [];

		foreach ($this->exposableAbilities() as $ability) {
			$annotations = $ability->get_meta_item('annotations', []);
			$annotations = is_array($annotations) ? $annotations : [];

			$tools[] = [
				'name'        => $ability->get_name(),
				'label'       => $ability->get_label(),
				'category'    => $ability->get_category(),
				'readonly'    => AbilityResolver::isReadonly($ability),
				'destructive' => true === ($annotations['destructive'] ?? null),
				'exposed'     => isset($exposed[$ability->get_name()]),
			];
		}

		return $tools;
	}

	/**
	 * Abilities that may be exposed at all: those in AgentMod's categories
	 * except system abilities, plus the other plugins' abilities the
	 * administrator selected; never abilities whose action policy forbids them.
	 *
	 * @return WP_Ability[]
	 * @since 1.4.0
	 */
	private function exposableAbilities(): array
	{
		if (! function_exists('wp_get_abilities')) {
			return [];
		}

		$categories = $this->ownCategories();
		$extra      = array_flip($this->settings->getExtraAbilities());
		$disabled   = array_flip($this->settings->getDisabledIntegrations());

		return array_values(array_filter(wp_get_abilities(), static function ($ability) use ($categories, $extra, $disabled): bool {
			if (! $ability instanceof WP_Ability || AbilityResolver::ACTION_POLICY_FORBIDDEN === AbilityResolver::actionPolicy($ability)) {
				return false;
			}

			// A known plugin's tools (its own abilities and AgentMod's for it)
			// come as a group, on unless the administrator turned it off.
			$integration = McpIntegrationRegistry::of($ability->get_name());

			if ('' !== $integration) {
				return ! isset($disabled[$integration]) && AbilityResolver::isSelectable($ability);
			}

			if (in_array($ability->get_category(), $categories, true)) {
				return ! AbilityResolver::isSystemAbility($ability);
			}

			return isset($extra[$ability->get_name()]) && AbilityResolver::isSelectable($ability);
		}));
	}

	/**
	 * Abilities of other plugins that the administrator may choose to expose,
	 * for the MCP settings page: every selectable ability outside AgentMod's
	 * own categories.
	 *
	 * @return array<int, array{name: string, label: string, description: string, category: string, readonly: bool, selected: bool}>
	 * @since 1.4.0
	 */
	public function describeExtraCandidates(): array
	{
		if (! function_exists('wp_get_abilities')) {
			return [];
		}

		$categories = $this->ownCategories();
		$selected   = array_flip($this->settings->getExtraAbilities());
		$items      = [];

		foreach (wp_get_abilities() as $ability) {
			if (
				! $ability instanceof WP_Ability
				|| in_array($ability->get_category(), $categories, true)
				|| ! AbilityResolver::isSelectable($ability)
				|| AbilityResolver::ACTION_POLICY_FORBIDDEN === AbilityResolver::actionPolicy($ability)
				|| '' !== McpIntegrationRegistry::of($ability->get_name())
			) {
				continue;
			}

			$items[] = [
				'name'        => $ability->get_name(),
				'label'       => $ability->get_label(),
				'description' => $ability->get_description(),
				'category'    => $ability->get_category(),
				'readonly'    => AbilityResolver::isReadonly($ability),
				'selected'    => isset($selected[$ability->get_name()]),
			];
		}

		usort($items, static function (array $a, array $b): int {
			return strcmp($a['name'], $b['name']);
		});

		return $items;
	}

	/**
	 * The tools the MCP server lists: every exposed tool, or in tool search
	 * mode only the search and run tools (the run tool for writes is left out
	 * in read-only mode).
	 *
	 * @return string[]
	 * @since 1.4.1
	 */
	public function serverToolNames(): array
	{
		if (McpSettingsService::TOOLS_SEARCH !== $this->settings->getToolMode()) {
			return $this->toolNames();
		}

		$names = [McpToolSearchService::SEARCH, McpToolSearchService::RUN_READ];

		if (McpSettingsService::MODE_READONLY !== $this->settings->getAccessMode()) {
			$names[] = McpToolSearchService::RUN_WRITE;
		}

		return $names;
	}

	/**
	 * Plugin integrations whose plugin is active, for the MCP settings page:
	 * whether each is on and how many of its tools the current mode exposes.
	 *
	 * @return array<int, array{id: string, label: string, enabled: bool, tools: int, total: int}>
	 * @since 1.4.1
	 */
	public function describeIntegrations(): array
	{
		if (! function_exists('wp_get_abilities')) {
			return [];
		}

		$mode     = $this->settings->getAccessMode();
		$disabled = $this->settings->getDisabledIntegrations();
		$counts   = [];

		foreach (wp_get_abilities() as $ability) {
			if (! $ability instanceof WP_Ability || ! AbilityResolver::isSelectable($ability) || AbilityResolver::ACTION_POLICY_FORBIDDEN === AbilityResolver::actionPolicy($ability)) {
				continue;
			}

			$id = McpIntegrationRegistry::of($ability->get_name());

			if ('' === $id) {
				continue;
			}

			$counts[$id]['total'] = ($counts[$id]['total'] ?? 0) + 1;
			$counts[$id]['tools'] = ($counts[$id]['tools'] ?? 0) + ($this->allowedInMode($ability, $mode) ? 1 : 0);
		}

		$items = [];

		foreach (McpIntegrationRegistry::all() as $id => $integration) {
			if (! McpIntegrationRegistry::isActive((string) $id)) {
				continue;
			}

			$items[] = [
				'id'      => (string) $id,
				'label'   => (string) $integration['label'],
				'enabled' => ! in_array((string) $id, $disabled, true),
				'tools'   => (int) ($counts[$id]['tools'] ?? 0),
				'total'   => (int) ($counts[$id]['total'] ?? 0),
			];
		}

		return $items;
	}

	/**
	 * AgentMod's own exposed ability categories.
	 *
	 * @return string[]
	 * @since 1.4.0
	 */
	private function ownCategories(): array
	{
		/**
		 * Filters the ability categories AgentMod's MCP server exposes.
		 *
		 * @since 1.4.0
		 *
		 * @param string[] $categories Ability category slugs.
		 */
		return (array) apply_filters('agent_mod_mcp_categories', Constants::MCP_EXPOSED_CATEGORIES);
	}

	/**
	 * Whether an exposable ability is exposed in the given mode.
	 *
	 * @param WP_Ability $ability The ability.
	 * @param string     $mode    Access mode.
	 *
	 * @return bool
	 * @since 1.4.0
	 */
	private function allowedInMode(WP_Ability $ability, string $mode): bool
	{
		if (McpSettingsService::MODE_FULL === $mode) {
			return true;
		}

		if (AbilityResolver::isReadonly($ability)) {
			return true;
		}

		return McpSettingsService::MODE_DRAFTS === $mode
			&& in_array($ability->get_name(), $this->draftsAbilities(), true);
	}

	/**
	 * Write abilities allowed in drafts-only mode.
	 *
	 * @return string[]
	 * @since 1.4.0
	 */
	private function draftsAbilities(): array
	{
		/**
		 * Filters the write abilities exposed in drafts-only mode. Only add
		 * abilities whose writes do not change the live site.
		 *
		 * @since 1.4.0
		 *
		 * @param string[] $names Ability names.
		 */
		return (array) apply_filters('agent_mod_mcp_drafts_abilities', array_keys($this->draftsChecks()));
	}

	/**
	 * Drafts-mode writes with their checks: AgentMod's own and those of the
	 * plugin integrations.
	 *
	 * @return array<string, string[]>
	 * @since 1.4.1
	 */
	private function draftsChecks(): array
	{
		return self::DRAFTS_ABILITIES + McpIntegrationRegistry::draftsAbilities();
	}

	/**
	 * Adds missing MCP tool hints and wraps the drafts-mode abilities with the
	 * drafts-only guard.
	 *
	 * The guard only acts on AgentMod MCP requests (McpContext) in drafts-only
	 * mode; the admin chat and every other caller run the ability unchanged.
	 *
	 * @param array<string, mixed> $args Ability arguments.
	 * @param string               $name Ability name.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function filterAbilityArgs($args, $name)
	{
		if (! is_array($args) || ! is_string($name)) {
			return $args;
		}

		if (in_array($name, self::DESTRUCTIVE_ABILITIES, true)) {
			$args['meta']['annotations']['destructive'] = true;
		}

		if (in_array($name, self::OPEN_WORLD_ABILITIES, true)) {
			$args['meta']['annotations']['open_world'] = true;
		}

		if (! empty($this->draftsChecks()[$name]) && isset($args['execute_callback']) && is_callable($args['execute_callback'])) {
			$inner = $args['execute_callback'];

			$args['execute_callback'] = function ($input = null) use ($inner, $name) {
				$error = $this->guardDraftsMode($name, $input);

				if (null !== $error) {
					return ['success' => false, 'error' => $error];
				}

				return call_user_func($inner, $input);
			};
		}

		return $args;
	}

	/**
	 * Checks a drafts-mode write against drafts-only mode.
	 *
	 * @param string $name  Ability name.
	 * @param mixed  $input Ability input.
	 *
	 * @return string|null An error message when the call is refused, else null.
	 * @since 1.4.0
	 */
	private function guardDraftsMode(string $name, $input): ?string
	{
		if (! McpContext::isActive() || McpSettingsService::MODE_DRAFTS !== $this->settings->getAccessMode()) {
			return null;
		}

		$input  = is_array($input) ? $input : [];
		$checks = $this->draftsChecks()[$name] ?? [];

		if (in_array('status', $checks, true) && ! empty($input['post_status']) && ! in_array(sanitize_key((string) $input['post_status']), self::DRAFT_STATUSES, true)) {
			return __('AgentMod MCP is in drafts-only mode: content can only be saved as "draft" or "pending". A site administrator can change this under AgentMod > MCP Server.', 'agent-mod');
		}

		$postId = 0;

		foreach ($checks as $check) {
			// "post:<key>": the post ID is in <key> and must be given.
			if (0 === strpos($check, 'post:')) {
				$postId = absint($input[substr($check, 5)] ?? 0);

				if (! $postId) {
					return sprintf(
						/* translators: %s: input field name. */
						__('AgentMod MCP is in drafts-only mode: give the draft by its ID in "%s".', 'agent-mod'),
						substr($check, 5)
					);
				}
			}
		}

		if ($postId) {
			// Set by a "post:<key>" check.
		} elseif (in_array('post', $checks, true)) {
			$postId = absint($input['post_id'] ?? 0);
		} elseif (in_array('revision', $checks, true)) {
			$revision = get_post(absint($input['revision_id'] ?? 0));
			$postId   = $revision ? (int) $revision->post_parent : 0;
		}

		if ($postId) {
			$post = get_post($postId);

			if ($post && ! in_array($post->post_status, array_merge(self::DRAFT_STATUSES, ['auto-draft']), true)) {
				return __('AgentMod MCP is in drafts-only mode: published, scheduled and private content cannot be changed. Make a draft copy with duplicate-post and edit that, or ask a site administrator to change the mode under AgentMod > MCP Server.', 'agent-mod');
			}
		}

		return null;
	}
}
