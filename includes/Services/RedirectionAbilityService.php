<?php

/**
 * Redirection plugin ability service.
 *
 * Lists, creates, updates and deletes the redirects of the Redirection plugin
 * and reads its 404 log. Every call goes through Redirection's own REST API
 * (redirection/v1) internally, so its validation, capability checks and
 * cache flushing apply. Registered only while Redirection is active.
 *
 * @package AgentMod
 * @subpackage Services
 * @since x.x.x
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use AgentMod\Common\Constants;

defined('ABSPATH') || exit;

class RedirectionAbilityService
{
	/**
	 * Redirection REST namespace.
	 *
	 * @var string
	 * @since x.x.x
	 */
	private const API = '/redirection/v1';

	/**
	 * Allowed HTTP codes for a redirect.
	 *
	 * @var int[]
	 * @since x.x.x
	 */
	private const CODES = [301, 302, 303, 304, 307, 308, 404, 410];

	/**
	 * Constructor. Binds the abilities API hook.
	 *
	 * @since x.x.x
	 */
	public function __construct()
	{
		add_action('wp_abilities_api_init', [$this, 'registerAbilities']);
	}

	/**
	 * Whether the Redirection plugin is active.
	 *
	 * @return bool
	 * @since x.x.x
	 */
	public static function isAvailable(): bool
	{
		return class_exists('Red_Item') && defined('REDIRECTION_VERSION');
	}

	/**
	 * Registers the Redirection abilities.
	 *
	 * @return void
	 * @since x.x.x
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability') || ! self::isAvailable()) {
			return;
		}

		$category   = Constants::INTEGRATIONS_ABILITY_CATEGORY;
		$permission = static function ($input = null): bool {
			return current_user_can(apply_filters('redirection_role', 'manage_options'));
		};
		$page       = ['type' => 'integer', 'default' => 1, 'description' => __('Page number, 1 or higher.', 'agent-mod')];
		$fields     = [
			'source'   => ['type' => 'string', 'description' => __('Source URL path, e.g. /old-page/. With regex true, a regular expression.', 'agent-mod')],
			'target'   => ['type' => 'string', 'description' => __('Target URL or path, e.g. /new-page/ or https://example.com/. Not used for 404 and 410 codes.', 'agent-mod')],
			'code'     => ['type' => 'integer', 'enum' => self::CODES, 'description' => __('HTTP code: 301 permanent (default), 302 or 307 temporary, 308 permanent, 410 gone, 404 not found.', 'agent-mod')],
			'title'    => ['type' => 'string', 'description' => __('Optional title or note.', 'agent-mod')],
			'regex'    => ['type' => 'boolean', 'description' => __('Whether the source is a regular expression. Default false.', 'agent-mod')],
			'group_id' => ['type' => 'integer', 'description' => __('Redirection group ID from list-redirects. Default: the first group.', 'agent-mod')],
		];

		wp_register_ability('agent-mod/list-redirects', [
			'label'               => __('List Redirects', 'agent-mod'),
			'description'         => __('Lists the URL redirects of the Redirection plugin with source, target, HTTP code, hit count and last access, plus the redirect groups. Can search by source or target URL.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeList'],
			'permission_callback' => $permission,
			'input_schema'        => ['type' => 'object', 'properties' => [
				'search' => ['type' => 'string', 'description' => __('Optional. Text the source URL contains.', 'agent-mod')],
				'target' => ['type' => 'string', 'description' => __('Optional. Text the target URL contains.', 'agent-mod')],
				'page'   => $page,
			]],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/create-redirect', [
			'label'               => __('Create Redirect', 'agent-mod'),
			'description'         => __('Adds a URL redirect with the Redirection plugin, e.g. from an old or deleted page to its new address (301), so visitors and search engines are sent to the right page.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeCreate'],
			'permission_callback' => $permission,
			'input_schema'        => ['type' => 'object', 'required' => ['source'], 'properties' => $fields],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/update-redirect', [
			'label'               => __('Update Redirect', 'agent-mod'),
			'description'         => __('Changes a redirect of the Redirection plugin: source, target, HTTP code, title, group, or turns it on or off.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeUpdate'],
			'permission_callback' => $permission,
			'input_schema'        => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer', 'description' => __('Redirect ID from list-redirects.', 'agent-mod')]] + $fields + [
				'enabled' => ['type' => 'boolean', 'description' => __('false turns the redirect off without deleting it.', 'agent-mod')],
			]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/delete-redirects', [
			'label'               => __('Delete Redirects', 'agent-mod'),
			'description'         => __('Permanently deletes redirects of the Redirection plugin.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeDelete'],
			'permission_callback' => $permission,
			'input_schema'        => ['type' => 'object', 'required' => ['ids'], 'properties' => [
				'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => __('Redirect IDs from list-redirects.', 'agent-mod')],
			]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/list-404-errors', [
			'label'               => __('List 404 Errors', 'agent-mod'),
			'description'         => __('Lists the "page not found" (404) errors visitors hit, from the Redirection plugin\'s 404 log, grouped by URL with a count by default, so broken links can be fixed with create-redirect.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'execute404'],
			'permission_callback' => $permission,
			'input_schema'        => ['type' => 'object', 'properties' => [
				'search'      => ['type' => 'string', 'description' => __('Optional. Text the URL contains.', 'agent-mod')],
				'group_by_url' => ['type' => 'boolean', 'default' => true, 'description' => __('true (default): one row per URL with its hit count, most hits first. false: every logged request.', 'agent-mod')],
				'page'        => $page,
			]],
			'meta'                => AbilityHelper::readMeta(),
		]);
	}

	/**
	 * Lists redirects and groups.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeList($input = null): array
	{
		$input  = AbilityHelper::toArray($input);
		$filter = [];

		if (! empty($input['search'])) {
			$filter['url'] = sanitize_text_field((string) $input['search']);
		}

		if (! empty($input['target'])) {
			$filter['target'] = sanitize_text_field((string) $input['target']);
		}

		$data = AbilityHelper::rest('GET', self::API . '/redirect', array_filter([
			'filterBy' => $filter ?: null,
			'per_page' => 50,
			'page'     => max(0, absint($input['page'] ?? 1) - 1),
		]));

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		return [
			'success'   => true,
			'redirects' => array_map([$this, 'summarize'], (array) ($data['items'] ?? [])),
			'total'     => (int) ($data['total'] ?? 0),
			'groups'    => $this->groups(),
		];
	}

	/**
	 * Creates a redirect.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeCreate($input = null): array
	{
		$input  = AbilityHelper::toArray($input);
		$params = $this->params($input, true);

		if (is_string($params)) {
			return AbilityHelper::fail($params);
		}

		$data = AbilityHelper::rest('POST', self::API . '/redirect', $params);

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		// The route answers with the redirect list; the new one is the newest
		// with that source.
		foreach ((array) ($data['items'] ?? []) as $item) {
			if (($item['url'] ?? '') === $params['url']) {
				return ['success' => true, 'redirect' => $this->summarize($item), 'message' => __('Redirect created.', 'agent-mod')];
			}
		}

		return ['success' => true, 'message' => __('Redirect created.', 'agent-mod')];
	}

	/**
	 * Updates a redirect.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeUpdate($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$id    = absint($input['id'] ?? 0);
		$item  = $id && class_exists('Red_Item') ? \Red_Item::get_by_id($id) : false;

		if (! $item) {
			return AbilityHelper::fail(__('Redirect not found. Use list-redirects to find its ID.', 'agent-mod'));
		}

		// Redirection's update replaces every field, so start from the current values.
		$current = $item->to_json();
		$merged  = [
			'source'   => $input['source'] ?? $current['url'],
			'target'   => $input['target'] ?? (is_array($current['action_data'] ?? null) ? ($current['action_data']['url'] ?? '') : ''),
			'code'     => $input['code'] ?? $current['action_code'],
			'title'    => $input['title'] ?? $current['title'],
			'regex'    => $input['regex'] ?? $current['regex'],
			'group_id' => $input['group_id'] ?? $current['group_id'],
		];

		if ('url' !== ($current['match_type'] ?? 'url') || ! in_array($current['action_type'] ?? 'url', ['url', 'error'], true)) {
			return AbilityHelper::fail(__('This redirect uses advanced matching (login status, referrer, cookie and similar). Change it in Tools > Redirection.', 'agent-mod'));
		}

		$params = $this->params($merged, false);

		if (is_string($params)) {
			return AbilityHelper::fail($params);
		}

		$data = AbilityHelper::rest('POST', self::API . '/redirect/' . $id, $params);

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		// Redirection turns redirects on and off through its bulk route only.
		if (array_key_exists('enabled', $input) && rest_sanitize_boolean($input['enabled']) !== (bool) ($current['enabled'] ?? true)) {
			$action = rest_sanitize_boolean($input['enabled']) ? 'enable' : 'disable';
			$toggle = AbilityHelper::rest('POST', self::API . '/bulk/redirect/' . $action, ['items' => [$id]]);

			if (is_wp_error($toggle)) {
				return AbilityHelper::fail($toggle);
			}

			$data = ['item' => \Red_Item::get_by_id($id)->to_json()];
		}

		return ['success' => true, 'redirect' => $this->summarize((array) ($data['item'] ?? [])), 'message' => __('Redirect updated.', 'agent-mod')];
	}

	/**
	 * Deletes redirects.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeDelete($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$ids   = array_values(array_filter(array_map('absint', (array) ($input['ids'] ?? []))));

		if (! $ids) {
			return AbilityHelper::fail(__('Give at least one redirect ID.', 'agent-mod'));
		}

		foreach ($ids as $id) {
			if (! \Red_Item::get_by_id($id)) {
				return AbilityHelper::fail(sprintf(
					/* translators: %d: redirect ID. */
					__('Redirect %d not found. Nothing was deleted.', 'agent-mod'),
					$id
				));
			}
		}

		$data = AbilityHelper::rest('POST', self::API . '/bulk/redirect/delete', ['items' => $ids]);

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		return [
			'success' => true,
			'deleted' => $ids,
			'message' => sprintf(
				/* translators: %d: number of redirects. */
				_n('Deleted %d redirect.', 'Deleted %d redirects.', count($ids), 'agent-mod'),
				count($ids)
			),
		];
	}

	/**
	 * Lists the 404 log.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function execute404($input = null): array
	{
		$input   = AbilityHelper::toArray($input);
		$grouped = ! array_key_exists('group_by_url', $input) || ! empty($input['group_by_url']);
		$params  = [
			'per_page' => 50,
			'page'     => max(0, absint($input['page'] ?? 1) - 1),
		];

		if ($grouped) {
			$params['groupBy']   = 'url';
			$params['orderby']   = 'count';
			$params['direction'] = 'desc';
		}

		if (! empty($input['search'])) {
			$params['filterBy'] = ['url' => sanitize_text_field((string) $input['search'])];
		}

		$data = AbilityHelper::rest('GET', self::API . '/404', $params);

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		$rows = array_map(static function ($row) use ($grouped): array {
			$row = (array) $row;

			return $grouped
				? ['url' => $row['url'] ?? '', 'count' => (int) ($row['count'] ?? 0)]
				: [
					'url'      => $row['url'] ?? '',
					'date'     => $row['created'] ?? '',
					'referrer' => $row['referrer'] ?? '',
					'agent'    => $row['agent'] ?? '',
				];
		}, (array) ($data['items'] ?? []));

		return [
			'success' => true,
			'errors'  => $rows,
			'total'   => (int) ($data['total'] ?? 0),
			'message' => $rows ? '' : __('The 404 log is empty. Logging can be turned on under Tools > Redirection > Options.', 'agent-mod'),
		];
	}

	/**
	 * Builds Redirection's create/update parameters.
	 *
	 * @param array<string, mixed> $input  Ability input.
	 * @param bool                 $create Whether a new redirect is created.
	 *
	 * @return array<string, mixed>|string Parameters, or an error message.
	 * @since x.x.x
	 */
	private function params(array $input, bool $create)
	{
		$source = trim((string) ($input['source'] ?? ''));
		$code   = absint($input['code'] ?? 301);
		$target = trim((string) ($input['target'] ?? ''));

		if ('' === $source) {
			return __('source is required.', 'agent-mod');
		}

		if (! in_array($code, self::CODES, true)) {
			return __('code must be 301, 302, 303, 304, 307, 308, 404 or 410.', 'agent-mod');
		}

		$isError = in_array($code, [404, 410], true);

		if (! $isError && '' === $target) {
			return __('target is required for a redirect. For a removed page without a replacement, use code 410.', 'agent-mod');
		}

		$groupId = absint($input['group_id'] ?? 0);

		if (! $groupId) {
			$groups = $this->groups();

			if (! $groups) {
				return __('Redirection has no redirect groups yet. Finish its setup under Tools > Redirection first.', 'agent-mod');
			}

			$groupId = (int) $groups[0]['id'];
		}

		return [
			'url'         => $source,
			'title'       => sanitize_text_field((string) ($input['title'] ?? '')),
			'regex'       => ! empty($input['regex']),
			'group_id'    => $groupId,
			'match_type'  => 'url',
			'action_type' => $isError ? 'error' : 'url',
			'action_code' => $code,
			'action_data' => $isError ? ['url' => ''] : ['url' => $target],
		];
	}

	/**
	 * Redirect groups.
	 *
	 * @return array<int, array{id: int, name: string}>
	 * @since x.x.x
	 */
	private function groups(): array
	{
		$data = AbilityHelper::rest('GET', self::API . '/group', ['per_page' => 100]);

		if (is_wp_error($data)) {
			return [];
		}

		return array_map(static function ($group): array {
			$group = (array) $group;

			return ['id' => (int) ($group['id'] ?? 0), 'name' => (string) ($group['name'] ?? '')];
		}, (array) ($data['items'] ?? []));
	}

	/**
	 * Compact redirect for the AI.
	 *
	 * @param array<string, mixed> $item Redirection's redirect JSON.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	private function summarize($item): array
	{
		$item = (array) $item;
		$data = $item['action_data'] ?? null;

		return [
			'id'          => (int) ($item['id'] ?? 0),
			'source'      => $item['url'] ?? '',
			'target'      => is_array($data) ? ($data['url'] ?? '') : '',
			'code'        => (int) ($item['action_code'] ?? 0),
			'title'       => $item['title'] ?? '',
			'regex'       => ! empty($item['regex']),
			'enabled'     => ! empty($item['enabled']),
			'hits'        => (int) ($item['hits'] ?? 0),
			'last_access' => $item['last_access'] ?? '',
			'group_id'    => (int) ($item['group_id'] ?? 0),
		];
	}
}
