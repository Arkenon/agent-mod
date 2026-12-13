<?php
/**
 * Purges the page caches of the common caching plugins.
 *
 * @package AgentMod
 * @subpackage Services\SiteManagement
 * @since x.x.x
 */

namespace AgentMod\Services\SiteManagement;

defined('ABSPATH') || exit;

use Throwable;

/**
 * Class PageCachePurger
 *
 * Each supported caching plugin is detected by its public API (function,
 * class or action) and purged through that API, the same way its own
 * "Clear cache" button does. Plugins that are not active are skipped.
 *
 * @package AgentMod
 * @subpackage Services\SiteManagement
 * @since x.x.x
 */
final class PageCachePurger
{
	/**
	 * Names of the active caching plugins AgentMod can purge.
	 *
	 * @return string[]
	 * @since x.x.x
	 */
	public static function detected(): array
	{
		$names = [];

		foreach (self::purgers() as $name => $purger) {
			if ($purger['detect']()) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * Purges every detected page cache.
	 *
	 * @return array{purged: string[], failed: array<string, string>}
	 * @since x.x.x
	 */
	public static function purgeAll(): array
	{
		$purged = [];
		$failed = [];

		foreach (self::purgers() as $name => $purger) {
			if (! $purger['detect']()) {
				continue;
			}

			try {
				$purger['purge']();
				$purged[] = $name;
			} catch (Throwable $e) {
				$failed[$name] = $e->getMessage();
			}
		}

		return ['purged' => $purged, 'failed' => $failed];
	}

	/**
	 * Supported plugins: detection and purge callbacks.
	 *
	 * @return array<string, array{detect: callable, purge: callable}>
	 * @since x.x.x
	 */
	private static function purgers(): array
	{
		$purgers = [
			'WP Rocket'         => [
				'detect' => static fn(): bool => function_exists('rocket_clean_domain'),
				'purge'  => static function (): void {
					rocket_clean_domain();
					if (function_exists('rocket_clean_minify')) {
						rocket_clean_minify();
					}
				},
			],
			'LiteSpeed Cache'   => [
				'detect' => static fn(): bool => defined('LSCWP_V') || class_exists('\LiteSpeed\Purge'),
				'purge'  => static function (): void {
					do_action('litespeed_purge_all');
				},
			],
			'W3 Total Cache'    => [
				'detect' => static fn(): bool => function_exists('w3tc_flush_all'),
				'purge'  => static function (): void {
					w3tc_flush_all();
				},
			],
			'WP Super Cache'    => [
				'detect' => static fn(): bool => function_exists('wp_cache_clear_cache'),
				'purge'  => static function (): void {
					wp_cache_clear_cache();
				},
			],
			'WP Fastest Cache'  => [
				'detect' => static fn(): bool => isset($GLOBALS['wp_fastest_cache']) && is_object($GLOBALS['wp_fastest_cache']) && method_exists($GLOBALS['wp_fastest_cache'], 'deleteCache'),
				'purge'  => static function (): void {
					$GLOBALS['wp_fastest_cache']->deleteCache(true);
				},
			],
			'SiteGround Speed Optimizer' => [
				'detect' => static fn(): bool => function_exists('sg_cachepress_purge_cache'),
				'purge'  => static function (): void {
					sg_cachepress_purge_cache();
				},
			],
			'WP-Optimize'       => [
				'detect' => static fn(): bool => function_exists('WP_Optimize') && is_object(WP_Optimize()) && method_exists(WP_Optimize(), 'get_page_cache'),
				'purge'  => static function (): void {
					WP_Optimize()->get_page_cache()->purge();
				},
			],
			'Breeze'            => [
				'detect' => static fn(): bool => defined('BREEZE_VERSION'),
				'purge'  => static function (): void {
					do_action('breeze_clear_all_cache');
				},
			],
			'Cache Enabler'     => [
				'detect' => static fn(): bool => class_exists('\Cache_Enabler'),
				'purge'  => static function (): void {
					do_action('cache_enabler_clear_complete_cache');
				},
			],
			'Hummingbird'       => [
				'detect' => static fn(): bool => class_exists('\Hummingbird\WP_Hummingbird') || defined('WPHB_VERSION'),
				'purge'  => static function (): void {
					do_action('wphb_clear_page_cache');
				},
			],
			'Nginx Helper'      => [
				'detect' => static fn(): bool => class_exists('\Nginx_Helper') || defined('NGINX_HELPER_BASENAME'),
				'purge'  => static function (): void {
					do_action('rt_nginx_helper_purge_all');
				},
			],
			'Autoptimize'       => [
				'detect' => static fn(): bool => class_exists('\autoptimizeCache') && method_exists('\autoptimizeCache', 'clearall'),
				'purge'  => static function (): void {
					\autoptimizeCache::clearall();
				},
			],
		];

		/**
		 * Filters the page cache purgers used by agent-mod/flush-caches.
		 *
		 * @since x.x.x
		 *
		 * @param array<string, array{detect: callable, purge: callable}> $purgers Keyed by plugin name.
		 */
		return (array) apply_filters('agent_mod_page_cache_purgers', $purgers);
	}
}
