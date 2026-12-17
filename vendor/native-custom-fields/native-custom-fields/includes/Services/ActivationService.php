<?php

/**
 * Activation service class for the plugin
 * @package NativeCustomFields
 * @subpackage Services
 * @since 1.0.0
 */

namespace NativeCustomFields\Services;

defined('ABSPATH') || exit;

class ActivationService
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

	public function activate(): void
	{
		// The post types are not registered during the activation request, so flush on the next one
		$this->rewriteRulesService->scheduleFlush();

		//Define custom activation hook
		do_action('native_custom_fields_activation');
	}
}
