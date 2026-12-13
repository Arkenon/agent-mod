<?php

/**
 * Media library ability service.
 *
 * Lists, reads, uploads (from a URL), edits and deletes media library items
 * and sets featured images. Uploads go through media_handle_sideload(), so the
 * site's allowed file types, size limits and image sub-sizes apply as they do
 * for an upload in wp-admin.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.0
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use WP_Post;

defined('ABSPATH') || exit;

class MediaAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const CATEGORY = 'agent-mod';

	/**
	 * Settings service, used for result limits.
	 *
	 * @var SettingsService
	 * @since 1.4.0
	 */
	private SettingsService $settings;

	/**
	 * Constructor. Binds the abilities API hook.
	 *
	 * @param SettingsService $settings Settings service.
	 *
	 * @since 1.4.0
	 */
	public function __construct(SettingsService $settings)
	{
		$this->settings = $settings;

		add_action('wp_abilities_api_init', [$this, 'registerAbilities']);
	}

	/**
	 * Registers the media abilities.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability')) {
			return;
		}

		$canUpload = static function ($input = null): bool {
			return current_user_can('upload_files');
		};

		wp_register_ability('agent-mod/list-media', [
			'label'               => __('List Media', 'agent-mod'),
			'description'         => __('Lists media library items (images, videos, audio, documents) with ID, title, URL, file type, alt text, caption and size. Filter by type, keyword, the post they are attached to, or unattached files. Use it to find an existing image before uploading a new one, or to find images that have no alt text.', 'agent-mod') . ' ' . $this->settings->getSearchLimitHint(),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeList'],
			'permission_callback' => $canUpload,
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'type'        => ['type' => 'string', 'description' => __('Optional. "image", "video", "audio", "application" (documents) or a full MIME type such as "image/png".', 'agent-mod')],
					'search'      => ['type' => 'string', 'description' => __('Optional. Matches title, caption and file name.', 'agent-mod')],
					'parent'      => ['type' => 'integer', 'description' => __('Optional. Only items attached to this post ID.', 'agent-mod')],
					'unattached'  => ['type' => 'boolean', 'description' => __('Optional. true: only items not attached to any post.', 'agent-mod')],
					'missing_alt' => ['type' => 'boolean', 'description' => __('Optional. true: only images without alt text.', 'agent-mod')],
					'page'        => ['type' => 'integer', 'description' => __('Optional. Page number, starting at 1.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/get-media', [
			'label'               => __('Get Media', 'agent-mod'),
			'description'         => __('Returns one media library item by ID: title, URL, file type, alt text, caption, description, dimensions, file size, the post it is attached to and the URLs of every image size.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGet'],
			'permission_callback' => $canUpload,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['id'],
				'properties' => [
					'id' => ['type' => 'integer', 'description' => __('Attachment (media) ID.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/upload-media', [
			'label'               => __('Upload Media from URL', 'agent-mod'),
			'description'         => __('Downloads a file from a public http(s) URL into the media library and returns the new attachment ID and URL. Optionally sets title, alt text and caption, attaches it to a post and makes it that post\'s featured image. The site\'s allowed file types and upload size limit apply. Check list-media first so the same image is not uploaded twice.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpload'],
			'permission_callback' => $canUpload,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['url'],
				'properties' => [
					'url'          => ['type' => 'string', 'description' => __('Public http(s) URL of the file.', 'agent-mod')],
					'title'        => ['type' => 'string', 'description' => __('Optional. Media title. Defaults to the file name.', 'agent-mod')],
					'alt'          => ['type' => 'string', 'description' => __('Optional. Alt text for images. Describe the image for screen readers.', 'agent-mod')],
					'caption'      => ['type' => 'string', 'description' => __('Optional. Caption.', 'agent-mod')],
					'post_id'      => ['type' => 'integer', 'description' => __('Optional. Post to attach the file to.', 'agent-mod')],
					'set_featured' => ['type' => 'boolean', 'description' => __('Optional. true: also make it the featured image of post_id.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(false, true),
		]);

		wp_register_ability('agent-mod/update-media', [
			'label'               => __('Update Media', 'agent-mod'),
			'description'         => __('Changes a media item\'s title, alt text, caption or description. Fields left out stay unchanged. Use it to fill in missing alt text.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpdate'],
			'permission_callback' => $canUpload,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['id'],
				'properties' => [
					'id'          => ['type' => 'integer', 'description' => __('Attachment (media) ID.', 'agent-mod')],
					'title'       => ['type' => 'string'],
					'alt'         => ['type' => 'string'],
					'caption'     => ['type' => 'string'],
					'description' => ['type' => 'string'],
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/delete-media', [
			'label'               => __('Delete Media', 'agent-mod'),
			'description'         => __('Permanently deletes a media item and its files from the server. Posts that show it will have a broken image. This cannot be undone.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeDelete'],
			'permission_callback' => $canUpload,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['id'],
				'properties' => [
					'id' => ['type' => 'integer', 'description' => __('Attachment (media) ID.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/set-featured-image', [
			'label'               => __('Set Featured Image', 'agent-mod'),
			'description'         => __('Sets the featured image (post thumbnail) of a post or page to an existing media item, or removes it with media_id 0.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeSetFeatured'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('edit_posts');
			},
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['post_id', 'media_id'],
				'properties' => [
					'post_id'  => ['type' => 'integer', 'description' => __('Post or page ID.', 'agent-mod')],
					'media_id' => ['type' => 'integer', 'description' => __('Image attachment ID, or 0 to remove the featured image.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);
	}

	/**
	 * Lists media items.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeList($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$limit = $this->settings->getMaxSearchResults();
		$page  = max(1, (int) ($input['page'] ?? 1));

		$args = [
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => $limit,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];

		if (! empty($input['type'])) {
			$args['post_mime_type'] = sanitize_text_field((string) $input['type']);
		}

		if (! empty($input['search'])) {
			$args['s'] = sanitize_text_field((string) $input['search']);
		}

		if (! empty($input['unattached'])) {
			$args['post_parent'] = 0;
		} elseif (! empty($input['parent'])) {
			$args['post_parent'] = absint($input['parent']);
		}

		if (! empty($input['missing_alt'])) {
			$args['post_mime_type'] = 'image';
			$args['meta_query']     = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				['key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS'],
				['key' => '_wp_attachment_image_alt', 'value' => ''],
			];
		}

		$query = new \WP_Query($args);
		$items = array_map([$this, 'format'], $query->posts);

		$result = [
			'media'       => $items,
			'total'       => (int) $query->found_posts,
			'page'        => $page,
			'total_pages' => (int) $query->max_num_pages,
		];

		if ($page < $query->max_num_pages) {
			$result['limit_notice'] = $this->settings->getSearchLimitNotice($limit, true);
		}

		return $result;
	}

	/**
	 * Returns one media item.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeGet($input = null): array
	{
		$post = $this->findAttachment(AbilityHelper::toArray($input));

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		$item                = $this->format($post);
		$item['description'] = $post->post_content;
		$item['sizes']       = [];

		$file = get_attached_file($post->ID);
		if ($file && file_exists($file)) {
			$item['filesize'] = (int) filesize($file);
		}

		if (wp_attachment_is_image($post->ID)) {
			$meta = wp_get_attachment_metadata($post->ID);
			foreach (array_keys((array) ($meta['sizes'] ?? [])) as $size) {
				$src = wp_get_attachment_image_src($post->ID, $size);
				if ($src) {
					$item['sizes'][$size] = ['url' => $src[0], 'width' => (int) $src[1], 'height' => (int) $src[2]];
				}
			}
		}

		return ['success' => true, 'media' => $item];
	}

	/**
	 * Uploads a file from a URL.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeUpload($input = null): array
	{
		$input  = AbilityHelper::toArray($input);
		$url    = esc_url_raw(trim((string) ($input['url'] ?? '')));
		$postId = absint($input['post_id'] ?? 0);

		if ('' === $url || ! wp_http_validate_url($url) || ! in_array(wp_parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
			return AbilityHelper::fail(__('url must be a public http(s) address.', 'agent-mod'));
		}

		if ($postId && ! current_user_can('edit_post', $postId)) {
			return AbilityHelper::fail(__('You are not allowed to attach media to this post.', 'agent-mod'));
		}

		AbilityHelper::loadAdminIncludes();

		$tmp = download_url($url, 60);

		if (is_wp_error($tmp)) {
			return AbilityHelper::fail($tmp);
		}

		$name = sanitize_file_name(wp_basename((string) wp_parse_url($url, PHP_URL_PATH)));
		$file = ['name' => '' !== $name ? $name : 'upload', 'tmp_name' => $tmp];
		$data = [];

		if (! empty($input['title'])) {
			$data['post_title'] = sanitize_text_field((string) $input['title']);
		}

		if (isset($input['caption'])) {
			$data['post_excerpt'] = wp_kses_post((string) $input['caption']);
		}

		$id = media_handle_sideload($file, $postId, null, $data);

		if (is_wp_error($id)) {
			wp_delete_file($tmp);
			return AbilityHelper::fail($id);
		}

		if (isset($input['alt'])) {
			update_post_meta($id, '_wp_attachment_image_alt', sanitize_text_field((string) $input['alt']));
		}

		if ($postId && ! empty($input['set_featured'])) {
			set_post_thumbnail($postId, $id);
		}

		return ['success' => true, 'media' => $this->format(get_post($id))];
	}

	/**
	 * Updates a media item's texts.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeUpdate($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$post  = $this->findAttachment($input);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		if (! current_user_can('edit_post', $post->ID)) {
			return AbilityHelper::fail(__('You are not allowed to edit this media item.', 'agent-mod'));
		}

		$update = ['ID' => $post->ID];

		if (isset($input['title'])) {
			$update['post_title'] = sanitize_text_field((string) $input['title']);
		}

		if (isset($input['caption'])) {
			$update['post_excerpt'] = wp_kses_post((string) $input['caption']);
		}

		if (isset($input['description'])) {
			$update['post_content'] = wp_kses_post((string) $input['description']);
		}

		if (count($update) > 1) {
			$saved = wp_update_post(wp_slash($update), true);

			if (is_wp_error($saved)) {
				return AbilityHelper::fail($saved);
			}
		}

		if (isset($input['alt'])) {
			update_post_meta($post->ID, '_wp_attachment_image_alt', sanitize_text_field((string) $input['alt']));
		}

		return ['success' => true, 'media' => $this->format(get_post($post->ID))];
	}

	/**
	 * Permanently deletes a media item.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeDelete($input = null): array
	{
		$post = $this->findAttachment(AbilityHelper::toArray($input));

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		if (! current_user_can('delete_post', $post->ID)) {
			return AbilityHelper::fail(__('You are not allowed to delete this media item.', 'agent-mod'));
		}

		$title = $post->post_title;

		if (! wp_delete_attachment($post->ID, true)) {
			return AbilityHelper::fail(__('WordPress could not delete this media item.', 'agent-mod'));
		}

		return [
			'success' => true,
			'id'      => $post->ID,
			/* translators: %s: media title */
			'message' => sprintf(__('Deleted the media item "%s".', 'agent-mod'), $title),
		];
	}

	/**
	 * Sets or removes a post's featured image.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeSetFeatured($input = null): array
	{
		$input   = AbilityHelper::toArray($input);
		$postId  = absint($input['post_id'] ?? 0);
		$mediaId = absint($input['media_id'] ?? 0);
		$post    = get_post($postId);

		if (! $post || 'attachment' === $post->post_type) {
			return AbilityHelper::fail(__('Post not found.', 'agent-mod'));
		}

		if (! current_user_can('edit_post', $postId)) {
			return AbilityHelper::fail(__('You are not allowed to edit this post.', 'agent-mod'));
		}

		if (! post_type_supports($post->post_type, 'thumbnail')) {
			/* translators: %s: post type */
			return AbilityHelper::fail(sprintf(__('The post type "%s" does not support featured images.', 'agent-mod'), $post->post_type));
		}

		if (0 === $mediaId) {
			delete_post_thumbnail($postId);

			return ['success' => true, 'post_id' => $postId, 'media_id' => 0, 'message' => __('Removed the featured image.', 'agent-mod')];
		}

		if (! wp_attachment_is_image($mediaId)) {
			return AbilityHelper::fail(__('media_id is not an image in the media library.', 'agent-mod'));
		}

		if (! set_post_thumbnail($postId, $mediaId) && (int) get_post_thumbnail_id($postId) !== $mediaId) {
			return AbilityHelper::fail(__('WordPress could not set the featured image.', 'agent-mod'));
		}

		return ['success' => true, 'post_id' => $postId, 'media_id' => $mediaId, 'url' => (string) wp_get_attachment_url($mediaId)];
	}

	/**
	 * Finds the attachment named by the input's id.
	 *
	 * @param array<string, mixed> $input Ability input.
	 *
	 * @return WP_Post|string The attachment, or an error message.
	 * @since 1.4.0
	 */
	private function findAttachment(array $input)
	{
		$post = get_post(absint($input['id'] ?? 0));

		if (! $post || 'attachment' !== $post->post_type) {
			return __('Media item not found. Use list-media to find its ID.', 'agent-mod');
		}

		return $post;
	}

	/**
	 * Formats an attachment for output.
	 *
	 * @param WP_Post $post Attachment.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	private function format(WP_Post $post): array
	{
		$meta = wp_get_attachment_metadata($post->ID);

		return [
			'id'        => $post->ID,
			'title'     => $post->post_title,
			'url'       => (string) wp_get_attachment_url($post->ID),
			'mime_type' => $post->post_mime_type,
			'alt'       => (string) get_post_meta($post->ID, '_wp_attachment_image_alt', true),
			'caption'   => $post->post_excerpt,
			'width'     => (int) ($meta['width'] ?? 0),
			'height'    => (int) ($meta['height'] ?? 0),
			'parent'    => (int) $post->post_parent,
			'date'      => $post->post_date,
		];
	}
}
