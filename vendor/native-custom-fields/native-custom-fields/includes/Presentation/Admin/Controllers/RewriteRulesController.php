<?php

/**
 * RewriteRulesController class
 * Flushes the rewrite rules after the post types and taxonomies are registered, only when their configuration changed
 *
 * @package NativeCustomFields
 * @subpackage Presentation\Admin\Controllers
 * @since 1.4.9
 */

namespace NativeCustomFields\Presentation\Admin\Controllers;

use NativeCustomFields\Services\RewriteRulesService;

defined('ABSPATH') || exit;

class RewriteRulesController
{
	/**
	 * Inject RewriteRulesService
	 *
	 * @var RewriteRulesService
	 * @since 1.4.9
	 */
	private RewriteRulesService $rewriteRulesService;

	public function __construct(RewriteRulesService $rewrite_rules_service)
	{
		$this->rewriteRulesService = $rewrite_rules_service;

		// wp_loaded runs after every init callback, so all post types and taxonomies are registered by then.
		add_action('wp_loaded', [$this->rewriteRulesService, 'flushRewriteRulesIfChanged']);
	}
}
