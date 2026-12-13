<?php

/**
 * MCP tool search mode.
 *
 * With very many tools, or in AI apps that limit how many tools a server may
 * list, the MCP server can list three tools instead of all of them: one to
 * search the tools, one to run a read-only tool and one to run a tool that
 * changes the site. The search covers exactly the tools the access mode
 * exposes, and the run tools refuse anything else, so the access mode, the
 * drafts-only checks and every ability's own permission check still apply.
 *
 * The three abilities are in the system category: they never appear in the
 * admin chat or in ability lists, and they only run in AgentMod MCP requests.
 *
 * @package AgentMod
 * @subpackage Services\Mcp
 * @since x.x.x
 */

namespace AgentMod\Services\Mcp;

use WP_Ability;
use AgentMod\Common\AbilityHelper;
use AgentMod\Common\Constants;
use AgentMod\Services\AI\AbilityCatalog;
use AgentMod\Services\AI\AbilityResolver;

defined('ABSPATH') || exit;

class McpToolSearchService
{
	/**
	 * Search tool name.
	 *
	 * @var string
	 * @since x.x.x
	 */
	public const SEARCH = 'agent-mod/mcp-search-tools';

	/**
	 * Read-only run tool name.
	 *
	 * @var string
	 * @since x.x.x
	 */
	public const RUN_READ = 'agent-mod/mcp-run-read-tool';

	/**
	 * Write run tool name.
	 *
	 * @var string
	 * @since x.x.x
	 */
	public const RUN_WRITE = 'agent-mod/mcp-run-tool';

	/**
	 * Most search results.
	 *
	 * @var int
	 * @since x.x.x
	 */
	private const LIMIT = 10;

	/**
	 * Access policy.
	 *
	 * @var McpAbilityPolicyService
	 * @since x.x.x
	 */
	private McpAbilityPolicyService $policy;

	/**
	 * Constructor. Binds the abilities API hook.
	 *
	 * @param McpAbilityPolicyService $policy Access policy.
	 *
	 * @since x.x.x
	 */
	public function __construct(McpAbilityPolicyService $policy)
	{
		$this->policy = $policy;

		add_action('wp_abilities_api_init', [$this, 'registerAbilities']);
	}

