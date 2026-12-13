<?php

/**
 * Main plugin class
 * Runs on plugins_loaded action
 * @package AgentMod
 * @since 1.0.0
 */

namespace AgentMod;

use DI\DependencyException;
use DI\NotFoundException;
use Exception;
use AgentMod\Services\AbilityRegistrarService;
use AgentMod\Services\AgentsApiBridgeService;
use AgentMod\Services\AskUserAbilityService;
use AgentMod\Services\FindAbilitiesAbilityService;
use AgentMod\Common\DI;
use AgentMod\Presentation\ControllerInit;
use AgentMod\Services\LibraryService;
use AgentMod\Services\Mcp\McpAbilityPolicyService;
use AgentMod\Services\Mcp\McpBootstrap;
use AgentMod\Services\Mcp\McpServerService;
use AgentMod\Services\Mcp\McpToolSearchService;
use AgentMod\Services\NavigationAbilityService;
use AgentMod\Services\SettingsService;
use AgentMod\Services\SiteManagementAbilityService;
use AgentMod\Services\TaxonomyAbilityService;
use AgentMod\Services\AppearanceAbilityService;
use AgentMod\Services\BlockEditAbilityService;
use AgentMod\Services\ClassicMenuAbilityService;
use AgentMod\Services\CommentAbilityService;
use AgentMod\Services\MediaAbilityService;
use AgentMod\Services\MetaAbilityService;
use AgentMod\Services\AcfAbilityService;
use AgentMod\Services\RedirectionAbilityService;
use AgentMod\Services\ContactFormAbilityService;
use AgentMod\Services\WooCommerceAbilityService;
use AgentMod\Services\PostLifecycleAbilityService;
use AgentMod\Services\SiteHealthAbilityService;
use AgentMod\Services\WidgetAbilityService;

defined('ABSPATH') || exit;

final class App
{

	/**
	 * List of services to be initialized
	 * @var array
	 * @since 1.0.0
	 */
	private array $services = [
		AbilityRegistrarService::class,
		SiteManagementAbilityService::class,
		TaxonomyAbilityService::class,
		NavigationAbilityService::class,
		MediaAbilityService::class,
		CommentAbilityService::class,
		PostLifecycleAbilityService::class,
		BlockEditAbilityService::class,
		ClassicMenuAbilityService::class,
		WidgetAbilityService::class,
		AppearanceAbilityService::class,
		SiteHealthAbilityService::class,
		MetaAbilityService::class,
		AcfAbilityService::class,
		RedirectionAbilityService::class,
		ContactFormAbilityService::class,
		WooCommerceAbilityService::class,
		AskUserAbilityService::class,
		FindAbilitiesAbilityService::class,
		AgentsApiBridgeService::class,
		LibraryService::class,
		SettingsService::class,
		McpAbilityPolicyService::class,
		McpBootstrap::class,
		McpServerService::class,
		McpToolSearchService::class,
	];

	/**
	 * Include Presentation layer base class - ControllerInit.php
	 * Contains all controllers
	 * @var array
	 * @since 1.0.0
	 */
	private array $controllers = [
		ControllerInit::class
	];

	public function __construct()
    {
    }

	/**
	 * Run all services and controllers
	 * @return void
	 * @since 1.0.0
	 */
	public function run(): void
	{
		//Define a hook runs before initializing the plugin
		do_action('agent_mod_before_init');

		// Load all services
		add_action('plugins_loaded', [$this, 'initPluginServices']);

		//Load all controllers
		add_action('init', [$this, 'initPluginControllers'], 5);

		//Define a hook runs after initializing the plugin
		do_action('agent_mod_after_init');
	}

	/**
	 * Initialize all services and controllers
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @throws Exception
	 * @since 1.0.0
	 */
	public function initPluginServices(): void
	{
		$this->services = apply_filters('agent_mod_services', $this->services);

		foreach ($this->services as $service) {
			DI::container()->get($service);
		}
	}

	/**
	 * Initialize all controllers
	 * @throws Exception
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @since 1.0.0
	 */
	public function initPluginControllers(): void
	{
		//Initialize all controllers
        foreach ( $this->controllers as $controller ) {
            DI::container()->get( $controller );
        }
	}
}