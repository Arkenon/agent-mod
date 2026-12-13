<?php

/**
 * Term and user meta ability service.
 *
 * Post meta is read and written through get-post / update-post. These
 * abilities cover the other two meta types: term meta (SEO fields of
 * categories, colors or images of custom taxonomies) and user meta (profile
 * fields added by plugins). Core's meta capabilities decide per key, so
 * underscore-prefixed (protected) keys are refused unless their owner allows
 * them, and the user keys that carry roles, capabilities or sessions are
 * never readable or writable here.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.0
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use WP_Term;

defined('ABSPATH') || exit;

class MetaAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const CATEGORY = 'agent-mod';

	/**
	 * User meta keys (without the table prefix) that grant access or hold
	 * secrets. Roles are changed with manage-user.
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	private const SENSITIVE_USER_KEYS = ['capabilities', 'user_level', 'session_tokens', 'user-settings', 'user-settings-time', 'dashboard_quick_press_last_post_id'];

	/**
	 * Constructor. Binds the abilities API hook.
	 *
	 * @since 1.4.0
	 */
	public function __construct()
	{
		add_action('wp_abilities_api_init', [$this, 'registerAbilities']);
	}

	/**
	 * Registers the meta abilities.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability')) {
			return;
		}

		$keys   = ['type' => 'array', 'items' => ['type' => 'string'], 'description' => __('Optional. Only these meta keys. Without it every public (non-underscore) key is returned.', 'agent-mod')];
		$writes = [
			'type'        => 'array',
			'description' => __('Fields to set or delete. Underscore-prefixed (protected) keys are only accepted when the plugin that owns them allows it.', 'agent-mod'),
			'items'       => [
				'type'       => 'object',
				'required'   => ['key'],
				'properties' => [
					'key'    => ['type' => 'string', 'description' => __('Meta key.', 'agent-mod')],
					'value'  => ['type' => 'string', 'description' => __('New value. Replaces the existing value.', 'agent-mod')],
					'delete' => ['type' => 'boolean', 'description' => __('true removes the field; value is ignored.', 'agent-mod')],
				],
			],
		];

		$termId = ['type' => 'integer', 'description' => __('Term ID from list-terms.', 'agent-mod')];
		$userId = ['type' => 'integer', 'description' => __('User ID from get-users.', 'agent-mod')];

		wp_register_ability('agent-mod/get-term-meta', [
			'label'               => __('Get Term Meta', 'agent-mod'),
			'description'         => __('Returns the custom fields (term meta) of a category, tag or custom taxonomy term, e.g. SEO titles or a color or image set by a plugin.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGetTermMeta'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('edit_posts');
			},
			'input_schema'        => ['type' => 'object', 'required' => ['term_id'], 'properties' => ['term_id' => $termId, 'keys' => $keys]],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/update-term-meta', [
			'label'               => __('Update Term Meta', 'agent-mod'),
			'description'         => __('Sets or deletes custom fields (term meta) of a category, tag or custom taxonomy term.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpdateTermMeta'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('edit_posts');
			},
			'input_schema'        => ['type' => 'object', 'required' => ['term_id', 'meta'], 'properties' => ['term_id' => $termId, 'meta' => $writes]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/get-user-meta', [
			'label'               => __('Get User Meta', 'agent-mod'),
			'description'         => __('Returns the custom profile fields (user meta) of a user, such as fields added by membership, shop or SEO plugins. Roles, capabilities, passwords and sessions are never included.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGetUserMeta'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('edit_users');
			},
			'input_schema'        => ['type' => 'object', 'required' => ['user_id'], 'properties' => ['user_id' => $userId, 'keys' => $keys]],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/update-user-meta', [
			'label'               => __('Update User Meta', 'agent-mod'),
			'description'         => __('Sets or deletes custom profile fields (user meta) of a user. Roles are changed with manage-user; capability, password and session fields are refused.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpdateUserMeta'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('edit_users');
			},
			'input_schema'        => ['type' => 'object', 'required' => ['user_id', 'meta'], 'properties' => ['user_id' => $userId, 'meta' => $writes]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);
	}

	/**
	 * Returns a term's meta.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeGetTermMeta($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$term  = $this->findTerm($input);

		if (is_string($term)) {
			return AbilityHelper::fail($term);
		}

		return ['success' => true, 'term_id' => $term->term_id, 'taxonomy' => $term->taxonomy, 'meta' => $this->read('term', $term->term_id, $input['keys'] ?? null)];
	}

	/**
	 * Writes a term's meta.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeUpdateTermMeta($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$term  = $this->findTerm($input);

		if (is_string($term)) {
			return AbilityHelper::fail($term);
		}

		return $this->write('term', $term->term_id, $input['meta'] ?? []);
	}

	/**
	 * Returns a user's meta.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeGetUserMeta($input = null): array
	{
		$input  = AbilityHelper::toArray($input);
		$userId = absint($input['user_id'] ?? 0);

		if (! get_userdata($userId) || ! current_user_can('edit_user', $userId)) {
			return AbilityHelper::fail(__('User not found, or you are not allowed to edit this user.', 'agent-mod'));
		}

		return ['success' => true, 'user_id' => $userId, 'meta' => $this->read('user', $userId, $input['keys'] ?? null)];
	}

	/**
	 * Writes a user's meta.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeUpdateUserMeta($input = null): array
	{
		$input  = AbilityHelper::toArray($input);
		$userId = absint($input['user_id'] ?? 0);

		if (! get_userdata($userId) || ! current_user_can('edit_user', $userId)) {
			return AbilityHelper::fail(__('User not found, or you are not allowed to edit this user.', 'agent-mod'));
		}

		return $this->write('user', $userId, $input['meta'] ?? []);
	}

	/**
	 * Reads public meta, or the requested keys.
	 *
	 * @param string $type     "term" or "user".
	 * @param int    $objectId Object ID.
	 * @param mixed  $keys     Requested keys, or null for every public key.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	private function read(string $type, int $objectId, $keys): array
	{
		$explicit = is_array($keys) && ! empty($keys);
		$keys     = $explicit
			? array_unique(array_filter(array_map('sanitize_text_field', array_map('strval', $keys))))
			: array_keys((array) get_metadata($type, $objectId));

		$meta = [];

		foreach ($keys as $key) {
			if (! $this->readable($type, $key)) {
				continue;
			}

			$values = get_metadata($type, $objectId, $key, false);

			if (empty($values)) {
				if ($explicit) {
					$meta[$key] = null;
				}
				continue;
			}

			$meta[$key] = 1 === count($values) ? $values[0] : $values;
		}

		return $meta;
	}

	/**
	 * Validates and applies meta writes, all or nothing.
	 *
	 * @param string $type     "term" or "user".
	 * @param int    $objectId Object ID.
	 * @param mixed  $items    Write items.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	private function write(string $type, int $objectId, $items): array
	{
		if (empty($items) || ! is_array($items)) {
			return AbilityHelper::fail(__('meta must be a non-empty list of {key, value} objects.', 'agent-mod'));
		}

		$writes = [];

		foreach ($items as $item) {
			$item   = AbilityHelper::toArray($item);
			$key    = trim(sanitize_text_field((string) ($item['key'] ?? '')));
			$delete = ! empty($item['delete']);

			if ('' === $key) {
				return AbilityHelper::fail(__('Each meta item needs a non-empty key.', 'agent-mod'));
			}

			if (! $delete && ! array_key_exists('value', $item)) {
				/* translators: %s: meta key */
				return AbilityHelper::fail(sprintf(__('Meta item "%s" needs a value, or delete: true to remove it.', 'agent-mod'), $key));
			}

			$cap = ($delete ? 'delete_' : 'edit_') . $type . '_meta';

			if (! $this->readable($type, $key) || ! current_user_can($cap, $objectId, $key)) {
				/* translators: %s: meta key */
				return AbilityHelper::fail(sprintf(__('You are not allowed to change the field "%s". Protected and access-related fields cannot be changed here.', 'agent-mod'), $key));
			}

			$value = $delete || ! is_scalar($item['value']) ? '' : (string) $item['value'];

			if (! $delete && ! current_user_can('unfiltered_html')) {
				$value = wp_kses_post($value);
			}

			$writes[] = ['key' => $key, 'value' => $value, 'delete' => $delete];
		}

		foreach ($writes as $write) {
			if ($write['delete']) {
				delete_metadata($type, $objectId, $write['key']);
			} else {
				update_metadata($type, $objectId, $write['key'], wp_slash($write['value']));
			}
		}

		return [
			'success' => true,
			'changed' => array_column($writes, 'key'),
			'meta'    => $this->read($type, $objectId, array_column($writes, 'key')),
		];
	}

	/**
	 * Whether a key may be read or written through these abilities.
	 *
	 * @param string $type "term" or "user".
	 * @param string $key  Meta key.
	 *
	 * @return bool
	 * @since 1.4.0
	 */
	private function readable(string $type, string $key): bool
	{
		if ('user' !== $type) {
			return ! is_protected_meta($key, $type) || $this->explicitlyAllowed($type, $key);
		}

		global $wpdb;

		$bare = 0 === strpos($key, $wpdb->base_prefix) ? (string) preg_replace('/^' . preg_quote($wpdb->base_prefix, '/') . '(\d+_)?/', '', $key) : $key;

		if (in_array($bare, self::SENSITIVE_USER_KEYS, true) || in_array($key, self::SENSITIVE_USER_KEYS, true)) {
			return false;
		}

		return ! is_protected_meta($key, 'user');
	}

	/**
	 * Whether a protected key is opened up by its owner's auth callback.
	 *
	 * @param string $type Meta type.
	 * @param string $key  Meta key.
	 *
	 * @return bool
	 * @since 1.4.0
	 */
	private function explicitlyAllowed(string $type, string $key): bool
	{
		return has_filter("auth_{$type}_meta_{$key}") || ! empty(get_registered_meta_keys($type)[$key]['auth_callback']);
	}

	/**
	 * Finds a term and checks the edit capability.
	 *
	 * @param array<string, mixed> $input Ability input.
	 *
	 * @return WP_Term|string The term, or an error message.
	 * @since 1.4.0
	 */
	private function findTerm(array $input)
	{
		$term = get_term(absint($input['term_id'] ?? 0));

		if (! $term instanceof WP_Term) {
			return __('Term not found. Use list-terms to find its ID.', 'agent-mod');
		}

		if (! current_user_can('edit_term', $term->term_id)) {
			return __('You are not allowed to edit this term.', 'agent-mod');
		}

		return $term;
	}
}
