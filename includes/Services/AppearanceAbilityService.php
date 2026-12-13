<?php

/**
 * Appearance ability service.
 *
 * Reads and changes the site's Additional CSS and the active theme's
 * Customizer settings (theme mods). Block themes keep most design settings in
 * global styles (get-global-styles / update-global-styles); these abilities
 * cover classic themes and the Additional CSS every theme supports.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.0
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;

defined('ABSPATH') || exit;

class AppearanceAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const CATEGORY = 'agent-mod';

	/**
	 * Theme mods with their own abilities or internal bookkeeping: never
	 * changed here, and left out of get-theme-mods.
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	private const RESERVED_MODS = ['nav_menu_locations', 'sidebars_widgets', 'custom_css_post_id'];

	/**
	 * Maximum Additional CSS size in bytes.
	 *
	 * @var int
	 * @since 1.4.0
	 */
	private const MAX_CSS_BYTES = 200000;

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
	 * Registers the appearance abilities.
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

		wp_register_ability('agent-mod/get-custom-css', [
			'label'               => __('Get Additional CSS', 'agent-mod'),
			'description'         => __('Returns the site\'s Additional CSS (Appearance > Customize > Additional CSS, or Styles > Additional CSS in block themes) for the active theme.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGetCss'],
			'permission_callback' => $canEdit,
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/update-custom-css', [
			'label'               => __('Update Additional CSS', 'agent-mod'),
			'description'         => __('Replaces the site\'s Additional CSS for the active theme. Send the whole stylesheet: read the current one with get-custom-css first and keep the rules that should stay. The previous CSS is kept as a revision.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpdateCss'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('edit_css');
			},
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['css'],
				'properties' => [
					'css' => ['type' => 'string', 'description' => __('The complete CSS.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/get-theme-mods', [
			'label'               => __('Get Theme Settings (Customizer)', 'agent-mod'),
			'description'         => __('Returns the active theme\'s saved Customizer settings (theme mods) such as logo, header image, colors and layout options, as name and value. Which settings exist depends on the theme.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGetMods'],
			'permission_callback' => $canEdit,
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/update-theme-mod', [
			'label'               => __('Update Theme Setting (Customizer)', 'agent-mod'),
			'description'         => __('Sets one Customizer setting (theme mod) of the active theme, e.g. a color or layout option seen in get-theme-mods. Use list-menus / assign-menu-location for menu locations and update-custom-css for CSS.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpdateMod'],
			'permission_callback' => $canEdit,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['name', 'value'],
				'properties' => [
					'name'  => ['type' => 'string', 'description' => __('Theme mod name.', 'agent-mod')],
					'value' => ['type' => 'string', 'description' => __('New value as text. "true" and "false" are saved as booleans, numbers as numbers.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(true),
		]);
	}

	/**
	 * Returns the Additional CSS.
	 *
	 * @param mixed $input Ability input (unused).
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeGetCss($input = null): array
	{
		return ['success' => true, 'theme' => get_stylesheet(), 'css' => wp_get_custom_css()];
	}

	/**
	 * Replaces the Additional CSS.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeUpdateCss($input = null): array
	{
		$css = (string) (AbilityHelper::toArray($input)['css'] ?? '');

		if (strlen($css) > self::MAX_CSS_BYTES) {
			return AbilityHelper::fail(__('The CSS is too large.', 'agent-mod'));
		}

		// The same check the Customizer runs: a closing style tag would let the
		// CSS break out of its <style> element.
		if (false !== stripos($css, '</style')) {
			return AbilityHelper::fail(__('The CSS must not contain "</style>".', 'agent-mod'));
		}

		$post = wp_update_custom_css_post($css);

		if (is_wp_error($post)) {
			return AbilityHelper::fail($post);
		}

		return ['success' => true, 'theme' => get_stylesheet(), 'bytes' => strlen($css)];
	}

	/**
	 * Returns the theme mods.
	 *
	 * @param mixed $input Ability input (unused).
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeGetMods($input = null): array
	{
		$mods = [];

		foreach ((array) get_theme_mods() as $name => $value) {
			if (in_array($name, self::RESERVED_MODS, true)) {
				continue;
			}

			$mods[] = ['name' => (string) $name, 'value' => is_scalar($value) || null === $value ? $value : wp_json_encode($value)];
		}

		return ['success' => true, 'theme' => get_stylesheet(), 'mods' => $mods];
	}

	/**
	 * Sets one theme mod.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeUpdateMod($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$name  = sanitize_key((string) ($input['name'] ?? ''));

		if ('' === $name || in_array($name, self::RESERVED_MODS, true)) {
			return AbilityHelper::fail(__('This theme setting cannot be changed here. Menu locations, widgets and CSS have their own abilities.', 'agent-mod'));
		}

		if (! array_key_exists('value', $input) || ! is_scalar($input['value'])) {
			return AbilityHelper::fail(__('value must be a string, number or boolean.', 'agent-mod'));
		}

		$value = $input['value'];

		if (is_string($value)) {
			$value = sanitize_text_field($value);

			if ('true' === $value || 'false' === $value) {
				$value = 'true' === $value;
			} elseif (is_numeric($value)) {
				$value = false === strpos($value, '.') ? (int) $value : (float) $value;
			}
		}

		$old = get_theme_mod($name);

		set_theme_mod($name, $value);

		return ['success' => true, 'name' => $name, 'value' => $value, 'previous' => is_scalar($old) || null === $old ? $old : wp_json_encode($old)];
	}
}
