<?php

/**
 * Block-level editing ability service.
 *
 * update-post replaces a post's whole content, which forces the model to
 * resend every block to change one. These abilities address single blocks by
 * path instead ("0" is the first top-level block, "0.2" the third block inside
 * it) to read the outline, read one block, and insert, replace, move or delete
 * blocks. Inserted markup is checked with BlockMarkupValidator first, and every
 * write is saved through wp_update_post(), so WordPress keeps a revision.
 *
 * @package AgentMod
 * @subpackage Services
 * @since 1.4.0
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use WP_Post;

defined('ABSPATH') || exit;

class BlockEditAbilityService
{
	/**
	 * Ability category slug.
	 *
	 * @var string
	 * @since 1.4.0
	 */
	private const CATEGORY = 'agent-mod';

	/**
	 * Insert positions.
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	private const POSITIONS = ['end', 'start', 'before', 'after', 'inside_start', 'inside_end'];

	/**
	 * Container blocks that may receive inner blocks while they have none yet.
	 * A block that already has inner blocks is always a container.
	 *
	 * @var string[]
	 * @since 1.4.0
	 */
	private const CONTAINER_BLOCKS = [
		'core/group', 'core/columns', 'core/column', 'core/cover', 'core/buttons',
		'core/list', 'core/details', 'core/quote', 'core/media-text', 'core/gallery',
		'core/social-links', 'core/navigation', 'core/navigation-submenu',
		'core/query', 'core/post-template', 'core/comments', 'core/accordion',
		'core/accordion-item', 'core/accordion-panel',
	];

	/**
	 * Block markup validator.
	 *
	 * @var BlockMarkupValidator
	 * @since 1.4.0
	 */
	private BlockMarkupValidator $validator;

	/**
	 * Constructor. Binds the abilities API hook.
	 *
	 * @param BlockMarkupValidator $validator Block markup validator.
	 *
	 * @since 1.4.0
	 */
	public function __construct(BlockMarkupValidator $validator)
	{
		$this->validator = $validator;

		add_action('wp_abilities_api_init', [$this, 'registerAbilities']);
	}

	/**
	 * Registers the block editing abilities.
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

		$postId = ['type' => 'integer', 'description' => __('Post or page ID.', 'agent-mod')];
		$path   = ['type' => 'string', 'description' => __('Block path from get-block-outline, e.g. "0" (first top-level block) or "2.1" (second block inside the third).', 'agent-mod')];
		$markup = ['type' => 'string', 'description' => __('Serialized block markup (WordPress block comment format). Check it with validate-block-markup when unsure.', 'agent-mod')];

		wp_register_ability('agent-mod/get-block-outline', [
			'label'               => __('Get Block Outline', 'agent-mod'),
			'description'         => __('Returns the block tree of a post or page as a flat outline: each block\'s path, depth, name, attributes and the start of its text. Read it first, then change single blocks with get-block, replace-block, insert-blocks, move-block or delete-block instead of rewriting the whole content with update-post.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeOutline'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['post_id'], 'properties' => ['post_id' => $postId]],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/get-block', [
			'label'               => __('Get Block', 'agent-mod'),
			'description'         => __('Returns the full serialized markup of one block (with its inner blocks) at a path from get-block-outline.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeGet'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['post_id', 'path'], 'properties' => ['post_id' => $postId, 'path' => $path]],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/insert-blocks', [
			'label'               => __('Insert Blocks', 'agent-mod'),
			'description'         => __('Inserts new blocks into a post or page without touching the rest of its content: at the end or start of the content, before or after the block at path, or as the first or last child inside the block at path (for containers such as group or columns).', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeInsert'],
			'permission_callback' => $canEdit,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['post_id', 'markup'],
				'properties' => [
					'post_id'  => $postId,
					'markup'   => $markup,
					'position' => ['type' => 'string', 'enum' => self::POSITIONS, 'description' => __('Default "end". "before", "after", "inside_start" and "inside_end" need path.', 'agent-mod')],
					'path'     => $path,
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/replace-block', [
			'label'               => __('Replace Block', 'agent-mod'),
			'description'         => __('Replaces the block at path (and its inner blocks) with new block markup. The markup may contain one or several blocks. Read the current block with get-block first and keep what should stay.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeReplace'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['post_id', 'path', 'markup'], 'properties' => ['post_id' => $postId, 'path' => $path, 'markup' => $markup]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/move-block', [
			'label'               => __('Move Block', 'agent-mod'),
			'description'         => __('Moves the block at path to before or after the block at target_path, or inside it as the first or last child.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeMove'],
			'permission_callback' => $canEdit,
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['post_id', 'path', 'target_path'],
				'properties' => [
					'post_id'     => $postId,
					'path'        => $path,
					'target_path' => ['type' => 'string', 'description' => __('Path of the block to move next to or into.', 'agent-mod')],
					'position'    => ['type' => 'string', 'enum' => ['before', 'after', 'inside_start', 'inside_end'], 'description' => __('Default "after".', 'agent-mod')],
				],
			],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/delete-block', [
			'label'               => __('Delete Block', 'agent-mod'),
			'description'         => __('Removes the block at path, with its inner blocks, from a post or page. The previous content stays available as a revision.', 'agent-mod'),
			'category'            => self::CATEGORY,
			'execute_callback'    => [$this, 'executeDelete'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['post_id', 'path'], 'properties' => ['post_id' => $postId, 'path' => $path]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);
	}

	/**
	 * Returns the block outline of a post.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeOutline($input = null): array
	{
		$post = $this->findPost(AbilityHelper::toArray($input), false);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		$outline = [];
		$this->collectOutline($this->parse($post->post_content), [], $outline);

		return ['success' => true, 'post_id' => $post->ID, 'blocks' => $outline, 'total' => count($outline)];
	}

	/**
	 * Returns one block's markup.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeGet($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$post  = $this->findPost($input, false);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		$doc   = $this->parse($post->post_content);
		$path  = $this->parsePath($input['path'] ?? '');
		$block = null === $path ? null : $this->blockAt($doc, $path);

		if (null === $block) {
			return AbilityHelper::fail(__('No block at this path. Read the paths with get-block-outline.', 'agent-mod'));
		}

		return ['success' => true, 'path' => implode('.', $path), 'name' => (string) $block['blockName'], 'markup' => serialize_block($block)];
	}

	/**
	 * Inserts blocks.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeInsert($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$post  = $this->findPost($input, true);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		$new = $this->parseNew((string) ($input['markup'] ?? ''));

		if (is_string($new)) {
			return AbilityHelper::fail($new);
		}

		$doc      = $this->parse($post->post_content);
		$position = in_array($input['position'] ?? 'end', self::POSITIONS, true) ? (string) ($input['position'] ?? 'end') : 'end';

		if ('end' === $position || 'start' === $position) {
			$target = [];
			$index  = 'end' === $position ? count($doc) : 0;
		} else {
			$path = $this->parsePath($input['path'] ?? '');

			if (null === $path || null === $this->blockAt($doc, $path)) {
				return AbilityHelper::fail(__('This position needs the path of an existing block. Read the paths with get-block-outline.', 'agent-mod'));
			}

			[$target, $index] = $this->resolvePosition($doc, $path, $position);
		}

		if (! $this->insertAt($doc, $target, $index, $new)) {
			return AbilityHelper::fail(__('Blocks cannot be inserted inside this block: it has no room for inner blocks.', 'agent-mod'));
		}

		return $this->save($post, $doc, __('Inserted the blocks.', 'agent-mod'));
	}

	/**
	 * Replaces a block.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeReplace($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$post  = $this->findPost($input, true);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		$doc  = $this->parse($post->post_content);
		$path = $this->parsePath($input['path'] ?? '');

		if (null === $path || null === $this->blockAt($doc, $path)) {
			return AbilityHelper::fail(__('No block at this path. Read the paths with get-block-outline.', 'agent-mod'));
		}

		$new = $this->parseNew((string) ($input['markup'] ?? ''));

		if (is_string($new)) {
			return AbilityHelper::fail($new);
		}

		$parent = array_slice($path, 0, -1);
		$index  = (int) end($path);

		$this->removeAt($doc, $parent, $index);
		$this->insertAt($doc, $parent, $index, $new);

		return $this->save($post, $doc, __('Replaced the block.', 'agent-mod'));
	}

	/**
	 * Moves a block.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeMove($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$post  = $this->findPost($input, true);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		$doc      = $this->parse($post->post_content);
		$from     = $this->parsePath($input['path'] ?? '');
		$to       = $this->parsePath($input['target_path'] ?? '');
		$position = in_array($input['position'] ?? 'after', ['before', 'after', 'inside_start', 'inside_end'], true) ? (string) ($input['position'] ?? 'after') : 'after';

		if (null === $from || null === $to || null === $this->blockAt($doc, $from) || null === $this->blockAt($doc, $to)) {
			return AbilityHelper::fail(__('path and target_path must both point at existing blocks. Read the paths with get-block-outline.', 'agent-mod'));
		}

		if (array_slice($to, 0, count($from)) === $from) {
			return AbilityHelper::fail(__('A block cannot be moved next to or into itself or one of its own inner blocks.', 'agent-mod'));
		}

		$block      = $this->blockAt($doc, $from);
		$fromParent = array_slice($from, 0, -1);
		$fromIndex  = (int) end($from);

		$this->removeAt($doc, $fromParent, $fromIndex);

		// Removing the block shifts every later sibling, and their descendants,
		// one place up: adjust the target path the same way.
		$depth = count($fromParent);
		if (array_slice($to, 0, $depth) === $fromParent && isset($to[$depth]) && $to[$depth] > $fromIndex) {
			--$to[$depth];
		}

		[$target, $index] = $this->resolvePosition($doc, $to, $position);

		if (! $this->insertAt($doc, $target, $index, [$block])) {
			return AbilityHelper::fail(__('Blocks cannot be moved inside this block: it has no room for inner blocks.', 'agent-mod'));
		}

		return $this->save($post, $doc, __('Moved the block.', 'agent-mod'));
	}

	/**
	 * Deletes a block.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	public function executeDelete($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$post  = $this->findPost($input, true);

		if (is_string($post)) {
			return AbilityHelper::fail($post);
		}

		$doc  = $this->parse($post->post_content);
		$path = $this->parsePath($input['path'] ?? '');

		if (null === $path || null === $this->blockAt($doc, $path)) {
			return AbilityHelper::fail(__('No block at this path. Read the paths with get-block-outline.', 'agent-mod'));
		}

		$this->removeAt($doc, array_slice($path, 0, -1), (int) end($path));

		return $this->save($post, $doc, __('Deleted the block.', 'agent-mod'));
	}

	/**
	 * Parses content into top-level blocks, dropping whitespace-only freeform
	 * chunks between blocks (they are restored as blank lines on save).
	 *
	 * @param string $content Post content.
	 *
	 * @return array<int, array<string, mixed>>
	 * @since 1.4.0
	 */
	private function parse(string $content): array
	{
		return array_values(array_filter(parse_blocks($content), static function ($block): bool {
			return null !== $block['blockName'] || '' !== trim((string) $block['innerHTML']);
		}));
	}

	/**
	 * Parses and validates markup to insert.
	 *
	 * @param string $markup Serialized block markup.
	 *
	 * @return array<int, array<string, mixed>>|string Blocks, or an error message.
	 * @since 1.4.0
	 */
	private function parseNew(string $markup)
	{
		if ('' === trim($markup)) {
			return __('markup must not be empty.', 'agent-mod');
		}

		$check = $this->validator->validate($markup);

		if (empty($check['valid'])) {
			/* translators: %s: list of markup issues */
			return sprintf(__('The block markup is not valid: %s', 'agent-mod'), implode(' ', (array) ($check['issues'] ?? [])));
		}

		$blocks = array_values(array_filter($this->parse($markup), static function ($block): bool {
			return null !== $block['blockName'];
		}));

		return $blocks ?: __('markup contains no blocks. Use the WordPress block comment format.', 'agent-mod');
	}

	/**
	 * Parses a dotted path.
	 *
	 * @param mixed $path Path such as "0.2.1".
	 *
	 * @return int[]|null
	 * @since 1.4.0
	 */
	private function parsePath($path): ?array
	{
		$path = trim((string) $path);

		if (! preg_match('/^\d+(\.\d+)*$/', $path)) {
			return null;
		}

		return array_map('intval', explode('.', $path));
	}

	/**
	 * Returns the block at a path, or null.
	 *
	 * @param array<int, array<string, mixed>> $doc  Top-level blocks.
	 * @param int[]                            $path Path.
	 *
	 * @return array<string, mixed>|null
	 * @since 1.4.0
	 */
	private function blockAt(array $doc, array $path): ?array
	{
		$list  = $doc;
		$block = null;

		foreach ($path as $index) {
			if (! isset($list[$index])) {
				return null;
			}

			$block = $list[$index];
			$list  = $block['innerBlocks'] ?? [];
		}

		return $block;
	}

	/**
	 * Turns a target path and position into a parent path and child index.
	 *
	 * @param array<int, array<string, mixed>> $doc      Top-level blocks.
	 * @param int[]                            $path     Target path.
	 * @param string                           $position Position.
	 *
	 * @return array{0: int[], 1: int}
	 * @since 1.4.0
	 */
	private function resolvePosition(array $doc, array $path, string $position): array
	{
		if ('inside_start' === $position) {
			return [$path, 0];
		}

		if ('inside_end' === $position) {
			return [$path, count($this->blockAt($doc, $path)['innerBlocks'] ?? [])];
		}

		$index = (int) end($path);

		return [array_slice($path, 0, -1), 'before' === $position ? $index : $index + 1];
	}

	/**
	 * Returns a reference to the block at a path.
	 *
	 * @param array<int, array<string, mixed>> $doc  Top-level blocks.
	 * @param int[]                            $path Path of an existing block.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	private function &blockRef(array &$doc, array $path): array
	{
		$ref = &$doc[array_shift($path)];

		foreach ($path as $index) {
			$ref = &$ref['innerBlocks'][$index];
		}

		return $ref;
	}

	/**
	 * Removes the child at an index of a parent (or of the document).
	 *
	 * Inner blocks are mirrored by null placeholders in the parent's
	 * innerContent; the matching placeholder goes too.
	 *
	 * @param array<int, array<string, mixed>> $doc    Top-level blocks.
	 * @param int[]                            $parent Parent path; [] for the document.
	 * @param int                              $index  Child index.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	private function removeAt(array &$doc, array $parent, int $index): void
	{
		if (empty($parent)) {
			array_splice($doc, $index, 1);
			return;
		}

		$block = &$this->blockRef($doc, $parent);
		array_splice($block['innerBlocks'], $index, 1);

		$position = $this->placeholderPosition($block['innerContent'], $index);
		if (null !== $position) {
			array_splice($block['innerContent'], $position, 1);
		}
	}

	/**
	 * Inserts blocks as children of a parent (or of the document).
	 *
	 * @param array<int, array<string, mixed>> $doc    Top-level blocks.
	 * @param int[]                            $parent Parent path; [] for the document.
	 * @param int                              $index  Child index to insert at.
	 * @param array<int, array<string, mixed>> $blocks Blocks to insert.
	 *
	 * @return bool False when the parent cannot hold inner blocks.
	 * @since 1.4.0
	 */
	private function insertAt(array &$doc, array $parent, int $index, array $blocks): bool
	{
		if (empty($parent)) {
			array_splice($doc, max(0, min($index, count($doc))), 0, $blocks);
			return true;
		}

		$block = &$this->blockRef($doc, $parent);
		$index = max(0, min($index, count($block['innerBlocks'])));

		if (empty($block['innerBlocks']) && ! in_array($block['blockName'], self::CONTAINER_BLOCKS, true)) {
			return false;
		}

		foreach (array_values($blocks) as $offset => $new) {
			if (! $this->insertPlaceholder($block['innerContent'], $index + $offset)) {
				return false;
			}

			array_splice($block['innerBlocks'], $index + $offset, 0, [$new]);
		}

		return true;
	}

	/**
	 * Adds a null placeholder for a new inner block at a child index.
	 *
	 * @param array<int, string|null> $content Parent innerContent.
	 * @param int                     $index   Child index.
	 *
	 * @return bool
	 * @since 1.4.0
	 */
	private function insertPlaceholder(array &$content, int $index): bool
	{
		$position = $this->placeholderPosition($content, $index);

		if (null !== $position) {
			array_splice($content, $position, 0, [null, "\n\n"]);
			return true;
		}

		$last = $this->placeholderPosition($content, $this->countPlaceholders($content) - 1);

		if (null !== $last) {
			array_splice($content, $last + 1, 0, ["\n\n", null]);
			return true;
		}

		// No inner blocks yet: split the wrapper before its closing tag.
		$html  = implode('', array_filter($content, 'is_string'));
		$split = strrpos($html, '</');

		if (false === $split) {
			return false;
		}

		$content = [substr($html, 0, $split), null, substr($html, $split)];

		return true;
	}

	/**
	 * Position in innerContent of the placeholder for a child index.
	 *
	 * @param array<int, string|null> $content Parent innerContent.
	 * @param int                     $index   Child index.
	 *
	 * @return int|null
	 * @since 1.4.0
	 */
	private function placeholderPosition(array $content, int $index): ?int
	{
		if ($index < 0) {
			return null;
		}

		$seen = 0;

		foreach ($content as $position => $chunk) {
			if (null === $chunk) {
				if ($seen === $index) {
					return $position;
				}
				++$seen;
			}
		}

		return null;
	}

	/**
	 * Number of inner block placeholders.
	 *
	 * @param array<int, string|null> $content Parent innerContent.
	 *
	 * @return int
	 * @since 1.4.0
	 */
	private function countPlaceholders(array $content): int
	{
		return count(array_filter($content, 'is_null'));
	}

	/**
	 * Builds the outline recursively.
	 *
	 * @param array<int, array<string, mixed>> $blocks  Blocks at this level.
	 * @param int[]                            $prefix  Path of the parent.
	 * @param array<int, array<string, mixed>> $outline Collected rows.
	 *
	 * @return void
	 * @since 1.4.0
	 */
	private function collectOutline(array $blocks, array $prefix, array &$outline): void
	{
		foreach ($blocks as $index => $block) {
			$path  = array_merge($prefix, [$index]);
			$attrs = wp_json_encode($block['attrs'] ?: new \stdClass());

			$outline[] = [
				'path'        => implode('.', $path),
				'depth'       => count($prefix),
				'name'        => $block['blockName'] ?? 'core/freeform',
				'attrs'       => strlen((string) $attrs) > 200 ? substr((string) $attrs, 0, 200) . '…' : $attrs,
				'text'        => AbilityHelper::preview(empty($block['innerBlocks']) ? (string) $block['innerHTML'] : '', 80),
				'inner_count' => count($block['innerBlocks'] ?? []),
			];

			if (! empty($block['innerBlocks'])) {
				$this->collectOutline($block['innerBlocks'], $path, $outline);
			}
		}
	}

	/**
	 * Saves the edited block tree.
	 *
	 * @param WP_Post                          $post    Post.
	 * @param array<int, array<string, mixed>> $doc     Top-level blocks.
	 * @param string                           $message Success message.
	 *
	 * @return array<string, mixed>
	 * @since 1.4.0
	 */
	private function save(WP_Post $post, array $doc, string $message): array
	{
		$content = implode("\n\n", array_map('serialize_block', $doc));
		$saved   = wp_update_post(wp_slash(['ID' => $post->ID, 'post_content' => $content]), true);

		if (is_wp_error($saved)) {
			return AbilityHelper::fail($saved);
		}

		return ['success' => true, 'post_id' => $post->ID, 'top_level_blocks' => count($doc), 'message' => $message];
	}

	/**
	 * Finds the post and checks the edit capability.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @param bool                 $write Whether the call writes.
	 *
	 * @return WP_Post|string The post, or an error message.
	 * @since 1.4.0
	 */
	private function findPost(array $input, bool $write)
	{
		$post = get_post(absint($input['post_id'] ?? 0));

		if (! $post || in_array($post->post_type, ['attachment', 'revision'], true)) {
			return __('Post not found. Use list-posts to find its ID.', 'agent-mod');
		}

		if (! current_user_can('edit_post', $post->ID)) {
			return $write
				? __('You are not allowed to edit this post.', 'agent-mod')
				: __('You are not allowed to read this post\'s blocks.', 'agent-mod');
		}

		return $post;
	}
}
