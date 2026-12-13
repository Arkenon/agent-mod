<?php

/**
 * Classic menu ability service.
 *
 * Classic themes (and many hybrid ones) build their menus under Appearance >
 * Menus (nav_menu terms with nav_menu_item posts) instead of the Navigation
 * block that NavigationAbilityService covers. These abilities list, read and
 * build those menus and assign them to the theme's menu locations.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.0
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use WP_Post;
use WP_Term;

defined('ABSPATH') || exit;

class ClassicMenuAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const CATEGORY = 'agent-mod';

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
	 * Registers the classic menu abilities.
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

		$menu = ['type' => 'string', 'description' => __('Menu ID, slug or name from list-menus.', 'agent-mod')];

		$itemFields = [
			'title'       => ['type' => 'string', 'description' => __('Link text. Defaults to the linked item\'s title.', 'agent-mod')],
			'url'         => ['type' => 'string', 'description' => __('For a custom link: the URL.', 'agent-mod')],
			'object_type' => ['type' => 'string', 'description' => __('To link site content instead of a URL: a post type ("page", "post"…) or taxonomy ("category"…).', 'agent-mod')],
			'object_id'   => ['type' => 'integer', 'description' => __('ID of the post or term given in object_type.', 'agent-mod')],
			'parent_id'   => ['type' => 'integer', 'description' => __('Optional. Menu item ID to nest this item under (a submenu). 0 for the top level.', 'agent-mod')],
			'position'    => ['type' => 'integer', 'description' => __('Optional. Order within the menu, starting at 1. Defaults to the end.', 'agent-mod')],
		];

		wp_register_ability('agent-mod/list-menus', [
			'label'               => __('List Classic Menus', 'agent-mod'),
			'description'         => __('Lists the classic menus (Appearance > Menus) with ID, name, item count and the theme locations they are assigned to, and the theme\'s registered menu locations. For block themes use list-navigations instead.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeList'],
			'permission_callback' => $canEdit,
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/get-menu', [
			'label'               => __('Get Classic Menu', 'agent-mod'),
			'description'         => __('Returns the items of a classic menu in order: item ID, title, URL, what it links to, its parent item and position.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGet'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['menu'], 'properties' => ['menu' => $menu]],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/create-menu', [
			'label'               => __('Create Classic Menu', 'agent-mod'),
			'description'         => __('Creates an empty classic menu, optionally assigned to a theme menu location. Add links with add-menu-item.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeCreate'],
			'permission_callback' => $canEdit,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['name'],
				'properties' => [
					'name'     => ['type' => 'string', 'description' => __('Menu name.', 'agent-mod')],
					'location' => ['type' => 'string', 'description' => __('Optional. Theme location slug from list-menus.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/add-menu-item', [
			'label'               => __('Add Classic Menu Item', 'agent-mod'),
			'description'         => __('Adds a link to a classic menu: a custom URL, or a page, post or category (object_type + object_id), optionally nested under another item.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeAddItem'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['menu'], 'properties' => array_merge(['menu' => $menu], $itemFields)],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/update-menu-item', [
			'label'               => __('Update Classic Menu Item', 'agent-mod'),
			'description'         => __('Changes a classic menu item\'s text, link, parent or position. Fields left out stay unchanged.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpdateItem'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['item_id'], 'properties' => array_merge(['item_id' => ['type' => 'integer', 'description' => __('Menu item ID from get-menu.', 'agent-mod')]], $itemFields)],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/delete-menu-item', [
			'label'               => __('Delete Classic Menu Item', 'agent-mod'),
			'description'         => __('Removes an item from a classic menu. Its sub-items move up one level.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeDeleteItem'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['item_id'], 'properties' => ['item_id' => ['type' => 'integer', 'description' => __('Menu item ID from get-menu.', 'agent-mod')]]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/assign-menu-location', [
			'label'               => __('Assign Classic Menu to Location', 'agent-mod'),
			'description'         => __('Shows a classic menu in one of the theme\'s menu locations (header, footer…), or empties the location with menu "0".', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeAssignLocation'],
			'permission_callback' => $canEdit,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['location', 'menu'],
				'properties' => [
					'location' => ['type' => 'string', 'description' => __('Theme location slug from list-menus.', 'agent-mod')],
					'menu'     => ['type' => 'string', 'description' => __('Menu ID, slug or name, or "0" to empty the location.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);
	}

	/**
	 * Lists menus and locations.
	 *
	 * @param mixed $input Ability input (unused).
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeList($input = null): array
	{
		$assigned  = get_nav_menu_locations();
		$locations = [];

		foreach (get_registered_nav_menus() as $slug => $label) {
			$locations[] = ['slug' => $slug, 'label' => $label, 'menu_id' => (int) ($assigned[$slug] ?? 0)];
		}

		$menus = array_map(static function (WP_Term $menu) use ($assigned): array {
			return [
				'id'        => (int) $menu->term_id,
				'name'      => $menu->name,
				'slug'      => $menu->slug,
				'count'     => (int) $menu->count,
				'locations' => array_keys(array_filter($assigned, static function ($id) use ($menu): bool {
					return (int) $id === (int) $menu->term_id;
				})),
			];
		}, wp_get_nav_menus());

		return [
			'menus'      => $menus,
			'locations'  => $locations,
			'block_theme' => wp_is_block_theme(),
		];
	}

	/**
	 * Returns a menu's items.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeGet($input = null): array
	{
		$menu = $this->findMenu(AbilityHelper::toArray($input)['menu'] ?? '');

		if (! $menu) {
			return AbilityHelper::fail(__('Menu not found. Use list-menus to see the menus.', 'agent-mod'));
		}

		$items = array_map([$this, 'formatItem'], (array) wp_get_nav_menu_items($menu->term_id, ['post_status' => 'any']));

		return ['success' => true, 'menu' => ['id' => (int) $menu->term_id, 'name' => $menu->name], 'items' => $items];
	}

	/**
	 * Creates a menu.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeCreate($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$name  = sanitize_text_field((string) ($input['name'] ?? ''));

		if ('' === $name) {
			return AbilityHelper::fail(__('name must not be empty.', 'agent-mod'));
		}

		$id = wp_create_nav_menu($name);

		if (is_wp_error($id)) {
			return AbilityHelper::fail($id);
		}

		$result = ['success' => true, 'menu_id' => (int) $id, 'name' => $name];

		if (! empty($input['location'])) {
			$assigned = $this->assign((string) $input['location'], (int) $id);

			if (is_string($assigned)) {
				$result['warning'] = $assigned;
			} else {
				$result['location'] = sanitize_key((string) $input['location']);
			}
		}

		return $result;
	}

	/**
	 * Adds an item to a menu.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeAddItem($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$menu  = $this->findMenu($input['menu'] ?? '');

		if (! $menu) {
			return AbilityHelper::fail(__('Menu not found. Use list-menus to see the menus.', 'agent-mod'));
		}

		$args = $this->itemArgs($input, []);

		if (is_string($args)) {
			return AbilityHelper::fail($args);
		}

		$args['menu-item-status'] = 'publish';

		$id = wp_update_nav_menu_item($menu->term_id, 0, wp_slash($args));

		if (is_wp_error($id)) {
			return AbilityHelper::fail($id);
		}

		return ['success' => true, 'item' => $this->formatItem(wp_setup_nav_menu_item(get_post($id)))];
	}

	/**
	 * Updates a menu item.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeUpdateItem($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$item  = $this->findItem($input['item_id'] ?? 0);

		if (is_string($item)) {
			return AbilityHelper::fail($item);
		}

		// wp_update_nav_menu_item() overwrites every field, so start from the
		// item's current values.
		$current = [
			'menu-item-object-id' => (int) $item->object_id,
			'menu-item-object'    => $item->object,
			'menu-item-type'      => $item->type,
			'menu-item-title'     => $item->post_title,
			'menu-item-url'       => $item->url,
			'menu-item-parent-id' => (int) $item->menu_item_parent,
			'menu-item-position'  => (int) $item->menu_order,
			'menu-item-target'    => $item->target,
			'menu-item-classes'   => implode(' ', (array) $item->classes),
			'menu-item-xfn'       => $item->xfn,
			'menu-item-attr-title' => $item->attr_title,
			'menu-item-description' => $item->description,
			'menu-item-status'    => $item->post_status,
		];

		$args = $this->itemArgs($input, $current);

		if (is_string($args)) {
			return AbilityHelper::fail($args);
		}

		$menus = wp_get_object_terms($item->ID, 'nav_menu', ['fields' => 'ids']);
		$menu  = is_array($menus) && $menus ? (int) $menus[0] : 0;
		$id    = wp_update_nav_menu_item($menu, $item->ID, wp_slash($args));

		if (is_wp_error($id)) {
			return AbilityHelper::fail($id);
		}

		return ['success' => true, 'item' => $this->formatItem(wp_setup_nav_menu_item(get_post($id)))];
	}

	/**
	 * Deletes a menu item.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeDeleteItem($input = null): array
	{
		$item = $this->findItem(AbilityHelper::toArray($input)['item_id'] ?? 0);

		if (is_string($item)) {
			return AbilityHelper::fail($item);
		}

		if (! wp_delete_post($item->ID, true)) {
			return AbilityHelper::fail(__('WordPress could not delete the menu item.', 'agent-mod'));
		}

		/* translators: %s: menu item title */
		return ['success' => true, 'item_id' => $item->ID, 'message' => sprintf(__('Removed "%s" from the menu.', 'agent-mod'), $item->title)];
	}

	/**
	 * Assigns a menu to a location.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeAssignLocation($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$menu  = (string) ($input['menu'] ?? '');
		$id    = 0;

		if ('0' !== $menu) {
			$found = $this->findMenu($menu);

			if (! $found) {
				return AbilityHelper::fail(__('Menu not found. Use list-menus to see the menus.', 'agent-mod'));
			}

			$id = (int) $found->term_id;
		}

		$assigned = $this->assign((string) ($input['location'] ?? ''), $id);

		if (is_string($assigned)) {
			return AbilityHelper::fail($assigned);
		}

		return ['success' => true, 'location' => sanitize_key((string) $input['location']), 'menu_id' => $id];
	}

	/**
	 * Builds wp_update_nav_menu_item() arguments from the input.
	 *
	 * @param array<string, mixed> $input   Ability input.
	 * @param array<string, mixed> $current Current values, empty for a new item.
	 *
	 * @return array<string, mixed>|string Arguments, or an error message.
	 * @since 1.4.0
	 */
	private function itemArgs(array $input, array $current)
	{
		$args = $current;

		if (! empty($input['object_type'])) {
			$type     = sanitize_key((string) $input['object_type']);
			$objectId = absint($input['object_id'] ?? 0);

			if (post_type_exists($type)) {
				if (! get_post($objectId)) {
					return __('object_id is not a post of that type.', 'agent-mod');
				}
				$args['menu-item-type'] = 'post_type';
			} elseif (taxonomy_exists($type)) {
				if (! get_term($objectId, $type) instanceof WP_Term) {
					return __('object_id is not a term of that taxonomy.', 'agent-mod');
				}
				$args['menu-item-type'] = 'taxonomy';
			} else {
				return __('object_type must be a post type or taxonomy slug.', 'agent-mod');
			}

			$args['menu-item-object']    = $type;
			$args['menu-item-object-id'] = $objectId;
			unset($args['menu-item-url']);
		} elseif (isset($input['url'])) {
			$args['menu-item-type'] = 'custom';
			$args['menu-item-object'] = 'custom';
			$args['menu-item-url']  = esc_url_raw((string) $input['url']);
		} elseif (empty($current)) {
			return __('Give a url for a custom link, or object_type and object_id to link site content.', 'agent-mod');
		}

		if (isset($input['title'])) {
			$args['menu-item-title'] = sanitize_text_field((string) $input['title']);
		}

		if (isset($input['parent_id'])) {
			$args['menu-item-parent-id'] = absint($input['parent_id']);
		}

		if (isset($input['position'])) {
			$args['menu-item-position'] = max(1, (int) $input['position']);
		}

		return $args;
	}

	/**
	 * Assigns a menu ID to a theme location.
	 *
	 * @param string $location Location slug.
	 * @param int    $menuId   Menu ID, 0 to empty.
	 *
	 * @return true|string True, or an error message.
	 * @since 1.4.0
	 */
	private function assign(string $location, int $menuId)
	{
		$location = sanitize_key($location);

		if (! array_key_exists($location, get_registered_nav_menus())) {
			return __('This theme has no such menu location. Use list-menus to see the locations.', 'agent-mod');
		}

		$locations            = get_nav_menu_locations();
		$locations[$location] = $menuId;
		set_theme_mod('nav_menu_locations', $locations);

		return true;
	}

	/**
	 * Finds a menu by ID, slug or name.
	 *
	 * @param mixed $menu Menu reference.
	 *
	 * @return WP_Term|null
	 * @since 1.4.0
	 */
	private function findMenu($menu): ?WP_Term
	{
		$menu = trim((string) $menu);

		if ('' === $menu) {
			return null;
		}

		$found = wp_get_nav_menu_object(ctype_digit($menu) ? (int) $menu : $menu);

		return $found instanceof WP_Term ? $found : null;
	}

	/**
	 * Finds a menu item.
	 *
	 * @param mixed $id Item ID.
	 *
	 * @return WP_Post|string The set-up menu item, or an error message.
	 * @since 1.4.0
	 */
	private function findItem($id)
	{
		$post = get_post(absint($id));

		if (! $post || 'nav_menu_item' !== $post->post_type) {
			return __('Menu item not found. Use get-menu to find its ID.', 'agent-mod');
		}

		return wp_setup_nav_menu_item($post);
	}

	/**
	 * Formats a set-up menu item.
	 *
	 * @param object $item Menu item from wp_setup_nav_menu_item().
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	private function formatItem($item): array
	{
		return [
			'id'        => (int) $item->ID,
			'title'     => (string) $item->title,
			'url'       => (string) $item->url,
			'type'      => (string) $item->type,
			'object'    => (string) $item->object,
			'object_id' => (int) $item->object_id,
			'parent_id' => (int) $item->menu_item_parent,
			'position'  => (int) $item->menu_order,
			'target'    => (string) $item->target,
		];
	}
}
