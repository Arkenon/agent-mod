<?php

/**
 * Comment ability service.
 *
 * Lists, reads, writes (new comments and replies) and moderates comments.
 * Commenter e-mail and IP addresses are never returned, so comment data can
 * be handed to an AI without exposing visitors' personal data.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.0
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use WP_Comment;

defined('ABSPATH') || exit;

class CommentAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const CATEGORY = 'agent-mod';

	/**
	 * Moderation actions and the WordPress function that performs each.
	 *
	 * @var array<string, string>
	 * @since 1.4.0
	 */
	private const ACTIONS = [
		'approve'   => 'approve',
		'unapprove' => 'hold',
		'spam'      => 'spam',
		'unspam'    => 'unspam',
		'trash'     => 'trash',
		'untrash'   => 'untrash',
	];

	/**
	 * Maximum comments one moderate-comments call may change.
	 *
	 * @var int
	 * @since 1.4.0
	 */
	private const MAX_BATCH = 100;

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
	 * Registers the comment abilities.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability')) {
			return;
		}

		$canModerate = static function ($input = null): bool {
			return current_user_can('moderate_comments');
		};

		wp_register_ability('agent-mod/list-comments', [
			'label'               => __('List Comments', 'agent-mod'),
			'description'         => __('Lists comments with ID, post, author name, date, status, parent and text. Filter by status (pending comments waiting for moderation are "hold"), post or keyword. Commenter e-mail and IP addresses are not returned.', 'agent-mod') . ' ' . $this->settings->getSearchLimitHint(),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeList'],
			'permission_callback' => $canModerate,
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'status'  => ['type' => 'string', 'enum' => ['all', 'approve', 'hold', 'spam', 'trash'], 'description' => __('Optional. Default "all" (approved and pending).', 'agent-mod')],
					'post_id' => ['type' => 'integer', 'description' => __('Optional. Only comments on this post.', 'agent-mod')],
					'search'  => ['type' => 'string', 'description' => __('Optional. Matches comment text and author name.', 'agent-mod')],
					'page'    => ['type' => 'integer', 'description' => __('Optional. Page number, starting at 1.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/get-comment', [
			'label'               => __('Get Comment', 'agent-mod'),
			'description'         => __('Returns one comment by ID with its full text, the post it belongs to and its direct replies.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGet'],
			'permission_callback' => $canModerate,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['id'],
				'properties' => [
					'id' => ['type' => 'integer', 'description' => __('Comment ID.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/create-comment', [
			'label'               => __('Create or Reply to Comment', 'agent-mod'),
			'description'         => __('Posts a comment on a post as the current user, or a reply to an existing comment when parent is given. The comment is approved immediately. Use it to answer visitors\' questions.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeCreate'],
			'permission_callback' => $canModerate,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['content'],
				'properties' => [
					'post_id' => ['type' => 'integer', 'description' => __('Post to comment on. Not needed for a reply: the parent comment\'s post is used.', 'agent-mod')],
					'parent'  => ['type' => 'integer', 'description' => __('Optional. Comment ID to reply to.', 'agent-mod')],
					'content' => ['type' => 'string', 'description' => __('Comment text.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/update-comment', [
			'label'               => __('Update Comment', 'agent-mod'),
			'description'         => __('Replaces the text of a comment.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeUpdate'],
			'permission_callback' => $canModerate,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['id', 'content'],
				'properties' => [
					'id'      => ['type' => 'integer', 'description' => __('Comment ID.', 'agent-mod')],
					'content' => ['type' => 'string', 'description' => __('New comment text.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/moderate-comments', [
			'label'               => __('Moderate Comments', 'agent-mod'),
			'description'         => __('Approves, unapproves, marks as spam, unmarks spam, trashes or restores one or more comments at once. Trashed comments can be restored with "untrash"; to remove one for good use delete-comment.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeModerate'],
			'permission_callback' => $canModerate,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['ids', 'action'],
				'properties' => [
					'ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => __('Comment IDs.', 'agent-mod')],
					'action' => ['type' => 'string', 'enum' => array_keys(self::ACTIONS)],
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/delete-comment', [
			'label'               => __('Delete Comment', 'agent-mod'),
			'description'         => __('Permanently deletes a comment and cannot be undone. To remove a comment reversibly, use moderate-comments with action "trash".', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeDelete'],
			'permission_callback' => $canModerate,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['id'],
				'properties' => [
					'id' => ['type' => 'integer', 'description' => __('Comment ID.', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(true),
		]);
	}

	/**
	 * Lists comments.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeList($input = null): array
	{
		$input  = AbilityHelper::toArray($input);
		$limit  = $this->settings->getMaxSearchResults();
		$page   = max(1, (int) ($input['page'] ?? 1));
		$status = sanitize_key((string) ($input['status'] ?? 'all'));

		$args = [
			'status'  => in_array($status, ['all', 'approve', 'hold', 'spam', 'trash'], true) ? $status : 'all',
			'number'  => $limit,
			'offset'  => ($page - 1) * $limit,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
			'type'    => 'comment',
		];

		if (! empty($input['post_id'])) {
			$args['post_id'] = absint($input['post_id']);
		}

		if (! empty($input['search'])) {
			$args['search'] = sanitize_text_field((string) $input['search']);
		}

		$comments = get_comments($args);
		$total    = (int) get_comments(array_merge($args, ['count' => true, 'number' => 0, 'offset' => 0]));

		$result = [
			'comments' => array_map([$this, 'format'], $comments),
			'total'    => $total,
			'page'     => $page,
		];

		if ($total > $page * $limit) {
			$result['limit_notice'] = $this->settings->getSearchLimitNotice($limit, true);
		}

		return $result;
	}

	/**
	 * Returns one comment with its replies.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeGet($input = null): array
	{
		$comment = get_comment(absint(AbilityHelper::toArray($input)['id'] ?? 0));

		if (! $comment instanceof WP_Comment) {
			return AbilityHelper::fail(__('Comment not found.', 'agent-mod'));
		}

		$item            = $this->format($comment, 0);
		$item['replies'] = array_map([$this, 'format'], get_comments(['parent' => $comment->comment_ID, 'status' => 'all']));

		return ['success' => true, 'comment' => $item];
	}

	/**
	 * Creates a comment or reply as the current user.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeCreate($input = null): array
	{
		$input   = AbilityHelper::toArray($input);
		$content = trim((string) ($input['content'] ?? ''));
		$parent  = absint($input['parent'] ?? 0);
		$postId  = absint($input['post_id'] ?? 0);

		if ('' === $content) {
			return AbilityHelper::fail(__('content must not be empty.', 'agent-mod'));
		}

		if ($parent) {
			$parentComment = get_comment($parent);

			if (! $parentComment instanceof WP_Comment) {
				return AbilityHelper::fail(__('Parent comment not found.', 'agent-mod'));
			}

			$postId = (int) $parentComment->comment_post_ID;
		}

		if (! $postId || ! get_post($postId)) {
			return AbilityHelper::fail(__('Post not found. Give post_id, or parent for a reply.', 'agent-mod'));
		}

		$user = wp_get_current_user();

		$id = wp_insert_comment(wp_slash([
			'comment_post_ID'      => $postId,
			'comment_parent'       => $parent,
			'comment_content'      => current_user_can('unfiltered_html') ? $content : wp_kses_post($content),
			'user_id'              => $user->ID,
			'comment_author'       => $user->display_name,
			'comment_author_email' => $user->user_email,
			'comment_author_url'   => $user->user_url,
			'comment_approved'     => 1,
		]));

		if (! $id) {
			return AbilityHelper::fail(__('WordPress could not save the comment.', 'agent-mod'));
		}

		return ['success' => true, 'comment' => $this->format(get_comment($id))];
	}

	/**
	 * Replaces a comment's text.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeUpdate($input = null): array
	{
		$input   = AbilityHelper::toArray($input);
		$comment = get_comment(absint($input['id'] ?? 0));
		$content = trim((string) ($input['content'] ?? ''));

		if (! $comment instanceof WP_Comment) {
			return AbilityHelper::fail(__('Comment not found.', 'agent-mod'));
		}

		if ('' === $content || ! current_user_can('edit_comment', $comment->comment_ID)) {
			return AbilityHelper::fail(__('You are not allowed to edit this comment, or content is empty.', 'agent-mod'));
		}

		$saved = wp_update_comment(wp_slash([
			'comment_ID'      => (int) $comment->comment_ID,
			'comment_content' => current_user_can('unfiltered_html') ? $content : wp_kses_post($content),
		]), true);

		if (is_wp_error($saved)) {
			return AbilityHelper::fail($saved);
		}

		return ['success' => true, 'comment' => $this->format(get_comment($comment->comment_ID))];
	}

	/**
	 * Applies a moderation action to comments.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeModerate($input = null): array
	{
		$input  = AbilityHelper::toArray($input);
		$action = sanitize_key((string) ($input['action'] ?? ''));
		$ids    = array_slice(array_unique(array_filter(array_map('absint', (array) ($input['ids'] ?? [])))), 0, self::MAX_BATCH);

		if (! isset(self::ACTIONS[$action]) || empty($ids)) {
			return AbilityHelper::fail(__('Give comment ids and a valid action.', 'agent-mod'));
		}

		$done   = [];
		$failed = [];

		foreach ($ids as $id) {
			if (! get_comment($id) || ! current_user_can('edit_comment', $id)) {
				$failed[] = $id;
				continue;
			}

			switch ($action) {
				case 'spam':
					$ok = wp_spam_comment($id);
					break;
				case 'unspam':
					$ok = wp_unspam_comment($id);
					break;
				case 'trash':
					$ok = wp_trash_comment($id);
					break;
				case 'untrash':
					$ok = wp_untrash_comment($id);
					break;
				default:
					$ok = wp_set_comment_status($id, self::ACTIONS[$action]);
			}

			if ($ok) {
				$done[] = $id;
			} else {
				$failed[] = $id;
			}
		}

		return ['success' => ! empty($done), 'action' => $action, 'changed' => $done, 'failed' => $failed];
	}

	/**
	 * Permanently deletes a comment.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeDelete($input = null): array
	{
		$id = absint(AbilityHelper::toArray($input)['id'] ?? 0);

		if (! get_comment($id) || ! current_user_can('edit_comment', $id)) {
			return AbilityHelper::fail(__('Comment not found, or you are not allowed to delete it.', 'agent-mod'));
		}

		if (! wp_delete_comment($id, true)) {
			return AbilityHelper::fail(__('WordPress could not delete the comment.', 'agent-mod'));
		}

		/* translators: %d: comment ID */
		return ['success' => true, 'id' => $id, 'message' => sprintf(__('Deleted comment %d.', 'agent-mod'), $id)];
	}

	/**
	 * Formats a comment for output, without e-mail or IP address.
	 *
	 * @param WP_Comment $comment Comment.
	 * @param int        $length  Text preview length; 0 returns the full text.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	private function format(WP_Comment $comment, int $length = 300): array
	{
		$statusMap = ['1' => 'approved', '0' => 'pending', 'spam' => 'spam', 'trash' => 'trash'];

		return [
			'id'         => (int) $comment->comment_ID,
			'post_id'    => (int) $comment->comment_post_ID,
			'post_title' => get_the_title((int) $comment->comment_post_ID),
			'parent'     => (int) $comment->comment_parent,
			'author'     => $comment->comment_author,
			'user_id'    => (int) $comment->user_id,
			'date'       => $comment->comment_date,
			'status'     => $statusMap[(string) $comment->comment_approved] ?? (string) $comment->comment_approved,
			'content'    => 0 === $length ? $comment->comment_content : AbilityHelper::preview($comment->comment_content, $length),
		];
	}
}
