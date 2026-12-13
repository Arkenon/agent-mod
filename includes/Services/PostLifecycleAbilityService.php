<?php

/**
 * Post lifecycle and revision ability service.
 *
 * Moves posts to the trash and back, deletes trashed posts, duplicates a post
 * as a draft, lists the post types, and reads and restores revisions. Every
 * call checks the per-post capability (edit_post, delete_post), so the agent
 * can only touch what the user could touch in wp-admin.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.0
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use WP_Post;

defined('ABSPATH') || exit;

class PostLifecycleAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const CATEGORY = 'agent-mod';

	/**
	 * Post types these abilities refuse: they have their own abilities or are
	 * internal.
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	private const EXCLUDED_TYPES = ['attachment', 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles'];

	/**
	 * Protected meta keys duplicate-post copies; every other protected key is
	 * left out so editor locks and plugin internals are not cloned.
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	private const COPIED_PROTECTED_META = ['_thumbnail_id', '_wp_page_template'];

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
	 * Registers the lifecycle and revision abilities.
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
			return current_user_can('edit_posts');
		};

		$postIdSchema = [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id' => ['type' => 'integer', 'description' => __('Post or page ID.', 'agent-mod')],
			],
		];

		wp_register_ability('agent-mod/list-post-types', [
			'label'               => __('List Post Types', 'agent-mod'),
			'description'         => __('Lists the content types on this site (posts, pages and custom post types such as products or events) with their slug, label, whether they are hierarchical, the features they support, their taxonomies and how many items they hold. Use the slug as post_type in list-posts, create-post and update-post.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeListPostTypes'],
			'permission_callback' => $canEdit,
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/duplicate-post', [
			'label'               => __('Duplicate Post as Draft', 'agent-mod'),
			'description'         => __('Copies a post or page into a new draft: title, content, excerpt, featured image, page template, categories, tags and public custom fields. The original is not changed. Use it to rework a published page safely: edit the copy, then publish it when the user approves.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeDuplicate'],
			'permission_callback' => $canEdit,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['post_id'],
				'properties' => [
					'post_id' => ['type' => 'integer', 'description' => __('ID of the post to copy.', 'agent-mod')],
					'title'   => ['type' => 'string', 'description' => __('Optional. Title of the copy. Defaults to the original title followed by "(Copy)".', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/trash-post', [
			'label'               => __('Move Post to Trash', 'agent-mod'),
			'description'         => __('Moves a post or page to the trash, which takes it off the site. It can be brought back with restore-post; WordPress empties the trash after 30 days.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeTrash'],
			'permission_callback' => $canEdit,
			'input_schema'        => $postIdSchema,
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/restore-post', [
			'label'               => __('Restore Post from Trash', 'agent-mod'),
			'description'         => __('Brings a trashed post or page back. WordPress restores it as a draft, so publish it again with update-post if it should be live.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeRestore'],
			'permission_callback' => $canEdit,
			'input_schema'        => $postIdSchema,
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/delete-post', [
			'label'               => __('Delete Post Permanently', 'agent-mod'),
			'description'         => __('Permanently deletes a post or page that is already in the trash, with its revisions and custom fields. This cannot be undone. A post that is not in the trash must be moved there with trash-post first.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeDelete'],
			'permission_callback' => $canEdit,
			'input_schema'        => $postIdSchema,
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/list-revisions', [
			'label'               => __('List Revisions', 'agent-mod'),
			'description'         => __('Lists the saved revisions of a post or page, newest first, with revision ID, date, author and the title and opening text of each. Use it to see how a page looked before a change, or to find the revision to restore.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeListRevisions'],
			'permission_callback' => $canEdit,
			'input_schema'        => $postIdSchema,
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/get-revision', [
			'label'               => __('Get Revision', 'agent-mod'),
			'description'         => __('Returns the full title, content and excerpt saved in one revision, and whether each differs from the current post.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGetRevision'],
			'permission_callback' => $canEdit,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['revision_id'],
				'properties' => [
					'revision_id' => ['type' => 'integer', 'description' => __('Revision ID from list-revisions.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/restore-revision', [
			'label'               => __('Restore Revision', 'agent-mod'),
			'description'         => __('Rolls a post or page back to a saved revision. The current version is kept as a new revision first, so the restore itself can be undone.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeRestoreRevision'],
			'permission_callback' => $canEdit,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['revision_id'],
				'properties' => [
					'revision_id' => ['type' => 'integer', 'description' => __('Revision ID from list-revisions.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(true),
		]);
	}

	/**
	 * Lists content post types.
	 *
	 * @param mixed $input Ability input (unused).
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeListPostTypes($input = null): array
	{
		$types = [];

		foreach (get_post_types(['show_ui' => true], 'objects') as $type) {
			if (in_array($type->name, self::EXCLUDED_TYPES, true) || 0 === strpos($type->name, 'wp_')) {
				continue;
			}

			$counts = (array) wp_count_posts($type->name);
			unset($counts['auto-draft']);

			$types[] = [
				'slug'         => $type->name,
				'label'        => $type->label,
				'hierarchical' => (bool) $type->hierarchical,
				'public'       => (bool) $type->public,
				'supports'     => array_keys(get_all_post_type_supports($type->name)),
				'taxonomies'   => get_object_taxonomies($type->name),
				'counts'       => array_map('intval', $counts),
			];
		}

		return ['post_types' => $types, 'total' => count($types)];
	}

	/**
	 * Copies a post into a new draft.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeDuplicate($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$post  = $this->findPost($input['post_id'] ?? 0);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		$type = get_post_type_object($post->post_type);

		if (! current_user_can('edit_post', $post->ID) || ! $type || ! current_user_can($type->cap->create_posts)) {
			return AbilityHelper::fail(__('You are not allowed to copy this post.', 'agent-mod'));
		}

		$title = isset($input['title']) && '' !== trim((string) $input['title'])
			? sanitize_text_field((string) $input['title'])
			/* translators: %s: original post title */
			: sprintf(__('%s (Copy)', 'agent-mod'), $post->post_title);

		$newId = wp_insert_post(wp_slash([
			'post_type'      => $post->post_type,
			'post_status'    => 'draft',
			'post_title'     => $title,
			'post_content'   => $post->post_content,
			'post_excerpt'   => $post->post_excerpt,
			'post_parent'    => $post->post_parent,
			'menu_order'     => $post->menu_order,
			'comment_status' => $post->comment_status,
			'ping_status'    => $post->ping_status,
			'post_author'    => get_current_user_id(),
		]), true);

		if (is_wp_error($newId)) {
			return AbilityHelper::fail($newId);
		}

		foreach (get_object_taxonomies($post->post_type) as $taxonomy) {
			$terms = wp_get_object_terms($post->ID, $taxonomy, ['fields' => 'ids']);

			if (! is_wp_error($terms) && $terms) {
				wp_set_object_terms($newId, $terms, $taxonomy);
			}
		}

		foreach ((array) get_post_meta($post->ID) as $key => $values) {
			if (is_protected_meta($key, 'post') && ! in_array($key, self::COPIED_PROTECTED_META, true)) {
				continue;
			}

			foreach ((array) $values as $value) {
				add_post_meta($newId, $key, wp_slash(maybe_unserialize($value)));
			}
		}

		return [
			'success'     => true,
			'post_id'     => (int) $newId,
			'source_id'   => $post->ID,
			'status'      => 'draft',
			'title'       => $title,
			'edit_url'    => (string) get_edit_post_link($newId, 'raw'),
			'preview_url' => (string) get_preview_post_link($newId),
		];
	}

	/**
	 * Moves a post to the trash.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeTrash($input = null): array
	{
		$post = $this->findPost(AbilityHelper::toArray($input)['post_id'] ?? 0);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		if (! current_user_can('delete_post', $post->ID)) {
			return AbilityHelper::fail(__('You are not allowed to trash this post.', 'agent-mod'));
		}

		if ((int) get_option('page_on_front') === $post->ID || (int) get_option('page_for_posts') === $post->ID) {
			return AbilityHelper::fail(__('This page is the site\'s front page or posts page. Choose another one under Settings > Reading before trashing it.', 'agent-mod'));
		}

		if (! wp_trash_post($post->ID)) {
			return AbilityHelper::fail(__('WordPress could not move this post to the trash.', 'agent-mod'));
		}

		/* translators: %s: post title */
		return ['success' => true, 'post_id' => $post->ID, 'message' => sprintf(__('Moved "%s" to the trash.', 'agent-mod'), $post->post_title)];
	}

	/**
	 * Restores a trashed post.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeRestore($input = null): array
	{
		$post = $this->findPost(AbilityHelper::toArray($input)['post_id'] ?? 0);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		if ('trash' !== $post->post_status) {
			return AbilityHelper::fail(__('This post is not in the trash.', 'agent-mod'));
		}

		if (! current_user_can('delete_post', $post->ID)) {
			return AbilityHelper::fail(__('You are not allowed to restore this post.', 'agent-mod'));
		}

		if (! wp_untrash_post($post->ID)) {
			return AbilityHelper::fail(__('WordPress could not restore this post.', 'agent-mod'));
		}

		return ['success' => true, 'post_id' => $post->ID, 'status' => get_post_status($post->ID)];
	}

	/**
	 * Permanently deletes a trashed post.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeDelete($input = null): array
	{
		$post = $this->findPost(AbilityHelper::toArray($input)['post_id'] ?? 0);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		if ('trash' !== $post->post_status) {
			return AbilityHelper::fail(__('Only posts in the trash can be deleted permanently. Move it to the trash with trash-post first.', 'agent-mod'));
		}

		if (! current_user_can('delete_post', $post->ID)) {
			return AbilityHelper::fail(__('You are not allowed to delete this post.', 'agent-mod'));
		}

		if (! wp_delete_post($post->ID, true)) {
			return AbilityHelper::fail(__('WordPress could not delete this post.', 'agent-mod'));
		}

		/* translators: %s: post title */
		return ['success' => true, 'post_id' => $post->ID, 'message' => sprintf(__('Permanently deleted "%s".', 'agent-mod'), $post->post_title)];
	}

	/**
	 * Lists a post's revisions.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeListRevisions($input = null): array
	{
		$post = $this->findPost(AbilityHelper::toArray($input)['post_id'] ?? 0);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		if (! current_user_can('edit_post', $post->ID)) {
			return AbilityHelper::fail(__('You are not allowed to see this post\'s revisions.', 'agent-mod'));
		}

		$revisions = [];

		foreach (wp_get_post_revisions($post->ID, ['posts_per_page' => 50]) as $revision) {
			$revisions[] = [
				'revision_id' => $revision->ID,
				'date'        => $revision->post_modified,
				'author'      => get_the_author_meta('display_name', (int) $revision->post_author),
				'autosave'    => wp_is_post_autosave($revision) ? true : false,
				'title'       => $revision->post_title,
				'preview'     => AbilityHelper::preview($revision->post_content),
			];
		}

		return ['success' => true, 'post_id' => $post->ID, 'revisions' => $revisions, 'total' => count($revisions)];
	}

	/**
	 * Returns one revision.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeGetRevision($input = null): array
	{
		$revision = $this->findRevision(AbilityHelper::toArray($input));

		if (is_string($revision)) {
			return AbilityHelper::fail($revision);
		}

		$parent = get_post($revision->post_parent);

		return [
			'success'          => true,
			'revision_id'      => $revision->ID,
			'post_id'          => (int) $revision->post_parent,
			'date'             => $revision->post_modified,
			'title'            => $revision->post_title,
			'content'          => $revision->post_content,
			'excerpt'          => $revision->post_excerpt,
			'title_changed'    => $parent ? $parent->post_title !== $revision->post_title : null,
			'content_changed'  => $parent ? $parent->post_content !== $revision->post_content : null,
			'excerpt_changed'  => $parent ? $parent->post_excerpt !== $revision->post_excerpt : null,
		];
	}

	/**
	 * Restores a revision.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeRestoreRevision($input = null): array
	{
		$revision = $this->findRevision(AbilityHelper::toArray($input));

		if (is_string($revision)) {
			return AbilityHelper::fail($revision);
		}

		$restored = wp_restore_post_revision($revision->ID);

		if (! $restored || is_wp_error($restored)) {
			return AbilityHelper::fail(is_wp_error($restored) ? $restored : __('WordPress could not restore this revision.', 'agent-mod'));
		}

		return ['success' => true, 'post_id' => (int) $restored, 'revision_id' => $revision->ID];
	}

	/**
	 * Finds a content post by ID.
	 *
	 * @param mixed $id Post ID.
	 *
	 * @return WP_Post|string The post, or an error message.
	 * @since 1.4.0
	 */
	private function findPost($id)
	{
		$post = get_post(absint($id));

		if (! $post || in_array($post->post_type, self::EXCLUDED_TYPES, true)) {
			return __('Post not found. Use list-posts to find its ID.', 'agent-mod');
		}

		return $post;
	}

	/**
	 * Finds a revision the current user may read through its parent.
	 *
	 * @param array<string, mixed> $input Ability input.
	 *
	 * @return WP_Post|string The revision, or an error message.
	 * @since 1.4.0
	 */
	private function findRevision(array $input)
	{
		// wp_get_post_revision() takes its argument by reference.
		$revisionId = absint($input['revision_id'] ?? 0);
		$revision   = wp_get_post_revision($revisionId);

		if (! $revision instanceof WP_Post) {
			return __('Revision not found. Use list-revisions to find its ID.', 'agent-mod');
		}

		if (! current_user_can('edit_post', $revision->post_parent)) {
			return __('You are not allowed to work with this post\'s revisions.', 'agent-mod');
		}

		return $revision;
	}
}
