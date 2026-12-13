<?php

/**
 * Site health ability service.
 *
 * Runs the Site Health checks, reads the end of the PHP error log and runs a
 * scheduled (cron) event on demand, so an agent can answer "why is the site
 * slow / broken" from the site itself.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.0
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use WP_Site_Health;

defined('ABSPATH') || exit;

class SiteHealthAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const CATEGORY = 'agent-mod-site';

	/**
	 * Default and maximum number of log lines returned.
	 *
	 * @var int[]
	 * @since 1.4.0
	 */
	private const LOG_LINES = ['default' => 50, 'max' => 300];

	/**
	 * Bytes read from the end of the log file at most.
	 *
	 * @var int
	 * @since 1.4.0
	 */
	private const LOG_TAIL_BYTES = 262144;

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
	 * Registers the site health abilities.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability')) {
			return;
		}

		wp_register_ability('agent-mod/get-site-health', [
			'label'               => __('Run Site Health Checks', 'agent-mod'),
			'description'         => __('Runs the WordPress Site Health checks (Tools > Site Health) and returns each result as good, recommended or critical, with what to do about it: PHP and database versions, HTTPS, updates, persistent object cache, inactive plugins, debug mode and more. Checks that need a loopback request are reported from their last saved result.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeSiteHealth'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('view_site_health_checks');
			},
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'include_good' => ['type' => 'boolean', 'description' => __('Optional. true also returns the passed checks. Default false: only problems.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/get-error-log', [
			'label'               => __('Read PHP Error Log', 'agent-mod'),
			'description'         => __('Returns the last lines of the PHP error log (wp-content/debug.log when WP_DEBUG_LOG is on, otherwise the server\'s PHP error log), newest last. Use it to find out why a page shows an error or a feature stopped working.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeErrorLog'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('manage_options');
			},
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'lines'    => ['type' => 'integer', 'description' => __('Optional. Number of lines, default 50, at most 300.', 'agent-mod')],
					'contains' => ['type' => 'string', 'description' => __('Optional. Only lines containing this text, e.g. "Fatal" or a plugin folder name.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/run-cron-event', [
			'label'               => __('Run Scheduled Event Now', 'agent-mod'),
			'description'         => __('Runs the next occurrence of a scheduled (cron) event immediately, e.g. a stuck backup or newsletter job, and keeps its schedule. Find the hook name with get-cron-events.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeRunCron'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('manage_options');
			},
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['hook'],
				'properties' => [
					'hook' => ['type' => 'string', 'description' => __('Event hook name from get-cron-events.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);
	}

	/**
	 * Runs the direct Site Health tests.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeSiteHealth($input = null): array
	{
		$includeGood = ! empty(AbilityHelper::toArray($input)['include_good']);

		AbilityHelper::loadAdminIncludes();

		if (! class_exists('WP_Site_Health')) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		}

		$health  = WP_Site_Health::get_instance();
		$results = [];

		foreach ((array) ($health->get_tests()['direct'] ?? []) as $test) {
			$result = $this->runTest($health, $test['test'] ?? null);

			if (! is_array($result) || empty($result['status'])) {
				continue;
			}

			if (! $includeGood && 'good' === $result['status']) {
				continue;
			}

			$results[] = [
				'test'        => (string) ($result['test'] ?? ''),
				'status'      => (string) $result['status'],
				'label'       => wp_strip_all_tags((string) ($result['label'] ?? '')),
				'description' => AbilityHelper::preview((string) ($result['description'] ?? ''), 400),
				'action'      => AbilityHelper::preview((string) ($result['actions'] ?? ''), 200),
			];
		}

		$saved = json_decode((string) get_option('health-check-site-status-result', ''), true);

		return [
			'success'        => true,
			'results'        => $results,
			'last_full_scan' => is_array($saved) ? $saved : null,
			'note'           => __('last_full_scan counts good / recommended / critical results from the last time Tools > Site Health was opened, including loopback checks not run here.', 'agent-mod'),
		];
	}

	/**
	 * Returns the end of the PHP error log.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeErrorLog($input = null): array
	{
		$input    = AbilityHelper::toArray($input);
		$lines    = min(self::LOG_LINES['max'], max(1, (int) ($input['lines'] ?? self::LOG_LINES['default'])));
		$contains = (string) ($input['contains'] ?? '');
		$file     = $this->logFile();

		if (null === $file) {
			return AbilityHelper::fail(__('No readable PHP error log was found. Turn on WP_DEBUG and WP_DEBUG_LOG in wp-config.php to write one to wp-content/debug.log.', 'agent-mod'));
		}

		$size   = (int) filesize($file);
		$handle = fopen($file, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if (false === $handle) {
			return AbilityHelper::fail(__('The PHP error log could not be opened.', 'agent-mod'));
		}

		fseek($handle, max(0, $size - self::LOG_TAIL_BYTES));
		$tail = (string) stream_get_contents($handle);
		fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$rows = preg_split('/\r\n|\r|\n/', $tail) ?: [];

		if ($size > self::LOG_TAIL_BYTES) {
			array_shift($rows); // First line is probably cut.
		}

		$rows = array_values(array_filter($rows, static function ($row) use ($contains): bool {
			return '' !== trim($row) && ('' === $contains || false !== stripos($row, $contains));
		}));

		return [
			'success'    => true,
			'file'       => str_replace(wp_normalize_path(ABSPATH), '', wp_normalize_path($file)),
			'size_bytes' => $size,
			'modified'   => gmdate('c', (int) filemtime($file)),
			'lines'      => array_slice($rows, -$lines),
		];
	}

	/**
	 * Runs a cron event now and keeps its schedule.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeRunCron($input = null): array
	{
		$hook = sanitize_text_field((string) (AbilityHelper::toArray($input)['hook'] ?? ''));

		foreach ((array) _get_cron_array() as $timestamp => $events) {
			if (empty($events[$hook])) {
				continue;
			}

			$event = reset($events[$hook]);
			$args  = (array) ($event['args'] ?? []);

			// Same order as WP-CLI's `wp cron event run`: move the schedule on
			// first, so a slow or failing callback cannot run twice.
			if (! empty($event['schedule'])) {
				wp_reschedule_event($timestamp, $event['schedule'], $hook, $args);
			}

			wp_unschedule_event($timestamp, $hook, $args);

			$start = microtime(true);
			do_action_ref_array($hook, $args); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound

			return [
				'success'     => true,
				'hook'        => $hook,
				'recurring'   => ! empty($event['schedule']),
				'duration_ms' => (int) round((microtime(true) - $start) * 1000),
				'next_run'    => ($next = wp_next_scheduled($hook, $args)) ? gmdate('c', $next) : null,
			];
		}

		return AbilityHelper::fail(__('No scheduled event with this hook name. Use get-cron-events to see the events.', 'agent-mod'));
	}

	/**
	 * Runs one direct Site Health test.
	 *
	 * @param WP_Site_Health $health Site Health instance.
	 * @param mixed          $test   Test callback or method name suffix.
	 *
	 * @return mixed
	 * @since 1.4.0
	 */
	private function runTest(WP_Site_Health $health, $test)
	{
		if (is_string($test) && method_exists($health, 'get_test_' . $test)) {
			return call_user_func([$health, 'get_test_' . $test]);
		}

		if (is_callable($test)) {
			return call_user_func($test);
		}

		return null;
	}

	/**
	 * Path of the readable PHP error log, or null.
	 *
	 * @return string|null
	 * @since 1.4.0
	 */
	private function logFile(): ?string
	{
		$candidates = [];

		if (defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
			$candidates[] = is_string(WP_DEBUG_LOG) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
		}

		$candidates[] = (string) ini_get('error_log');

		foreach ($candidates as $file) {
			if ('' !== $file && @is_file($file) && is_readable($file)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.
				return $file;
			}
		}

		return null;
	}
}
