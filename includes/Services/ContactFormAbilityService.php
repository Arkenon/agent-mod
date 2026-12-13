<?php

/**
 * Contact Form 7 and Flamingo ability service.
 *
 * Contact Form 7 does not register abilities. These tools list, read, create,
 * update and delete its forms through its own REST API (contact-form-7/v1),
 * so its validation and capability checks apply, and read the messages that
 * Flamingo stores for the forms. Registered only while the plugins are
 * active (the message tool only with Flamingo).
 *
 * @package AgentMod
 * @subpackage Services
 * @since x.x.x
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use AgentMod\Common\Constants;

defined('ABSPATH') || exit;

class ContactFormAbilityService
{
	/**
	 * Contact Form 7 REST namespace.
	 *
	 * @var string
	 * @since x.x.x
	 */
	private const API = '/contact-form-7/v1/contact-forms';

	/**
	 * Mail settings the tools expose, keyed by input name.
	 *
	 * @var array<string, string>
	 * @since x.x.x
	 */
	private const MAIL_FIELDS = [
		'mail_recipient' => 'recipient',
		'mail_sender'    => 'sender',
		'mail_subject'   => 'subject',
		'mail_body'      => 'body',
		'mail_headers'   => 'additional_headers',
	];

	/**
	 * Constructor. Binds the abilities API hook.
	 *
	 * @since x.x.x
	 */
	public function __construct()
	{
		add_action('wp_abilities_api_init', [$this, 'registerAbilities']);
	}

	/**
	 * Whether Contact Form 7 is active.
	 *
	 * @return bool
	 * @since x.x.x
	 */
	public static function isAvailable(): bool
	{
		return class_exists('WPCF7_ContactForm') && defined('WPCF7_VERSION');
	}

	/**
	 * Whether Flamingo is active.
	 *
	 * @return bool
	 * @since x.x.x
	 */
	public static function hasFlamingo(): bool
	{
		return class_exists('Flamingo_Inbound_Message');
	}

	/**
	 * Registers the Contact Form 7 abilities.
	 *
	 * @return void
	 * @since x.x.x
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability') || ! self::isAvailable()) {
			return;
		}

		$category = Constants::INTEGRATIONS_ABILITY_CATEGORY;
		$canRead  = static function ($input = null): bool {
			return current_user_can('wpcf7_read_contact_forms');
		};
		$canEdit  = static function ($input = null): bool {
			return current_user_can('wpcf7_edit_contact_forms');
		};
		$formId   = ['type' => 'integer', 'description' => __('Contact form ID from list-contact-forms.', 'agent-mod')];
		$fields   = [
			'title'               => ['type' => 'string', 'description' => __('Form title.', 'agent-mod')],
			'form'                => ['type' => 'string', 'description' => __('Form template in Contact Form 7 tag syntax, e.g. <label> Your name [text* your-name] </label> [email* your-email] [textarea your-message] [submit "Send"].', 'agent-mod')],
			'mail_recipient'      => ['type' => 'string', 'description' => __('Who receives the mail, e.g. [_site_admin_email] or an address.', 'agent-mod')],
			'mail_sender'         => ['type' => 'string', 'description' => __('From header, e.g. [_site_title] <wordpress@example.com>. Use an address of the site\'s own domain.', 'agent-mod')],
			'mail_subject'        => ['type' => 'string', 'description' => __('Mail subject; may use form tags such as [your-subject].', 'agent-mod')],
			'mail_body'           => ['type' => 'string', 'description' => __('Mail body; may use form tags such as [your-name] and [your-message].', 'agent-mod')],
			'mail_headers'        => ['type' => 'string', 'description' => __('Additional headers, e.g. Reply-To: [your-email].', 'agent-mod')],
			'additional_settings' => ['type' => 'string', 'description' => __('Additional settings, one per line, e.g. skip_mail: on.', 'agent-mod')],
		];

		wp_register_ability('agent-mod/list-contact-forms', [
			'label'               => __('List Contact Forms', 'agent-mod'),
			'description'         => __('Lists the Contact Form 7 forms with their ID, title and the shortcode to put a form on a page.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeList'],
			'permission_callback' => $canRead,
			'input_schema'        => ['type' => 'object', 'properties' => ['search' => ['type' => 'string', 'description' => __('Optional. Text the title contains.', 'agent-mod')]]],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/get-contact-form', [
			'label'               => __('Get Contact Form', 'agent-mod'),
			'description'         => __('Returns a Contact Form 7 form: its template (fields), mail settings (recipient, subject, body), additional settings and shortcode.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeGet'],
			'permission_callback' => $canRead,
			'input_schema'        => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => $formId]],
			'meta'                => AbilityHelper::readMeta(),
		]);

		wp_register_ability('agent-mod/create-contact-form', [
			'label'               => __('Create Contact Form', 'agent-mod'),
			'description'         => __('Creates a Contact Form 7 form and returns its shortcode, which can be added to a page with a shortcode block. Settings that are not given use Contact Form 7\'s defaults (a name, e-mail, subject and message form mailed to the site admin).', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeCreate'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['title'], 'properties' => $fields],
			'meta'                => AbilityHelper::writeMeta(),
		]);

		wp_register_ability('agent-mod/update-contact-form', [
			'label'               => __('Update Contact Form', 'agent-mod'),
			'description'         => __('Changes a Contact Form 7 form: title, template (fields), mail settings or additional settings. Settings that are not given keep their current value.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeUpdate'],
			'permission_callback' => $canEdit,
			'input_schema'        => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => $formId] + $fields],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		wp_register_ability('agent-mod/delete-contact-form', [
			'label'               => __('Delete Contact Form', 'agent-mod'),
			'description'         => __('Permanently deletes a Contact Form 7 form. Pages that use its shortcode then show nothing in its place.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeDelete'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('wpcf7_delete_contact_form', absint(AbilityHelper::toArray($input)['id'] ?? 0));
			},
			'input_schema'        => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => $formId]],
			'meta'                => AbilityHelper::writeMeta(true),
		]);

		if (! self::hasFlamingo()) {
			return;
		}

		wp_register_ability('agent-mod/list-form-messages', [
			'label'               => __('List Form Messages', 'agent-mod'),
			'description'         => __('Lists the messages visitors sent through Contact Form 7 forms, as saved by the Flamingo plugin: date, sender, subject and the submitted fields. Spam is left out unless asked for.', 'agent-mod'),
			'category'            => $category,
			'execute_callback'    => [$this, 'executeMessages'],
			'permission_callback' => static function ($input = null): bool {
				return current_user_can('flamingo_edit_inbound_messages');
			},
			'input_schema'        => ['type' => 'object', 'properties' => [
				'form_id' => ['type' => 'integer', 'description' => __('Optional. Only messages of this contact form.', 'agent-mod')],
				'search'  => ['type' => 'string', 'description' => __('Optional. Text the message contains.', 'agent-mod')],
				'spam'    => ['type' => 'boolean', 'description' => __('true lists the spam folder instead.', 'agent-mod')],
				'page'    => ['type' => 'integer', 'default' => 1, 'description' => __('Page number, 1 or higher.', 'agent-mod')],
			]],
			'meta'                => AbilityHelper::readMeta(),
		]);
	}

	/**
	 * Lists forms.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeList($input = null): array
	{
		$input = AbilityHelper::toArray($input);
		$data  = AbilityHelper::rest('GET', self::API, array_filter([
			'per_page' => 100,
			'search'   => sanitize_text_field((string) ($input['search'] ?? '')),
		]));

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		$forms = array_map(function ($item): array {
			$item = (array) $item;

			return [
				'id'        => (int) ($item['id'] ?? 0),
				'title'     => (string) ($item['title'] ?? ''),
				'shortcode' => $this->shortcode((int) ($item['id'] ?? 0)),
			];
		}, (array) $data);

		return ['success' => true, 'forms' => $forms, 'total' => count($forms)];
	}

	/**
	 * Returns one form.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeGet($input = null): array
	{
		$id   = absint(AbilityHelper::toArray($input)['id'] ?? 0);
		$data = AbilityHelper::rest('GET', self::API . '/' . $id);

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		return ['success' => true, 'form' => $this->describe((array) $data)];
	}

	/**
	 * Creates a form.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeCreate($input = null): array
	{
		$input    = AbilityHelper::toArray($input);
		$template = class_exists('WPCF7_ContactFormTemplate') ? \WPCF7_ContactFormTemplate::get_default('mail') : [];
		$data     = AbilityHelper::rest('POST', self::API, $this->params($input, [
			'form' => class_exists('WPCF7_ContactFormTemplate') ? \WPCF7_ContactFormTemplate::get_default('form') : '',
			'mail' => is_array($template) ? $template : [],
		]));

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		return ['success' => true, 'form' => $this->describe((array) $data), 'message' => __('Contact form created. Add its shortcode to a page to show it.', 'agent-mod')];
	}

	/**
	 * Updates a form, keeping the settings that are not given.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeUpdate($input = null): array
	{
		$input   = AbilityHelper::toArray($input);
		$id      = absint($input['id'] ?? 0);
		$current = AbilityHelper::rest('GET', self::API . '/' . $id);

		if (is_wp_error($current)) {
			return AbilityHelper::fail($current);
		}

		$props = (array) ($current['properties'] ?? []);
		$data  = AbilityHelper::rest('POST', self::API . '/' . $id, $this->params($input + ['title' => $current['title'] ?? ''], [
			'form'                => $this->content($props['form'] ?? ''),
			'mail'                => (array) ($props['mail'] ?? []),
			'additional_settings' => $this->content($props['additional_settings'] ?? ''),
		]));

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		return ['success' => true, 'form' => $this->describe((array) $data), 'message' => __('Contact form updated.', 'agent-mod')];
	}

	/**
	 * Deletes a form.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeDelete($input = null): array
	{
		$id   = absint(AbilityHelper::toArray($input)['id'] ?? 0);
		$data = AbilityHelper::rest('DELETE', self::API . '/' . $id);

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		return ['success' => true, 'deleted' => $id, 'message' => __('Contact form deleted.', 'agent-mod')];
	}

	/**
	 * Lists Flamingo messages.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	public function executeMessages($input = null): array
	{
		$input   = AbilityHelper::toArray($input);
		$perPage = 20;
		$args    = [
			'posts_per_page' => $perPage,
			'offset'         => (max(1, absint($input['page'] ?? 1)) - 1) * $perPage,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'post_status'    => ! empty($input['spam']) ? \Flamingo_Inbound_Message::spam_status : 'publish',
		];

		if (! empty($input['search'])) {
			$args['s'] = sanitize_text_field((string) $input['search']);
		}

		if (! empty($input['form_id'])) {
			$channel = $this->channelOf(absint($input['form_id']));

			if ('' === $channel) {
				return ['success' => true, 'messages' => [], 'total' => 0, 'message' => __('This form has no saved messages yet.', 'agent-mod')];
			}

			$args['channel'] = $channel;
		}

		$messages = array_map(static function ($message): array {
			$fields = [];

			foreach ((array) $message->fields as $key => $value) {
				$fields[$key] = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
			}

			$post = get_post($message->id());

			return [
				'id'         => $message->id(),
				'date'       => $post ? $post->post_date : '',
				'form'       => (string) $message->channel,
				'subject'    => (string) $message->subject,
				'from_name'  => (string) $message->from_name,
				'from_email' => (string) $message->from_email,
				'fields'     => $fields,
			];
		}, (array) \Flamingo_Inbound_Message::find($args));

		return [
			'success'  => true,
			'messages' => $messages,
			'total'    => (int) \Flamingo_Inbound_Message::count($args),
		];
	}

	/**
	 * Builds the create/update body from the tool input and base values.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @param array<string, mixed> $base  Current or default form, mail and additional settings.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	private function params(array $input, array $base): array
	{
		$mail = (array) ($base['mail'] ?? []);

		foreach (self::MAIL_FIELDS as $key => $prop) {
			if (isset($input[$key])) {
				$mail[$prop] = (string) $input[$key];
			}
		}

		$params = [
			'context' => 'save',
			'title' => sanitize_text_field((string) ($input['title'] ?? '')),
			'form'  => isset($input['form']) ? (string) $input['form'] : (string) ($base['form'] ?? ''),
			'mail'  => $mail,
		];

		if (isset($input['additional_settings']) || isset($base['additional_settings'])) {
			$params['additional_settings'] = (string) ($input['additional_settings'] ?? $base['additional_settings']);
		}

		return $params;
	}

	/**
	 * Form summary for the AI.
	 *
	 * @param array<string, mixed> $data Contact Form 7 REST response.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	private function describe(array $data): array
	{
		$props = (array) ($data['properties'] ?? []);
		$mail  = (array) ($props['mail'] ?? []);
		$form  = [
			'id'                  => (int) ($data['id'] ?? 0),
			'title'               => (string) ($data['title'] ?? ''),
			'shortcode'           => $this->shortcode((int) ($data['id'] ?? 0)),
			'form'                => $this->content($props['form'] ?? ''),
			'additional_settings' => $this->content($props['additional_settings'] ?? ''),
		];

		foreach (self::MAIL_FIELDS as $key => $prop) {
			$form[$key] = (string) ($mail[$prop] ?? '');
		}

		if (! empty($data['config_errors'])) {
			$form['config_errors'] = $data['config_errors'];
		}

		return $form;
	}

	/**
	 * Text of a form or additional-settings property. The REST API returns
	 * them as {content, fields|settings}; the stored value is the content.
	 *
	 * @param mixed $prop Property value.
	 *
	 * @return string
	 * @since x.x.x
	 */
	private function content($prop): string
	{
		return is_array($prop) ? (string) ($prop['content'] ?? '') : (string) $prop;
	}

	/**
	 * The shortcode that shows a form.
	 *
	 * @param int $id Form ID.
	 *
	 * @return string
	 * @since x.x.x
	 */
	private function shortcode(int $id): string
	{
		$form = $id ? \WPCF7_ContactForm::get_instance($id) : null;

		return $form ? (string) $form->shortcode() : '';
	}

	/**
	 * Flamingo channel slug of a form.
	 *
	 * @param int $formId Form ID.
	 *
	 * @return string
	 * @since x.x.x
	 */
	private function channelOf(int $formId): string
	{
		$meta = get_post_meta($formId, '_flamingo', true);
		$term = is_array($meta) && ! empty($meta['channel']) ? get_term((int) $meta['channel'], \Flamingo_Inbound_Message::channel_taxonomy) : null;

		return $term && ! is_wp_error($term) ? (string) $term->slug : '';
	}
}
