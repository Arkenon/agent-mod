<?php

/**
 * Rewrite rules service
 * Flushes the rewrite rules only when the post type or taxonomy configuration changes,
 * instead of on every request.
 *
 * @package NativeCustomFields
 * @subpackage Services
 * @since 1.4.9
 */

namespace NativeCustomFields\Services;

use NativeCustomFields\Repositories\OptionRepository;

defined('ABSPATH') || exit;

class RewriteRulesService
{
	/**
	 * Option that stores the signature of the configuration the rewrite rules were last built from
	 *
	 * @var string
	 * @since 1.4.9
	 */
	public const SIGNATURE_OPTION = 'native_custom_fields_rewrite_rules_signature';

	/**
	 * Post meta service
	 *
	 * @var PostMetaService
	 * @since 1.4.9
	 */
	private PostMetaService $postMetaService;

	/**
	 * Term meta service
	 *
	 * @var TermMetaService
	 * @since 1.4.9
	 */
	private TermMetaService $termMetaService;

	/**
	 * Option repository
	 *
	 * @var OptionRepository
	 * @since 1.4.9
	 */
	private OptionRepository $optionRepository;

	public function __construct(
		PostMetaService $post_meta_service,
		TermMetaService $term_meta_service,
		OptionRepository $option_repository
	) {
		$this->postMetaService  = $post_meta_service;
		$this->termMetaService  = $term_meta_service;
		$this->optionRepository = $option_repository;
	}

	/**
	 * Flush the rewrite rules when the post type or taxonomy configuration has changed
	 * since the last flush. Covers the builder, import, abilities and PHP filters alike,
	 * because the signature is built from the filtered configurations.
	 *
	 * @return void
	 * @since 1.4.9
	 */
	public function flushRewriteRulesIfChanged(): void
	{
		$signature = $this->getConfigurationSignature();

		if ($this->optionRepository->getOption(self::SIGNATURE_OPTION, '') === $signature) {
			return;
		}

		flush_rewrite_rules(false);

		$this->optionRepository->updateOption(self::SIGNATURE_OPTION, $signature);
	}

	/**
	 * Forget the stored signature, so the rewrite rules are flushed on the next request
	 * Used on plugin activation
	 *
	 * @return void
	 * @since 1.4.9
	 */
	public function scheduleFlush(): void
	{
		$this->optionRepository->deleteOption(self::SIGNATURE_OPTION);
	}

	/**
	 * Remove the rewrite rules of the plugin's post types and taxonomies
	 * Used on plugin deactivation: they are still registered during this request, so the rules
	 * are deleted and WordPress rebuilds them without them on the next request.
	 *
	 * @return void
	 * @since 1.4.9
	 */
	public function clearRewriteRules(): void
	{
		$this->optionRepository->deleteOption(self::SIGNATURE_OPTION);
		$this->optionRepository->deleteOption('rewrite_rules');
	}

	/**
	 * Build a signature of the filtered post type and taxonomy configurations
	 *
	 * @return string
	 * @since 1.4.9
	 */
	private function getConfigurationSignature(): string
	{
		$configurations = [
			'post_types' => $this->postMetaService->getPostTypesConfigurationsFiltered(),
			'taxonomies' => $this->termMetaService->getTaxonomyConfigurationsFiltered(),
		];

		return md5((string) wp_json_encode($configurations));
	}
}
