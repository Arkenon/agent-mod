<?php

/**
 * WooCommerce ability service.
 *
 * WooCommerce registers abilities for the basics (query, create, update and
 * delete products; query orders, change their status, add notes). These
 * tools cover the rest of the daily store work: customers, coupons,
 * variations, product categories and attributes, stock, refunds, sales
 * reports, shipping zones and tax rates.
 *
 * Every tool runs WooCommerce's own REST API (wc/v3) internally as the
 * current user, so WooCommerce's validation, capability checks, hooks and
 * caches apply exactly as in wp-admin. The tools are declared in one table
 * (definitions()) and run by one executor. Registered only while WooCommerce
 * is active.
 *
 * @package AgentMod
 * @subpackage Services
 * @since x.x.x
 */

namespace AgentMod\Services;

use AgentMod\Common\AbilityHelper;
use AgentMod\Common\Constants;

defined('ABSPATH') || exit;

class WooCommerceAbilityService
{
	/**
	 * WooCommerce REST namespace.
	 *
	 * @var string
	 * @since x.x.x
	 */
	private const API = '/wc/v3';

	/**
	 * Items per page for list tools.
	 *
	 * @var int
	 * @since x.x.x
	 */
	private const PER_PAGE = 20;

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
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 * @since x.x.x
	 */
	public static function isAvailable(): bool
	{
		return class_exists('WooCommerce') && function_exists('wc_get_product');
	}

	/**
	 * Registers the WooCommerce abilities.
	 *
	 * @return void
	 * @since x.x.x
	 */
	public function registerAbilities(): void
	{
		if (! function_exists('wp_register_ability') || ! self::isAvailable()) {
			return;
		}

		foreach ($this->definitions() as $name => $def) {
			$args = [
				'label'               => $def['label'],
				'description'         => $def['description'],
				'category'            => Constants::WOOCOMMERCE_ABILITY_CATEGORY,
				'execute_callback'    => function ($input = null) use ($def) {
					return $this->run($def, AbilityHelper::toArray($input));
				},
				'permission_callback' => static function ($input = null): bool {
					return current_user_can('manage_woocommerce');
				},
				'meta'                => 'GET' === $def['method'] ? AbilityHelper::readMeta() : AbilityHelper::writeMeta(! empty($def['destructive'])),
			];

			// Tools without input get no schema: WP_Ability rejects a null input
			// when a schema is present, and AI apps call such tools without arguments.
			if ($def['input']) {
				$args['input_schema'] = ['type' => 'object', 'properties' => $def['input']];

				if (! empty($def['required'])) {
					$args['input_schema']['required'] = $def['required'];
				}
			}

			wp_register_ability('agent-mod/' . $name, $args);
		}
	}