	/**
	 * Registers the search and run tools.
	 *
	 * @return void
	 * @since x.x.x
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability')) {
			return;
		}

		$permission = static function ($input = null): bool {
			return McpContext::isActive() && is_user_logged_in();
		};
		$runInput   = [
			'type'       => 'object',
			'required'   => ['name'],
			'properties' => [
				'name'      => ['type' => 'string', 'description' => __('Tool name exactly as search-tools returned it, e.g. agent-mod/list-posts.', 'agent-mod')],
				'arguments' => ['type' => 'object', 'description' => __('The tool\'s arguments, following the input_schema search-tools returned. Omit for a tool without input.', 'agent-mod')],
			],
		];

		wp_register_ability(self::SEARCH, [
			'label'               => __('Search Tools', 'agent-mod'),
			'description'         => __('Finds the WordPress site tools for a task, e.g. "list draft posts", "create coupon", "redirect old url", "update seo title". Returns each tool\'s name, description, whether it only reads, and its input_schema. Run a tool with run-read-tool (tools that only read) or run-tool (tools that change the site). Search again with other words when nothing fits.', 'agent-mod'),
			'category'            => Constants::SYSTEM_ABILITY_CATEGORY,
			'execute_callback'    => [$this, 'executeSearch'],
			'permission_callback' => $permission,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['query'],
				'properties' => [
					'query' => ['type' => 'string', 'description' => __('What the tool should do, in a few English words.', 'agent-mod')],
				],
			],
			'meta'                => [
				'annotations'  => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				'show_in_rest' => false,
			],
		]);

		wp_register_ability(self::RUN_READ, [
			'label'               => __('Run Read-only Tool', 'agent-mod'),
			'description'         => __('Runs a site tool that only reads (readonly true in search-tools results) and returns its result.', 'agent-mod'),
			'category'            => Constants::SYSTEM_ABILITY_CATEGORY,
			'execute_callback'    => function ($input = null) {
				return $this->run(AbilityHelper::toArray($input), true);
			},
			'permission_callback' => $permission,
			'input_schema'        => $runInput,
			'meta'                => [
				'annotations'  => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
				'show_in_rest' => false,
			],
		]);

		wp_register_ability(self::RUN_WRITE, [
			'label'               => __('Run Tool', 'agent-mod'),
			'description'         => __('Runs a site tool that changes the site (readonly false in search-tools results): creates, updates or deletes content, settings, products and more. Returns the tool\'s result.', 'agent-mod'),
			'category'            => Constants::SYSTEM_ABILITY_CATEGORY,
			'execute_callback'    => function ($input = null) {
				return $this->run(AbilityHelper::toArray($input), false);
			},
			'permission_callback' => $permission,
			'input_schema'        => $runInput,
			'meta'                => [
				'annotations'  => ['readonly' => false, 'destructive' => true, 'idempotent' => false],
				'show_in_rest' => false,
			],
		]);
	}

	/**
	 * Searches the exposed tools.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeSearch($input = null): array
	{
		$query     = sanitize_text_field((string) (AbilityHelper::toArray($input)['query'] ?? ''));
		$abilities = $this->exposed();
		$catalog   = new AbilityCatalog();

		$catalog->scope(array_values($abilities));

		$tools = array_map(static function (array $match) use ($abilities): array {
			$ability = $abilities[$match['name']];
			$schema  = $ability->get_input_schema();

			return [
				'name'         => $match['name'],
				'description'  => $match['description'],
				'readonly'     => (bool) $match['readonly'],
				'input_schema' => $schema ?: (object) [],
			];
		}, $catalog->search($query, '', self::LIMIT));

		return [
			'success' => true,
			'tools'   => $tools,
			'message' => $tools ? '' : __('No tool matched. Try other words, e.g. the kind of content and the action ("product stock", "menu item add").', 'agent-mod'),
		];
	}

	/**
	 * Runs an exposed tool.
	 *
	 * @param array<string, mixed> $input    Ability input: name, arguments.
	 * @param bool                 $readonly Whether this is the read-only run tool.
	 *
	 * @return mixed The tool's result, or an error result.
	 * @since x.x.x
	 */
	private function run(array $input, bool $readonly)
	{
		$name      = (string) ($input['name'] ?? '');
		$abilities = $this->exposed();
		$ability   = $abilities[$name] ?? null;

		if (! $ability) {
			return AbilityHelper::fail(sprintf(
				/* translators: %s: tool name. */
				__('Unknown tool "%s". Use search-tools to find the tool and its exact name.', 'agent-mod'),
				$name
			));
		}

		$isReadonly = AbilityResolver::isReadonly($ability);

		if ($readonly && ! $isReadonly) {
			return AbilityHelper::fail(__('This tool changes the site. Run it with run-tool.', 'agent-mod'));
		}

		if (! $readonly && $isReadonly) {
			return AbilityHelper::fail(__('This tool only reads. Run it with run-read-tool.', 'agent-mod'));
		}

		$arguments = $input['arguments'] ?? null;
		$arguments = is_array($arguments) && $arguments ? $arguments : ($ability->get_input_schema() ? [] : null);
		$result    = $ability->execute($arguments);

		return is_wp_error($result) ? AbilityHelper::fail($result) : $result;
	}

	/**
	 * The tools the current access mode exposes, keyed by name.
	 *
	 * @return array<string, WP_Ability>
	 * @since x.x.x
	 */
	private function exposed(): array
	{
		$abilities = [];

		foreach ($this->policy->toolNames() as $name) {
			$ability = wp_get_ability($name);

			if ($ability instanceof WP_Ability && ! AbilityResolver::isSystemAbility($ability)) {
				$abilities[$name] = $ability;
			}
		}

		return $abilities;
	}
}
