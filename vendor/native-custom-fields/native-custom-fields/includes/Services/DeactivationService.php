<?php

/**
 * Deactivation service class for the plugin
 * @package NativeCustomFields
 * @subpackage Services
 * @since 1.0.0
 */

namespace NativeCustomFields\Services;

defined('ABSPATH') || exit;

class DeactivationService
{
	/**
	 * Rewrite rules service
	 *
	 * @var RewriteRulesService
	 * @since 1.4.9
	 */
	private RewriteRulesService $rewriteRulesService;

	public function __construct(RewriteRulesService $rewrite_rules_service)
	{
		$this->rewriteRulesService = $rewrite_rules_service;
	}

	public function deactivate(): void
	{
		// Drop the rules of the plugin's post types and taxonomies
		$this->rewriteRulesService->clearRewriteRules();

		//Define custom deactivation hook
		do_action('native_custom_fields_deactivation');
	}
}
