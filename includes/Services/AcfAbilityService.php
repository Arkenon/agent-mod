<?php

/**
 * Advanced Custom Fields (ACF) field value ability service.
 *
 * ACF registers its own abilities for field groups, post types and
 * taxonomies (the schema), but not for the values stored on a post, term,
 * user or options page. These two abilities read and write those values
 * through ACF's own API (get_field / update_field), so repeaters, groups,
 * relationships and images are stored the way ACF expects. Registered only
 * while ACF (free or Pro) is active.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.1
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use AgentMod\Common\Constants;

defined('ABSPATH') || exit;

class AcfAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.1
	 */
	private const CATEGORY = Constants::INTEGRATIONS_ABILITY_CATEGORY;

	/**
	 * Object types whose fields can be read and written.
	 *
	 * @var string[]
	 * @since 1.4.1
	 */
	private const OBJECT_TYPES = ['post', 'term', 'user', 'options'];

	/**
	 * ACF field types whose value is a list or a map, sent as JSON text.
	 *
	 * @var string[]
	 * @since 1.4.1
	 */
	private const STRUCTURED_TYPES = ['repeater', 'group', 'flexible_content', 'gallery', 'checkbox', 'relationship', 'post_object', 'page_link', 'taxonomy', 'user', 'select', 'google_map', 'link'];

	/**
	 * Constructor. Binds the abilities API hook.
	 *
	 * @since 1.4.1
	 */
	public function __construct()
	{
		add_action('wp_abilities_api_init', [$this, 'registerAbilities']);
	}

	/**
	 * Whether ACF is active.
	 *
	 * @return bool
	 * @since 1.4.1
	 */
	public static function isAvailable(): bool
	{
		return function_exists('acf_get_field_groups') && function_exists('update_field') && function_exists('acf_get_fields');
	}

	/**
	 * Registers the ACF abilities.
	 *
	 * @return void
	 * @since 1.4.1
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability') || ! self::isAvailable()) {
			return;
		}

		$target = [
			'object_type'  => ['type' => 'string', 'enum' => self::OBJECT_TYPES, 'default' => 'post', 'description' => __('What the fields belong to. Defaults to post (any post type, including pages and products).', 'agent-mod')],
			'object_id'    => ['type' => 'integer', 'description' => __('ID of the post, term or user. Not used for options.', 'agent-mod')],
			'options_page' => ['type' => 'string', 'description' => __('For object_type options: the options page slug. Without it, fields of every options page are returned.', 'agent-mod')],
		];

		wp_register_ability('agent-mod/get-acf-fields', [
			'label'               => __('Get ACF Fields', 'agent-mod'),
			'description'         => __('Returns the Advanced Custom Fields (ACF) custom fields of a post, page, product, term, user or options page: each field\'s name, label, type, choices and current value. Use it before update-acf-fields to see which fields exist.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGet'],
			'permission_callback' => [$this, 'canEdit'],
			'input_schema'        => ['type' => 'object', 'properties' => $target],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/update-acf-fields', [
			'label'               => __('Update ACF Fields', 'agent-mod'),
			'description'         => __('Sets the values of Advanced Custom Fields (ACF) custom fields on a post, page, product, term, user or options page. Every field is checked first; if one is unknown or invalid nothing is saved.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpdate'],
			'permission_callback' => [$this, 'canEdit'],
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['fields'],
				'properties' => $target + [
					'fields' => [
						'type'        => 'array',
						'description' => __('Fields to set.', 'agent-mod'),
						'items'       => [
							'type'       => 'object',
							'required'   => ['name', 'value'],
							'properties' => [
								'name'  => ['type' => 'string', 'description' => __('Field name or field key (field_...) from get-acf-fields.', 'agent-mod')],
								'value' => ['type' => 'string', 'description' => __('New value as text. Numbers and true/false as text ("12", "true"). For repeater, group, flexible content, gallery, checkbox, relationship, multi-select and link fields send JSON, e.g. [{"title":"A","price":"10"}]. Images and files take the attachment ID.', 'agent-mod')],
							],
						],
					],
				],
			],
			'meta'                => AbilityHelper::writeMeta(true),
		]);
	}

	/**
	 * Permission: the user may edit the target object.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return bool
	 * @since 1.4.1
	 */
	public function canEdit($input = null): bool
	{
		$input = AbilityHelper::toArray($input);
		$type  = (string) ($input['object_type'] ?? 'post');
		$id    = absint($input['object_id'] ?? 0);

		switch ($type) {
			case 'term':
				return $id ? current_user_can('edit_term', $id) : current_user_can('manage_categories');
			case 'user':
				return $id ? current_user_can('edit_user', $id) : current_user_can('edit_users');
			case 'options':
				return current_user_can('manage_options');
			default:
				return $id ? current_user_can('edit_post', $id) : current_user_can('edit_posts');
		}
	}

	/**
	 * Returns the fields of an object with their values.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.1
	 */
	public function executeGet($input = null): array
	{
		$target = $this->resolveTarget(AbilityHelper::toArray($input));

		if (is_string($target)) {
			return AbilityHelper::fail($target);
		}

		$fields = [];

		foreach ($this->fieldsFor($target) as $field) {
			$fields[] = $this->describeField($field, $target['acf_id']);
		}

		return [
			'success'     => true,
			'object_type' => $target['type'],
			'object_id'   => $target['id'],
			'fields'      => $fields,
			'total'       => count($fields),
			'message'     => $fields ? '' : __('No ACF field group is assigned to this object.', 'agent-mod'),
		];
	}

	/**
	 * Sets field values; all fields are validated before any is saved.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.1
	 */
	public function executeUpdate($input = null): array
	{
		$input  = AbilityHelper::toArray($input);
		$target = $this->resolveTarget($input);

		if (is_string($target)) {
			return AbilityHelper::fail($target);
		}

		$available = [];

		foreach ($this->fieldsFor($target) as $field) {
			$available[$field['name']] = $field;
			$available[$field['key']]  = $field;
		}

		$writes = [];

		foreach ((array) ($input['fields'] ?? []) as $item) {
			$item = AbilityHelper::toArray($item);
			$name = sanitize_text_field((string) ($item['name'] ?? ''));

			if (! isset($available[$name])) {
				return AbilityHelper::fail(sprintf(
					/* translators: %s: field name. */
					__('Field "%s" is not assigned to this object. Nothing was saved. Use get-acf-fields to see the available fields.', 'agent-mod'),
					$name
				));
			}

			$field = $available[$name];
			$value = $this->parseValue($field, $item['value'] ?? '');

			if (is_string($value) && 0 === strpos($value, 'error:')) {
				return AbilityHelper::fail(substr($value, 6));
			}

			$writes[] = [$field, $value];
		}

		if (! $writes) {
			return AbilityHelper::fail(__('No fields were given.', 'agent-mod'));
		}

		$saved = [];

		foreach ($writes as [$field, $value]) {
			update_field($field['key'], $value, $target['acf_id']);
			$saved[] = $field['name'];
		}

		return [
			'success' => true,
			'updated' => $saved,
			'message' => sprintf(
				/* translators: %d: number of fields. */
				_n('Saved %d field.', 'Saved %d fields.', count($saved), 'agent-mod'),
				count($saved)
			),
		];
	}

	/**
	 * Resolves the target object to ACF's post ID format and the location
	 * arguments used to find its field groups.
	 *
	 * @param array<string, mixed> $input Ability input.
	 *
	 * @return array{type: string, id: int, acf_id: int|string, screen: array<string, mixed>}|string Error message on failure.
	 * @since 1.4.1
	 */
	private function resolveTarget(array $input)
	{
		$type = (string) ($input['object_type'] ?? 'post');
		$id   = absint($input['object_id'] ?? 0);

		if (! in_array($type, self::OBJECT_TYPES, true)) {
			return __('object_type must be post, term, user or options.', 'agent-mod');
		}

		if ('options' === $type) {
			$page = sanitize_key((string) ($input['options_page'] ?? ''));

			return ['type' => $type, 'id' => 0, 'acf_id' => 'option', 'screen' => '' !== $page ? ['options_page' => $page] : ['options_page' => true]];
		}

		if (! $id) {
			return __('object_id is required.', 'agent-mod');
		}

		if ('term' === $type) {
			$term = get_term($id);

			if (! $term || is_wp_error($term)) {
				return __('Term not found. Use list-terms to find its ID.', 'agent-mod');
			}

			return ['type' => $type, 'id' => $id, 'acf_id' => 'term_' . $id, 'screen' => ['taxonomy' => $term->taxonomy]];
		}

		if ('user' === $type) {
			if (! get_userdata($id)) {
				return __('User not found. Use get-users to find its ID.', 'agent-mod');
			}

			return ['type' => $type, 'id' => $id, 'acf_id' => 'user_' . $id, 'screen' => ['user_id' => $id, 'user_form' => 'edit']];
		}

		$post = get_post($id);

		if (! $post) {
			return __('Post not found. Use list-posts to find its ID.', 'agent-mod');
		}

		return ['type' => $type, 'id' => $id, 'acf_id' => $id, 'screen' => ['post_id' => $id, 'post_type' => $post->post_type]];
	}

	/**
	 * Top-level fields of the field groups assigned to the target.
	 *
	 * @param array<string, mixed> $target Resolved target.
	 *
	 * @return array<int, array<string, mixed>>
	 * @since 1.4.1
	 */
	private function fieldsFor(array $target): array
	{
		$groups = true === ($target['screen']['options_page'] ?? null)
			? array_filter(acf_get_field_groups(), static function ($group): bool {
				return false !== strpos(wp_json_encode($group['location'] ?? []), 'options_page');
			})
			: acf_get_field_groups($target['screen']);

		$fields = [];

		foreach ((array) $groups as $group) {
			foreach ((array) acf_get_fields($group) as $field) {
				if (! empty($field['name'])) {
					$field['_group'] = $group['title'] ?? '';
					$fields[]        = $field;
				}
			}
		}

		return $fields;
	}

	/**
	 * A field's definition and raw (unformatted) value.
	 *
	 * @param array<string, mixed> $field  ACF field.
	 * @param int|string           $acfId  ACF post ID.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.1
	 */
	private function describeField(array $field, $acfId): array
	{
		$item = [
			'name'  => $field['name'],
			'key'   => $field['key'],
			'label' => $field['label'] ?? '',
			'type'  => $field['type'] ?? '',
			'group' => $field['_group'] ?? '',
			'value' => get_field($field['key'], $acfId, false),
		];

		if (! empty($field['instructions'])) {
			$item['instructions'] = wp_strip_all_tags((string) $field['instructions']);
		}

		if (! empty($field['choices']) && is_array($field['choices'])) {
			$item['choices'] = $field['choices'];
		}

		if (! empty($field['sub_fields']) && is_array($field['sub_fields'])) {
			$item['sub_fields'] = array_map(static function (array $sub): array {
				return ['name' => $sub['name'] ?? '', 'label' => $sub['label'] ?? '', 'type' => $sub['type'] ?? ''];
			}, $field['sub_fields']);
		}

		return $item;
	}

	/**
	 * Converts the text value sent by the AI into the PHP value ACF stores.
	 *
	 * @param array<string, mixed> $field ACF field.
	 * @param mixed                $raw   Sent value.
	 *
	 * @return mixed The value, or "error:<message>" when it cannot be used.
	 * @since 1.4.1
	 */
	private function parseValue(array $field, $raw)
	{
		$type = (string) ($field['type'] ?? '');

		if (! is_string($raw)) {
			return $raw;
		}

		$text = trim($raw);

		if (in_array($type, self::STRUCTURED_TYPES, true)) {
			$decoded = json_decode($text, true);

			if (JSON_ERROR_NONE === json_last_error() && (is_array($decoded) || is_numeric($decoded))) {
				return $decoded;
			}

			if (in_array($type, ['repeater', 'group', 'flexible_content', 'gallery', 'link', 'google_map'], true)) {
				return 'error:' . sprintf(
					/* translators: 1: field name, 2: field type. */
					__('Field "%1$s" is a %2$s field: send its value as JSON. Nothing was saved.', 'agent-mod'),
					$field['name'],
					$type
				);
			}

			return $text;
		}

		if ('true_false' === $type) {
			return in_array(strtolower($text), ['1', 'true', 'yes', 'on'], true) ? 1 : 0;
		}

		if (in_array($type, ['number', 'range', 'image', 'file'], true) && is_numeric($text)) {
			return $text + 0;
		}

		if (in_array($type, ['wysiwyg', 'textarea'], true)) {
			return wp_kses_post($raw);
		}

		return sanitize_text_field($raw);
	}
}
