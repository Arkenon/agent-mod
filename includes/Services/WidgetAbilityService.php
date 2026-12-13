<?php

/**
 * Widget ability service.
 *
 * Reads and edits the widget areas (sidebars) of classic and hybrid themes.
 * Built on core's /wp/v2/sidebars and /wp/v2/widgets REST routes, run
 * internally, so their validation and capability checks apply unchanged. New
 * and edited widgets are block widgets: their content is block markup.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.0
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;

defined('ABSPATH') || exit;

class WidgetAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const CATEGORY = 'agent-mod';

	/**
	 * Block markup validator.
	 *
	 * @var BlockMarkupValidator
	 * @since 1.4.0
	 */
	private BlockMarkupValidator $validator;

	/**
	 * Constructor. Binds the abilities API hook.
	 *
	 * @param BlockMarkupValidator $validator Block markup validator.
	 *
	 * @since 1.4.0
	 */
	public function __construct(BlockMarkupValidator $validator)
	{
		$this->validator = $validator;

		add_action('wp_abilities_api_init', [$this, 'registerAbilities']);
	}

	/**
	 * Registers the widget abilities.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability')) {
			return;
		}

		$canEdit = static function ($input = null): bool {
			return current_user_can('edit_theme_options');
		};

		$content = ['type' => 'string', 'description' => __('Widget content as block markup, e.g. a heading and a paragraph, or a core/latest-posts block.', 'agent-mod')];
		$sidebar = ['type' => 'string', 'description' => __('Widget area ID from list-widget-areas, e.g. "sidebar-1".', 'agent-mod')];
		$id      = ['type' => 'string', 'description' => __('Widget ID from list-widget-areas, e.g. "block-3".', 'agent-mod')];

		wp_register_ability('agent-mod/list-widget-areas', [
			'label'               => __('List Widget Areas', 'agent-mod'),
			'description'         => __('Lists the theme\'s widget areas (sidebars, footer columns…) with the widgets in each: widget ID, type and the start of its content. Block themes have no widget areas; edit their template parts instead.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeList'],
			'permission_callback' => $canEdit,
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/add-widget', [
			'label'               => __('Add Widget', 'agent-mod'),
			'description'         => __('Adds a block widget to the end of a widget area.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeAdd'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['sidebar', 'content'], 'properties' => ['sidebar' => $sidebar, 'content' => $content]],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/update-widget', [
			'label'               => __('Update Widget', 'agent-mod'),
			'description'         => __('Replaces the content of a block widget, or moves a widget to another widget area. Classic (non-block) widgets can only be moved.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpdate'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => $id, 'content' => $content, 'sidebar' => $sidebar]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/delete-widget', [
			'label'               => __('Delete Widget', 'agent-mod'),
			'description'         => __('Removes a widget for good.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeDelete'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => $id]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);
	}

	/**
	 * Lists widget areas with their widgets.
	 *
	 * @param mixed $input Ability input (unused).
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeList($input = null): array
	{
		$sidebars = AbilityHelper::rest('GET', '/wp/v2/sidebars', ['context' => 'edit']);

		if (is_wp_error($sidebars)) {
			return AbilityHelper::fail($sidebars);
		}

		$widgets = AbilityHelper::rest('GET', '/wp/v2/widgets', ['context' => 'edit', 'per_page' => 100]);
		$byArea  = [];

		foreach (is_array($widgets) ? $widgets : [] as $widget) {
			$byArea[(string) $widget['sidebar']][] = $this->format($widget);
		}

		$areas = [];

		foreach ((array) $sidebars as $sidebar) {
			$areas[] = [
				'id'          => (string) $sidebar['id'],
				'name'        => (string) $sidebar['name'],
				'description' => wp_strip_all_tags((string) ($sidebar['description'] ?? '')),
				'status'      => (string) ($sidebar['status'] ?? ''),
				'widgets'     => $byArea[(string) $sidebar['id']] ?? [],
			];
		}

		return ['widget_areas' => $areas, 'block_theme' => wp_is_block_theme()];
	}

	/**
	 * Adds a block widget.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeAdd($input = null): array
	{
		$input   = AbilityHelper::toArray($input);
		$content = $this->checkContent($input['content'] ?? '');

		if (null !== $content['error']) {
			return AbilityHelper::fail($content['error']);
		}

		$widget = AbilityHelper::rest('POST', '/wp/v2/widgets', [
			'id_base'  => 'block',
			'sidebar'  => sanitize_text_field((string) ($input['sidebar'] ?? '')),
			'instance' => ['raw' => ['content' => $content['markup']]],
		]);

		if (is_wp_error($widget)) {
			return AbilityHelper::fail($widget);
		}

		return ['success' => true, 'widget' => $this->format($widget)];
	}

	/**
	 * Updates a widget's content or area.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeUpdate($input = null): array
	{
		$input  = AbilityHelper::toArray($input);
		$id     = sanitize_text_field((string) ($input['id'] ?? ''));
		$params = [];

		if (isset($input['content'])) {
			if (0 !== strpos($id, 'block-')) {
				return AbilityHelper::fail(__('Only block widgets ("block-…" IDs) can have their content replaced. Classic widgets can only be moved with sidebar.', 'agent-mod'));
			}

			$content = $this->checkContent($input['content']);

			if (null !== $content['error']) {
				return AbilityHelper::fail($content['error']);
			}

			$params['instance'] = ['raw' => ['content' => $content['markup']]];
		}

		if (! empty($input['sidebar'])) {
			$params['sidebar'] = sanitize_text_field((string) $input['sidebar']);
		}

		if (empty($params)) {
			return AbilityHelper::fail(__('Give content, sidebar or both.', 'agent-mod'));
		}

		$widget = AbilityHelper::rest('PUT', '/wp/v2/widgets/' . rawurlencode($id), $params);

		if (is_wp_error($widget)) {
			return AbilityHelper::fail($widget);
		}

		return ['success' => true, 'widget' => $this->format($widget)];
	}

	/**
	 * Deletes a widget.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeDelete($input = null): array
	{
		$id     = sanitize_text_field((string) (AbilityHelper::toArray($input)['id'] ?? ''));
		$result = AbilityHelper::rest('DELETE', '/wp/v2/widgets/' . rawurlencode($id), ['force' => true]);

		if (is_wp_error($result)) {
			return AbilityHelper::fail($result);
		}

		/* translators: %s: widget ID */
		return ['success' => true, 'id' => $id, 'message' => sprintf(__('Deleted widget %s.', 'agent-mod'), $id)];
	}

	/**
	 * Validates widget content.
	 *
	 * @param mixed $content Block markup.
	 *
	 * @return array{markup: string, error: string|null}
	 * @since 1.4.0
	 */
	private function checkContent($content): array
	{
		$markup = trim((string) $content);

		if ('' === $markup) {
			return ['markup' => '', 'error' => __('content must not be empty.', 'agent-mod')];
		}

		$check = $this->validator->validate($markup);

		if (empty($check['valid'])) {
			/* translators: %s: list of markup issues */
			return ['markup' => $markup, 'error' => sprintf(__('The block markup is not valid: %s', 'agent-mod'), implode(' ', (array) ($check['issues'] ?? [])))];
		}

		return ['markup' => $markup, 'error' => null];
	}

	/**
	 * Formats a REST widget.
	 *
	 * @param array<string, mixed> $widget Widget from the REST API.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	private function format(array $widget): array
	{
		$raw = $widget['instance']['raw']['content'] ?? null;

		return [
			'id'      => (string) $widget['id'],
			'type'    => (string) $widget['id_base'],
			'sidebar' => (string) $widget['sidebar'],
			'content' => is_string($raw) ? $raw : AbilityHelper::preview((string) ($widget['rendered'] ?? ''), 200),
		];
	}
}