	/**
	 * Runs one tool: fills the route placeholders from the input, sends the
	 * rest as query or body parameters and trims the response.
	 *
	 * @param array<string, mixed> $def   Tool definition.
	 * @param array<string, mixed> $input Ability input.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	private function run(array $def, array $input): array
	{
		$route = $def['route'];

		foreach ($input as $key => $value) {
			if (false !== strpos($route, '{' . $key . '}')) {
				$route = str_replace('{' . $key . '}', (string) absint($value), $route);
				unset($input[$key]);
			}
		}

		if (preg_match('/\{([a-z_]+)\}/', $route, $missing)) {
			return AbilityHelper::fail(sprintf(
				/* translators: %s: parameter name. */
				__('%s is required.', 'agent-mod'),
				$missing[1]
			));
		}

		if (isset($def['prepare'])) {
			$input = ($def['prepare'])($input);

			if (is_string($input)) {
				return AbilityHelper::fail($input);
			}
		}

		if ('GET' === $def['method']) {
			$input += ['per_page' => self::PER_PAGE];

			if (isset($input['page'])) {
				$input['page'] = max(1, absint($input['page']));
			}
		}

		// Keys starting with "_" are internal (for the after callback), not request parameters.
		$params = array_filter($input, static function ($key): bool {
			return 0 !== strpos((string) $key, '_');
		}, ARRAY_FILTER_USE_KEY);

		$data = AbilityHelper::rest($def['method'], self::API . $route, $params);

		if (is_wp_error($data)) {
			return AbilityHelper::fail($data);
		}

		if (isset($def['after'])) {
			$data = ($def['after'])($data, $input);
		}

		$key = $def['key'] ?? 'result';

		if (! empty($def['fields'])) {
			$data = $this->isList($data)
				? array_map(function ($item) use ($def) {
					return $this->pick((array) $item, $def['fields']);
				}, (array) $data)
				: $this->pick((array) $data, $def['fields']);
		}

		$result = ['success' => true, $key => $data];

		if ($this->isList($data) && 'GET' === $def['method']) {
			$result['count'] = count($data);
		}

		if (! empty($def['message'])) {
			$result['message'] = $def['message'];
		}

		return $result;
	}

	/**
	 * Keeps the listed fields of a response item.
	 *
	 * @param array<string, mixed> $item   Response item.
	 * @param string[]             $fields Field names.
	 *
	 * @return array<string, mixed>
	 * @since x.x.x
	 */
	private function pick(array $item, array $fields): array
	{
		return array_intersect_key($item, array_flip($fields));
	}

	/**
	 * Whether a response is a list of items.
	 *
	 * @param mixed $data Response data.
	 *
	 * @return bool
	 * @since x.x.x
	 */
	private function isList($data): bool
	{
		return is_array($data) && array_keys($data) === range(0, count($data) - 1) && (empty($data) || is_array(reset($data)));
	}

	/**
	 * The tool table.
	 *
	 * Keys: label, description, method, route ({placeholders} come from the
	 * input), input (schema properties), required, fields (response fields to
	 * keep), key (result key), destructive, prepare (input → params or error),
	 * after (response → data), message.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since x.x.x
	 */
	private function definitions(): array
	{
		$page    = ['type' => 'integer', 'default' => 1, 'description' => __('Page number, 1 or higher.', 'agent-mod')];
		$search  = ['type' => 'string', 'description' => __('Optional search text.', 'agent-mod')];
		$money   = static function (string $what): array {
			return ['type' => 'string', 'description' => $what . ' ' . __('As a decimal number in text, e.g. "19.90".', 'agent-mod')];
		};
		$address = [
			'type'        => 'object',
			'description' => __('Address fields to set; omitted fields keep their value.', 'agent-mod'),
			'properties'  => array_fill_keys(['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone'], ['type' => 'string']),
		];
		$period  = [
			'period'   => ['type' => 'string', 'enum' => ['week', 'month', 'last_month', 'year'], 'description' => __('Report period. Ignored when date_min is given. Default: week.', 'agent-mod')],
			'date_min' => ['type' => 'string', 'description' => __('Optional start date, YYYY-MM-DD.', 'agent-mod')],
			'date_max' => ['type' => 'string', 'description' => __('Optional end date, YYYY-MM-DD.', 'agent-mod')],
		];
		$customerFields = ['id', 'email', 'first_name', 'last_name', 'username', 'role', 'date_created', 'billing', 'shipping', 'is_paying_customer'];
		$couponInput    = [
			'code'                 => ['type' => 'string', 'description' => __('Coupon code customers enter.', 'agent-mod')],
			'discount_type'        => ['type' => 'string', 'enum' => ['percent', 'fixed_cart', 'fixed_product'], 'description' => __('percent, fixed_cart (amount off the cart) or fixed_product (amount off each product).', 'agent-mod')],
			'amount'               => $money(__('Discount amount or percentage.', 'agent-mod')),
			'description'          => ['type' => 'string'],
			'date_expires'         => ['type' => 'string', 'description' => __('Expiry date, YYYY-MM-DD. Empty for no expiry.', 'agent-mod')],
			'individual_use'       => ['type' => 'boolean', 'description' => __('true: cannot be combined with other coupons.', 'agent-mod')],
			'free_shipping'        => ['type' => 'boolean'],
			'minimum_amount'       => $money(__('Minimum cart subtotal.', 'agent-mod')),
			'maximum_amount'       => $money(__('Maximum cart subtotal.', 'agent-mod')),
			'usage_limit'          => ['type' => 'integer', 'description' => __('Total uses allowed.', 'agent-mod')],
			'usage_limit_per_user' => ['type' => 'integer'],
			'product_ids'          => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => __('Only these products.', 'agent-mod')],
			'product_categories'   => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => __('Only products in these category IDs.', 'agent-mod')],
			'email_restrictions'   => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => __('Only these customer e-mail addresses.', 'agent-mod')],
		];
		$couponFields   = ['id', 'code', 'amount', 'discount_type', 'description', 'date_expires', 'usage_count', 'usage_limit', 'usage_limit_per_user', 'individual_use', 'free_shipping', 'minimum_amount', 'maximum_amount', 'product_ids', 'product_categories', 'email_restrictions'];
		$variationInput = [
			'attributes'     => [
				'type'        => 'array',
				'description' => __('The attribute values that define this variation, e.g. [{"name":"Size","option":"L"}]. The product must already use these attributes for variations.', 'agent-mod'),
				'items'       => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'option' => ['type' => 'string']]],
			],
			'regular_price'  => $money(__('Regular price.', 'agent-mod')),
			'sale_price'     => $money(__('Sale price; empty text removes it.', 'agent-mod')),
			'sku'            => ['type' => 'string'],
			'manage_stock'   => ['type' => 'boolean'],
			'stock_quantity' => ['type' => 'integer'],
			'stock_status'   => ['type' => 'string', 'enum' => ['instock', 'outofstock', 'onbackorder']],
			'status'         => ['type' => 'string', 'enum' => ['publish', 'private', 'draft'], 'description' => __('publish (default) makes it purchasable.', 'agent-mod')],
			'description'    => ['type' => 'string'],
			'weight'         => ['type' => 'string'],
		];
		$variationFields = ['id', 'sku', 'price', 'regular_price', 'sale_price', 'status', 'stock_status', 'manage_stock', 'stock_quantity', 'attributes', 'description', 'weight'];
		$productId       = ['type' => 'integer', 'description' => __('Product ID from woocommerce/products-query.', 'agent-mod')];
		$categoryInput   = [
			'name'        => ['type' => 'string'],
			'slug'        => ['type' => 'string'],
			'parent'      => ['type' => 'integer', 'description' => __('Parent category ID; 0 for top level.', 'agent-mod')],
			'description' => ['type' => 'string'],
		];
		$dateParams = static function (array $input): array {
			if (! empty($input['date_min'])) {
				unset($input['period']);
			}

			return $input;
		};

		return [
			// Customers.
			'wc-list-customers'      => [
				'label'       => __('List WooCommerce Customers', 'agent-mod'),
				'description' => __('Lists the WooCommerce store customers with name, e-mail and billing/shipping addresses. Search by name or e-mail.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/customers',
				'input'       => ['search' => $search, 'page' => $page],
				'fields'      => $customerFields,
				'key'         => 'customers',
				'prepare'     => static function (array $input): array {
					return $input + ['role' => 'all', 'orderby' => 'registered_date', 'order' => 'desc'];
				},
			],
			'wc-get-customer'        => [
				'label'       => __('Get WooCommerce Customer', 'agent-mod'),
				'description' => __('Returns a WooCommerce customer with addresses, and their order count and total spent. Use woocommerce/orders-query with customer_id for their orders.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/customers/{id}',
				'input'       => ['id' => ['type' => 'integer', 'description' => __('Customer (user) ID.', 'agent-mod')]],
				'required'    => ['id'],
				'key'         => 'customer',
				'fields'      => array_merge($customerFields, ['orders_count', 'total_spent']),
				'after'       => static function ($data) {
					$data     = (array) $data;
					$customer = class_exists('WC_Customer') ? new \WC_Customer((int) ($data['id'] ?? 0)) : null;

					if ($customer) {
						$data['orders_count'] = $customer->get_order_count();
						$data['total_spent']  = $customer->get_total_spent();
					}

					return $data;
				},
			],
			'wc-create-customer'     => [
				'label'       => __('Create WooCommerce Customer', 'agent-mod'),
				'description' => __('Creates a WooCommerce customer account. WooCommerce sends the new account e-mail when its settings say so.', 'agent-mod'),
				'method'      => 'POST',
				'route'       => '/customers',
				'input'       => [
					'email'      => ['type' => 'string'],
					'first_name' => ['type' => 'string'],
					'last_name'  => ['type' => 'string'],
					'username'   => ['type' => 'string', 'description' => __('Optional; generated from the e-mail when the store allows it.', 'agent-mod')],
					'billing'    => $address,
					'shipping'   => $address,
				],
				'required'    => ['email'],
				'fields'      => $customerFields,
				'key'         => 'customer',
				'message'     => __('Customer created.', 'agent-mod'),
			],
			'wc-update-customer'     => [
				'label'       => __('Update WooCommerce Customer', 'agent-mod'),
				'description' => __('Changes a WooCommerce customer: name, e-mail, billing or shipping address. Fields that are not given keep their value.', 'agent-mod'),
				'method'      => 'PUT',
				'route'       => '/customers/{id}',
				'input'       => [
					'id'         => ['type' => 'integer'],
					'email'      => ['type' => 'string'],
					'first_name' => ['type' => 'string'],
					'last_name'  => ['type' => 'string'],
					'billing'    => $address,
					'shipping'   => $address,
				],
				'required'    => ['id'],
				'fields'      => $customerFields,
				'key'         => 'customer',
				'destructive' => true,
				'message'     => __('Customer updated.', 'agent-mod'),
			],

			// Coupons.
			'wc-list-coupons'        => [
				'label'       => __('List WooCommerce Coupons', 'agent-mod'),
				'description' => __('Lists the WooCommerce discount coupons with code, discount, expiry date, restrictions and how often they were used.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/coupons',
				'input'       => ['search' => $search, 'page' => $page],
				'fields'      => $couponFields,
				'key'         => 'coupons',
			],
			'wc-create-coupon'       => [
				'label'       => __('Create WooCommerce Coupon', 'agent-mod'),
				'description' => __('Creates a WooCommerce discount coupon, e.g. 10% off with code SUMMER10 until a date, with optional minimum spend, product, category and usage limits.', 'agent-mod'),
				'method'      => 'POST',
				'route'       => '/coupons',
				'input'       => $couponInput,
				'required'    => ['code', 'amount'],
				'fields'      => $couponFields,
				'key'         => 'coupon',
				'message'     => __('Coupon created.', 'agent-mod'),
			],
			'wc-update-coupon'       => [
				'label'       => __('Update WooCommerce Coupon', 'agent-mod'),
				'description' => __('Changes a WooCommerce coupon. Fields that are not given keep their value.', 'agent-mod'),
				'method'      => 'PUT',
				'route'       => '/coupons/{id}',
				'input'       => ['id' => ['type' => 'integer', 'description' => __('Coupon ID from wc-list-coupons.', 'agent-mod')]] + $couponInput,
				'required'    => ['id'],
				'fields'      => $couponFields,
				'key'         => 'coupon',
				'destructive' => true,
				'message'     => __('Coupon updated.', 'agent-mod'),
			],
			'wc-delete-coupon'       => [
				'label'       => __('Delete WooCommerce Coupon', 'agent-mod'),
				'description' => __('Permanently deletes a WooCommerce coupon. Customers can no longer use its code.', 'agent-mod'),
				'method'      => 'DELETE',
				'route'       => '/coupons/{id}',
				'input'       => ['id' => ['type' => 'integer']],
				'required'    => ['id'],
				'prepare'     => static function (array $input): array {
					return ['force' => true];
				},
				'fields'      => ['id', 'code'],
				'key'         => 'deleted',
				'destructive' => true,
				'message'     => __('Coupon deleted.', 'agent-mod'),
			],

			// Variations.
			'wc-list-product-variations'  => [
				'label'       => __('List Product Variations', 'agent-mod'),
				'description' => __('Lists the variations of a variable WooCommerce product (e.g. sizes and colors) with their attributes, price, SKU and stock.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/products/{product_id}/variations',
				'input'       => ['product_id' => $productId, 'page' => $page],
				'required'    => ['product_id'],
				'prepare'     => static function (array $input): array {
					return $input + ['per_page' => 100];
				},
				'fields'      => $variationFields,
				'key'         => 'variations',
			],
			'wc-create-product-variation' => [
				'label'       => __('Create Product Variation', 'agent-mod'),
				'description' => __('Adds a variation to a variable WooCommerce product, e.g. size L in red with its own price, SKU and stock. The product needs the attributes set up for variations first (woocommerce/product-update).', 'agent-mod'),
				'method'      => 'POST',
				'route'       => '/products/{product_id}/variations',
				'input'       => ['product_id' => $productId] + $variationInput,
				'required'    => ['product_id', 'attributes'],
				'fields'      => $variationFields,
				'key'         => 'variation',
				'message'     => __('Variation created.', 'agent-mod'),
			],
			'wc-update-product-variation' => [
				'label'       => __('Update Product Variation', 'agent-mod'),
				'description' => __('Changes a variation of a variable WooCommerce product: price, sale price, SKU, stock or status.', 'agent-mod'),
				'method'      => 'PUT',
				'route'       => '/products/{product_id}/variations/{variation_id}',
				'input'       => ['product_id' => $productId, 'variation_id' => ['type' => 'integer', 'description' => __('Variation ID from wc-list-product-variations.', 'agent-mod')]] + $variationInput,
				'required'    => ['product_id', 'variation_id'],
				'fields'      => $variationFields,
				'key'         => 'variation',
				'destructive' => true,
				'message'     => __('Variation updated.', 'agent-mod'),
			],
			'wc-delete-product-variation' => [
				'label'       => __('Delete Product Variation', 'agent-mod'),
				'description' => __('Permanently deletes a variation of a variable WooCommerce product.', 'agent-mod'),
				'method'      => 'DELETE',
				'route'       => '/products/{product_id}/variations/{variation_id}',
				'input'       => ['product_id' => $productId, 'variation_id' => ['type' => 'integer']],
				'required'    => ['product_id', 'variation_id'],
				'prepare'     => static function (array $input): array {
					return ['force' => true];
				},
				'fields'      => ['id', 'sku'],
				'key'         => 'deleted',
				'destructive' => true,
				'message'     => __('Variation deleted.', 'agent-mod'),
			],

			// Stock.
			'wc-update-stock'        => [
				'label'       => __('Update Product Stock', 'agent-mod'),
				'description' => __('Sets the stock quantity of several WooCommerce products or variations at once and turns on stock management for them. WooCommerce updates the stock status (in stock / out of stock) itself.', 'agent-mod'),
				'method'      => 'POST',
				'route'       => '/products/batch',
				'input'       => [
					'items' => [
						'type'        => 'array',
						'description' => __('One entry per product or variation.', 'agent-mod'),
						'items'       => [
							'type'       => 'object',
							'required'   => ['product_id', 'stock_quantity'],
							'properties' => [
								'product_id'     => ['type' => 'integer'],
								'variation_id'   => ['type' => 'integer', 'description' => __('Set for a variation of a variable product.', 'agent-mod')],
								'stock_quantity' => ['type' => 'integer'],
							],
						],
					],
				],
				'required'    => ['items'],
				'prepare'     => [$this, 'prepareStock'],
				'after'       => [$this, 'afterStock'],
				'key'         => 'updated',
				'destructive' => true,
			],

			// Categories and attributes.
			'wc-list-product-categories'  => [
				'label'       => __('List Product Categories', 'agent-mod'),
				'description' => __('Lists the WooCommerce product categories with ID, parent, slug and product count.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/products/categories',
				'input'       => ['search' => $search, 'page' => $page],
				'prepare'     => static function (array $input): array {
					return $input + ['per_page' => 100];
				},
				'fields'      => ['id', 'name', 'slug', 'parent', 'description', 'count'],
				'key'         => 'categories',
			],
			'wc-create-product-category'  => [
				'label'       => __('Create Product Category', 'agent-mod'),
				'description' => __('Creates a WooCommerce product category, optionally under a parent category.', 'agent-mod'),
				'method'      => 'POST',
				'route'       => '/products/categories',
				'input'       => $categoryInput,
				'required'    => ['name'],
				'fields'      => ['id', 'name', 'slug', 'parent', 'description'],
				'key'         => 'category',
				'message'     => __('Category created.', 'agent-mod'),
			],
			'wc-update-product-category'  => [
				'label'       => __('Update Product Category', 'agent-mod'),
				'description' => __('Renames or moves a WooCommerce product category, or changes its slug or description.', 'agent-mod'),
				'method'      => 'PUT',
				'route'       => '/products/categories/{id}',
				'input'       => ['id' => ['type' => 'integer']] + $categoryInput,
				'required'    => ['id'],
				'fields'      => ['id', 'name', 'slug', 'parent', 'description'],
				'key'         => 'category',
				'destructive' => true,
				'message'     => __('Category updated.', 'agent-mod'),
			],
			'wc-list-product-attributes'  => [
				'label'       => __('List Product Attributes', 'agent-mod'),
				'description' => __('Lists the global WooCommerce product attributes (e.g. Color, Size) with their terms (Red, Blue; S, M, L), used for variations and filters.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/products/attributes',
				'input'       => [],
				'after'       => static function ($data) {
					return array_map(static function ($attribute): array {
						$attribute = (array) $attribute;
						$terms     = AbilityHelper::rest('GET', self::API . '/products/attributes/' . (int) $attribute['id'] . '/terms', ['per_page' => 100]);

						return [
							'id'    => (int) $attribute['id'],
							'name'  => (string) ($attribute['name'] ?? ''),
							'slug'  => (string) ($attribute['slug'] ?? ''),
							'terms' => is_wp_error($terms) ? [] : array_map(static function ($term): array {
								$term = (array) $term;

								return ['id' => (int) $term['id'], 'name' => (string) $term['name'], 'count' => (int) ($term['count'] ?? 0)];
							}, (array) $terms),
						];
					}, (array) $data);
				},
				'key'         => 'attributes',
			],

			// Refunds.
			'wc-list-order-refunds'  => [
				'label'       => __('List Order Refunds', 'agent-mod'),
				'description' => __('Lists the refunds of a WooCommerce order with amount, reason, date and refunded items.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/orders/{order_id}/refunds',
				'input'       => ['order_id' => ['type' => 'integer', 'description' => __('Order ID from woocommerce/orders-query.', 'agent-mod')]],
				'required'    => ['order_id'],
				'fields'      => ['id', 'date_created', 'amount', 'reason', 'refunded_by', 'refunded_payment', 'line_items'],
				'key'         => 'refunds',
			],

			// Reports.
			'wc-get-sales-report'    => [
				'label'       => __('Get WooCommerce Sales Report', 'agent-mod'),
				'description' => __('Returns the store\'s sales for a period: total and net sales, orders, items sold, refunds, shipping, discounts and average order value, with a per-day breakdown.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/reports/sales',
				'input'       => $period,
				'prepare'     => $dateParams,
				'key'         => 'report',
				'after'       => static function ($data) {
					$data = (array) $data;

					return (array) ($data[0] ?? $data);
				},
			],
			'wc-get-top-sellers'     => [
				'label'       => __('Get WooCommerce Top Sellers', 'agent-mod'),
				'description' => __('Returns the best-selling WooCommerce products of a period with the quantity sold.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/reports/top_sellers',
				'input'       => $period,
				'prepare'     => $dateParams,
				'key'         => 'products',
			],
			'wc-get-store-totals'    => [
				'label'       => __('Get WooCommerce Store Totals', 'agent-mod'),
				'description' => __('Returns store-wide counts: orders by status, products by type, customers and coupons. A quick overview of the store.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/reports/orders/totals',
				'input'       => [],
				'key'         => 'totals',
				'after'       => static function ($orders) {
					$totals = ['orders' => $orders];

					foreach (['products', 'customers', 'coupons'] as $what) {
						$data            = AbilityHelper::rest('GET', self::API . '/reports/' . $what . '/totals');
						$totals[$what]   = is_wp_error($data) ? [] : $data;
					}

					return $totals;
				},
			],

			// Shipping and taxes.
			'wc-list-shipping-zones' => [
				'label'       => __('List Shipping Zones', 'agent-mod'),
				'description' => __('Lists the WooCommerce shipping zones with their regions and shipping methods (flat rate, free shipping, local pickup) and costs.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/shipping/zones',
				'input'       => [],
				'key'         => 'zones',
				'after'       => static function ($zones) {
					return array_map(static function ($zone): array {
						$zone      = (array) $zone;
						$id        = (int) $zone['id'];
						$locations = AbilityHelper::rest('GET', self::API . '/shipping/zones/' . $id . '/locations');
						$methods   = AbilityHelper::rest('GET', self::API . '/shipping/zones/' . $id . '/methods');

						return [
							'id'        => $id,
							'name'      => (string) ($zone['name'] ?? ''),
							'locations' => is_wp_error($locations) ? [] : array_map(static function ($l): array {
								$l = (array) $l;

								return ['code' => $l['code'] ?? '', 'type' => $l['type'] ?? ''];
							}, (array) $locations),
							'methods'   => is_wp_error($methods) ? [] : array_map(static function ($m): array {
								$m        = (array) $m;
								$settings = (array) ($m['settings'] ?? []);

								return [
									'instance_id' => (int) ($m['instance_id'] ?? 0),
									'method'      => (string) ($m['method_id'] ?? ''),
									'title'       => (string) ($m['title'] ?? ''),
									'enabled'     => ! empty($m['enabled']),
									'cost'        => isset($settings['cost']['value']) ? (string) $settings['cost']['value'] : '',
									'min_amount'  => isset($settings['min_amount']['value']) ? (string) $settings['min_amount']['value'] : '',
								];
							}, (array) $methods),
						];
					}, (array) $zones);
				},
			],
			'wc-list-tax-rates'      => [
				'label'       => __('List Tax Rates', 'agent-mod'),
				'description' => __('Lists the WooCommerce tax rates with country, state, rate, name and tax class.', 'agent-mod'),
				'method'      => 'GET',
				'route'       => '/taxes',
				'input'       => ['page' => $page],
				'prepare'     => static function (array $input): array {
					return $input + ['per_page' => 100];
				},
				'fields'      => ['id', 'country', 'state', 'postcodes', 'cities', 'rate', 'name', 'priority', 'compound', 'shipping', 'class'],
				'key'         => 'rates',
			],
		];
	}

	/**
	 * Splits stock updates into product and variation batch requests. The
	 * products batch goes through the route; variations are batched per
	 * parent product afterwards (afterStock).
	 *
	 * @param array<string, mixed> $input Ability input.
	 *
	 * @return array<string, mixed>|string Batch body, or an error message.
	 * @since x.x.x
	 */
	public function prepareStock(array $input)
	{
		$products   = [];
		$variations = [];

		foreach ((array) ($input['items'] ?? []) as $item) {
			$item      = AbilityHelper::toArray($item);
			$productId = absint($item['product_id'] ?? 0);

			if (! $productId || ! isset($item['stock_quantity'])) {
				return __('Every item needs product_id and stock_quantity.', 'agent-mod');
			}

			$update = ['manage_stock' => true, 'stock_quantity' => (int) $item['stock_quantity']];

			if (! empty($item['variation_id'])) {
				$variations[$productId][] = ['id' => absint($item['variation_id'])] + $update;
			} else {
				$products[] = ['id' => $productId] + $update;
			}
		}

		if (! $products && ! $variations) {
			return __('No items were given.', 'agent-mod');
		}

		return ['update' => $products, '_variations' => $variations];
	}

	/**
	 * Runs the variation batches and summarizes all stock updates.
	 *
	 * @param mixed                $data  Products batch response.
	 * @param array<string, mixed> $input Batch body from prepareStock().
	 *
	 * @return array<int, array<string, mixed>>
	 * @since x.x.x
	 */
	public function afterStock($data, array $input): array
	{
		$summary = static function ($item, int $parent = 0): array {
			$item = (array) $item;

			if (! empty($item['error'])) {
				return ['id' => (int) ($item['id'] ?? 0), 'error' => (string) ($item['error']['message'] ?? __('Failed.', 'agent-mod'))];
			}

			return array_filter([
				'id'             => (int) ($item['id'] ?? 0),
				'product_id'     => $parent ?: null,
				'stock_quantity' => $item['stock_quantity'] ?? null,
				'stock_status'   => $item['stock_status'] ?? null,
			], static function ($v): bool {
				return null !== $v;
			});
		};

		$results = array_map($summary, (array) ($data['update'] ?? []));

		foreach ((array) ($input['_variations'] ?? []) as $parent => $updates) {
			$batch = AbilityHelper::rest('POST', self::API . '/products/' . (int) $parent . '/variations/batch', ['update' => $updates]);

			if (is_wp_error($batch)) {
				$results[] = ['product_id' => (int) $parent, 'error' => $batch->get_error_message()];
				continue;
			}

			foreach ((array) ($batch['update'] ?? []) as $item) {
				$results[] = $summary($item, (int) $parent);
			}
		}

		return $results;
	}
}
