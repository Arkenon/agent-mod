<?php

/**
 * Shared helpers for ability services.
 *
 * Input normalization, internal REST requests (so abilities built on a core
 * REST controller inherit its validation and capability checks), annotation
 * presets and error results.
 *
 * @package AgentMod
 * @subpackage Common
 * @since 1.4.0
 */

namespace AgentMod\Common;

use WP_Error;
use WP_REST_Request;

defined('ABSPATH') || exit;

final class AbilityHelper
{
	/**
	 * Normalizes ability input to an array.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public static function toArray($input): array
	{
		if (is_array($input)) {
			return $input;
		}

		if (is_object($input)) {
			return (array) $input;
		}

		return [];
	}

	/**
	 * Standard failure result.
	 *
	 * @param string|WP_Error $error Error message or WP_Error.
	 *
	 * @return array{success: false, error: string}
	 * @since 1.4.0
	 */
	public static function fail($error): array
	{
		return [
			'success' => false,
			'error'   => $error instanceof WP_Error ? $error->get_error_message() : (string) $error,
		];
	}

	/**
	 * Meta for a read-only ability.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public static function readMeta(): array
	{
		return [
			'annotations'  => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
			'show_in_rest' => true,
		];
	}

	/**
	 * Meta for a write ability.
	 *
	 * @param bool $destructive Whether it removes or overwrites data.
	 * @param bool $openWorld   Whether it reaches outside the site.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public static function writeMeta(bool $destructive = false, bool $openWorld = false): array
	{
		$annotations = ['readonly' => false, 'destructive' => $destructive, 'idempotent' => false];

		if ($openWorld) {
			$annotations['open_world'] = true;
		}

		return [
			'annotations'  => $annotations,
			'show_in_rest' => true,
		];
	}

	/**
	 * Runs an internal REST request as the current user.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route, e.g. "/wp/v2/widgets".
	 * @param array<string, mixed> $params Query (GET/DELETE) or body parameters.
	 *
	 * @return mixed|WP_Error The response data, or the error the route returned.
	 * @since 1.4.0
	 */
	public static function rest(string $method, string $route, array $params = [])
	{
		$request = new WP_REST_Request($method, $route);

		if (in_array($method, ['GET', 'DELETE'], true)) {
			$request->set_query_params($params);
		} else {
			$request->set_body_params($params);
		}

		$response = rest_do_request($request);

		if ($response->is_error()) {
			return $response->as_error();
		}

		return $response->get_data();
	}

	/**
	 * Plain-text preview of HTML.
	 *
	 * @param string $html   HTML.
	 * @param int    $length Maximum characters.
	 *
	 * @return string
	 * @since 1.4.0
	 */
	public static function preview(string $html, int $length = 120): string
	{
		$text = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($html)));

		return mb_strlen($text) > $length ? mb_substr($text, 0, $length) . '…' : $text;
	}

	/**
	 * Loads the wp-admin includes the media and site health abilities need.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public static function loadAdminIncludes(): void
	{
		foreach (['file.php', 'media.php', 'image.php', 'misc.php', 'update.php', 'plugin.php'] as $file) {
			require_once ABSPATH . 'wp-admin/includes/' . $file;
		}
	}
}
