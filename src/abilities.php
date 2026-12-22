<?php
if (!defined('ABSPATH')) {
	exit;
}

use OasiscatalogImporter\Api;
use OasiscatalogImporter\Main;
use OasiscatalogImporter\Config as OasisConfig;

if (!function_exists('wp_register_ability') || !function_exists('wp_register_ability_category')) {
	return;
}

add_action('wp_abilities_api_categories_init', 'oasis_import_register_ability_categories');
function oasis_import_register_ability_categories() {
	wp_register_ability_category(
		'oasiscatalog-importer',
		[
			'label'       => 'Oasiscatalog Importer',
			'description' => 'Abilities for configuring, diagnosing, and operating the Oasiscatalog WooCommerce product importer.',
		]
	);
}

add_action('wp_abilities_api_init', 'oasis_import_register_abilities');
function oasis_import_register_abilities() {
	wp_register_ability(
		'oasiscatalog/get-status',
		[
			'label'               => 'Get Oasis import status',
			'description'         => 'Returns current import lock state, progress percentages, last run timestamps, and WP-Cron schedule status.',
			'category'            => 'oasiscatalog-importer',
			'permission_callback' => 'oasis_import_ability_can_manage_wc',
			'execute_callback'    => 'oasis_import_ability_get_status',
			'output_schema'       => [
				'type'       => 'object',
				'properties' => [
					'plugin_version'       => ['type' => 'string'],
					'is_running'           => ['type' => 'boolean'],
					'can_run_import_today' => ['type' => 'boolean'],
					'needs_stock_update'   => ['type' => 'boolean'],
					'wp_cron_enabled'      => ['type' => 'boolean'],
					'next_wp_cron_run'     => ['type' => 'string'],
					'progress'             => [
						'type'       => 'object',
						'properties' => [
							'total'      => ['type' => 'integer'],
							'item'       => ['type' => 'integer'],
							'step'       => ['type' => 'integer'],
							'steps'      => ['type' => 'integer'],
							'step_item'  => ['type' => 'integer'],
							'step_total' => ['type' => 'integer'],
							'p_total'    => ['type' => 'number'],
							'p_step'     => ['type' => 'number'],
							'date'       => ['type' => 'string'],
							'date_step'  => ['type' => 'string'],
							'date_stock' => ['type' => 'string'],
						],
					],
				],
			],
			'meta'                => [
				'annotations'  => [
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				],
				'public'       => true,
				'show_in_rest' => true,
			],
		]
	);

	wp_register_ability(
		'oasiscatalog/check-environment',
		[
			'label'               => 'Check Oasis importer environment',
			'description'         => 'Runs diagnostic checks for PHP, WordPress, WooCommerce versions, free disk space (25 GB+), upload directory permissions, WP-Cron state, and optional Oasis API connectivity.',
			'category'            => 'oasiscatalog-importer',
			'permission_callback' => 'oasis_import_ability_can_manage_wc',
			'execute_callback'    => 'oasis_import_ability_check_environment',
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'check_api' => [
						'type'        => 'boolean',
						'description' => 'Whether to perform a live API request to verify the configured API key.',
						'default'     => true,
					],
				],
			],
			'output_schema'       => [
				'type'       => 'object',
				'properties' => [
					'ok'                  => ['type' => 'boolean'],
					'php_version'         => ['type' => 'string'],
					'php_ok'              => ['type' => 'boolean'],
					'wp_version'          => ['type' => 'string'],
					'wp_ok'               => ['type' => 'boolean'],
					'woocommerce_active'  => ['type' => 'boolean'],
					'woocommerce_version' => ['type' => 'string'],
					'woocommerce_ok'      => ['type' => 'boolean'],
					'upload_dir'          => ['type' => 'string'],
					'upload_dir_exists'   => ['type' => 'boolean'],
					'upload_dir_writable' => ['type' => 'boolean'],
					'disk_free_gb'        => ['type' => ['number', 'null']],
					'disk_ok'             => ['type' => ['boolean', 'null']],
					'api_key_set'         => ['type' => 'boolean'],
					'api_user_id_set'     => ['type' => 'boolean'],
					'api_connected'       => ['type' => ['boolean', 'null']],
					'wp_cron_disabled'    => ['type' => 'boolean'],
					'issues'              => [
						'type'  => 'array',
						'items' => ['type' => 'string'],
					],
				],
			],
			'meta'                => [
				'annotations'  => [
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				],
				'public'       => true,
				'show_in_rest' => true,
			],
		]
	);

	wp_register_ability(
		'oasiscatalog/get-config',
		[
			'label'               => 'Get Oasis importer configuration',
			'description'         => 'Returns current plugin settings with the API key masked for safety, including category mappings.',
			'category'            => 'oasiscatalog-importer',
			'permission_callback' => 'oasis_import_ability_can_manage_options',
			'execute_callback'    => 'oasis_import_ability_get_config',
			'output_schema'       => [
				'type'       => 'object',
				'properties' => oasis_import_ability_config_schema_properties(false),
			],
			'meta'                => [
				'annotations'  => [
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				],
				'public'       => true,
				'show_in_rest' => true,
			],
		]
	);

	wp_register_ability(
		'oasiscatalog/update-config',
		[
			'label'               => 'Update Oasis importer configuration',
			'description'         => 'Updates one or more Oasiscatalog Importer settings (API key, User ID, limit, currency, categories, 1-to-many category mappings, price rules, and WP-Cron toggle). Saving settings resets the current import progress. The next import will start from the beginning.',
			'category'            => 'oasiscatalog-importer',
			'permission_callback' => 'oasis_import_ability_can_manage_options',
			'execute_callback'    => 'oasis_import_ability_update_config',
			'input_schema'        => [
				'type'       => 'object',
				'properties' => oasis_import_ability_config_schema_properties(true),
			],
			'output_schema'       => [
				'type'       => 'object',
				'properties' => [
					'updated_fields' => [
						'type'  => 'array',
						'items' => ['type' => 'string'],
					],
					'api_key_set'    => ['type' => 'boolean'],
					'api_key_masked' => ['type' => 'string'],
					'wp_cron_active' => ['type' => 'boolean'],
				],
			],
			'meta'                => [
				'annotations'  => [
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => true,
				],
				'public'       => true,
				'show_in_rest' => true,
			],
		]
	);

	wp_register_ability(
		'oasiscatalog/schedule-import',
		[
			'label'               => 'Schedule Oasis background import',
			'description'         => 'Schedules an immediate one-off WP-Cron background job to run full product import ("run") or stock update ("up").',
			'category'            => 'oasiscatalog-importer',
			'permission_callback' => 'oasis_import_ability_can_manage_options',
			'execute_callback'    => 'oasis_import_ability_schedule_import',
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'action' => [
						'type'        => 'string',
						'enum'        => ['run', 'up'],
						'description' => 'Import mode: "run" for product import, "up" for stock update.',
						'default'     => 'up',
					],
				],
			],
			'output_schema'       => [
				'type'       => 'object',
				'properties' => [
					'scheduled' => ['type' => 'boolean'],
					'action'    => ['type' => 'string'],
					'timestamp' => ['type' => 'integer'],
				],
			],
			'meta'                => [
				'annotations'  => [
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				],
				'public'       => true,
				'show_in_rest' => true,
			],
		]
	);

	wp_register_ability(
		'oasiscatalog/export-order',
		[
			'label'               => 'Export WooCommerce order to Oasis',
			'description'         => 'Uploads a WooCommerce order containing Oasis products to Oasiscatalog API and stores the resulting queue ID.',
			'category'            => 'oasiscatalog-importer',
			'permission_callback' => 'oasis_import_ability_can_manage_wc',
			'execute_callback'    => 'oasis_import_ability_export_order',
			'input_schema'        => [
				'type'       => 'object',
				'required'   => ['order_id'],
				'properties' => [
					'order_id' => [
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => 'WooCommerce order ID to export.',
					],
					'force'    => [
						'type'        => 'boolean',
						'description' => 'Re-export even if oasis_queue_id meta is already set.',
						'default'     => false,
					],
				],
			],
			'output_schema'       => [
				'type'       => 'object',
				'properties' => [
					'order_id' => ['type' => 'integer'],
					'queue_id' => ['type' => 'string'],
					'status'   => ['type' => 'string'],
				],
			],
			'meta'                => [
				'annotations'  => [
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				],
				'public'       => true,
				'show_in_rest' => true,
			],
		]
	);
}

function oasis_import_ability_config_schema_properties(bool $for_input = false) {
	$props = [];

	if ($for_input) {
		$props['api_key'] = [
			'type'        => 'string',
			'description' => 'Oasiscatalog API key from cabinet/integrations.',
		];
	} else {
		$props['api_key_set'] = [
			'type'        => 'boolean',
			'description' => 'Whether an Oasiscatalog API key is configured.',
		];
		$props['api_key_masked'] = [
			'type'        => 'string',
			'description' => 'Masked API key (only last 4 characters visible).',
		];
	}

	return $props + [
		'api_user_id'       => [
			'type'        => 'string',
			'description' => 'Oasiscatalog User ID (required to export WooCommerce orders to Oasis).',
		],
		'currency'          => [
			'type'        => 'string',
			'description' => 'Currency code for imported prices (e.g. "rub").',
		],
		'limit'             => [
			'type'        => ['integer', 'null'],
			'minimum'     => 0,
			'description' => 'Products processed per single import run (5000 recommended for batch imports; null or 0 = no limit).',
		],
		'is_import_run'     => [
			'type'        => 'boolean',
			'description' => 'Enable built-in hourly WP-Cron import schedule. Disable when using system crontab.',
		],
		'is_import_anytime' => [
			'type'        => 'boolean',
			'description' => 'Allow running full product import more than once per day.',
		],
		'categories'        => [
			'type'        => 'array',
			'items'       => ['type' => 'integer'],
			'description' => 'Oasis category IDs to import. Empty array imports all main categories.',
		],
		'cat_relation'      => [
			'type'        => 'array',
			'items'       => [
				'type'    => 'string',
				'pattern' => '^[1-9][0-9]*_[1-9][0-9]*$',
			],
			'description' => '1-to-many category mappings formatted as "<oasis_category_id>_<wc_term_id>" (e.g. ["5317_2977", "5317_158"]). Replaces all existing category mappings; pass an empty array to clear all mappings.',
		],
		'category_rel'      => [
			'type'        => ['integer', 'null'],
			'description' => 'Default WooCommerce product_cat term ID used when an Oasis category has no explicit mapping.',
		],
		'price_factor'      => [
			'type'        => ['number', 'null'],
			'description' => 'Price multiplier. Use 1.2 for a 20% markup.',
		],
		'price_increase'    => [
			'type'        => ['number', 'null'],
			'description' => 'Fixed amount added to every product price (e.g. 100 adds 100 in the configured currency).',
		],
		'is_price_dealer'   => [
			'type'        => 'boolean',
			'description' => 'Use Oasis dealer prices instead of retail prices.',
		],
		'is_no_vat'         => [
			'type'        => 'boolean',
			'description' => 'Exclude VAT from imported prices.',
		],
		'is_not_on_order'   => [
			'type'        => 'boolean',
			'description' => 'Exclude products available only "to order".',
		],
		'is_not_defect'     => [
			'type'        => 'boolean',
			'description' => 'Exclude defective/clearance products.',
		],
		'is_show_stopped'   => [
			'type'        => 'boolean',
			'description' => 'Include discontinued products that still have remaining stock.',
		],
		'is_not_wh_remote'  => [
			'type'        => 'boolean',
			'description' => 'Exclude remote warehouse stock (use Moscow stock only).',
		],
		'is_not_up_cat'     => [
			'type'        => 'boolean',
			'description' => 'Do not overwrite WooCommerce categories on already imported products.',
		],
		'is_brands'         => [
			'type'        => 'boolean',
			'description' => 'Import and assign product brands.',
		],
		'is_branding'       => [
			'type'        => 'boolean',
			'description' => 'Enable the Oasis branding widget on product/checkout pages.',
		],
		'is_up_photo'       => [
			'type'        => 'boolean',
			'description' => 'Force re-updating photos on existing products (slows down import).',
		],
		'is_cdn_photo'      => [
			'type'        => 'boolean',
			'description' => 'Serve product images directly from Oasis CDN without downloading locally.',
		],
		'is_fast_import'    => [
			'type'        => 'boolean',
			'description' => 'Import products without photos. Automatically resets to false after a full import finishes.',
		],
		'is_without_quotes' => [
			'type'        => 'boolean',
			'description' => 'Strip quotation marks from imported product names.',
		],
		'is_comments'       => [
			'type'        => 'boolean',
			'description' => 'Enable WooCommerce product reviews on imported products.',
		],
		'is_disable_sales'  => [
			'type'        => 'boolean',
			'description' => 'Hide old/sale prices on imported products.',
		],
		'price_from'        => [
			'type'        => ['number', 'null'],
			'description' => 'Minimum product price filter (null = no lower bound).',
		],
		'price_to'          => [
			'type'        => ['number', 'null'],
			'description' => 'Maximum product price filter (null = no upper bound).',
		],
		'rating'            => [
			'type'        => ['integer', 'null'],
			'enum'        => [1, 2, 3, null],
			'description' => 'Product filter. 1 = new products, 2 = bestsellers, 3 = discounted, null = all.',
		],
		'grouping'          => [
			'type'        => ['integer', 'null'],
			'enum'        => [1, null],
			'description' => '1 = group by color, null = group by color and size. Changing this setting may recreate imported products.',
		],
	];
}

function oasis_import_ability_can_manage_options() {
	return current_user_can('manage_options');
}

function oasis_import_ability_can_manage_wc() {
	return current_user_can('manage_options') || current_user_can('manage_woocommerce') || current_user_can('shop_manager');
}

function oasis_import_ability_mask_secret($value) {
	$value = (string) $value;
	$len   = strlen($value);
	if ($len === 0) {
		return '';
	}
	if ($len <= 4) {
		return str_repeat('*', $len);
	}
	return str_repeat('*', max(4, $len - 4)) . substr($value, -4);
}

function oasis_import_ability_get_status() {
	$cf = new OasisConfig(['init' => true]);

	$bar = $cf->getOptBar();
	$opt = $cf->progress;

	$raw_options = get_option('oasis_import_options', []);
	$next_run    = wp_next_scheduled('oasis_import_schedule', [null]);

	return [
		'plugin_version'       => OasisConfig::VERSION,
		'is_running'           => $bar['is_process'],
		'can_run_import_today' => $cf->checkPermissionImport(),
		'needs_stock_update'   => $cf->checkNeedUpStock(),
		'wp_cron_enabled'      => !empty($raw_options['is_import_run']),
		'next_wp_cron_run'     => $next_run ? wp_date('Y-m-d H:i:s', $next_run) : '',
		'progress'             => [
			'total'      => (int) ($opt['total'] ?? 0),
			'item'       => (int) ($opt['item'] ?? 0),
			'step'       => (int) ($opt['step'] ?? 0),
			'steps'      => $bar['steps'],
			'step_item'  => (int) ($opt['step_item'] ?? 0),
			'step_total' => (int) ($opt['step_total'] ?? 0),
			'p_total'    => (float) $bar['p_total'],
			'p_step'     => (float) $bar['p_step'],
			'date'       => (string) ($opt['date'] ?? ''),
			'date_step'  => (string) ($opt['date_step'] ?? ''),
			'date_stock' => (string) ($opt['date_stock'] ?? ''),
		],
	];
}

function oasis_import_ability_check_environment($input = []) {
	$cf        = new OasisConfig(['init' => true]);
	$check_api = !is_array($input) || !array_key_exists('check_api', $input) || !empty($input['check_api']);

	$php_version = PHP_VERSION;
	$php_ok      = version_compare($php_version, '7.4', '>=');

	$wp_version = get_bloginfo('version');
	$wp_ok      = version_compare($wp_version, '5.8', '>=');

	$wc_active  = class_exists('WooCommerce');
	$wc_version = ($wc_active && defined('WC_VERSION')) ? WC_VERSION : '';
	$wc_ok      = $wc_active && !empty($wc_version) && version_compare($wc_version, '5.9', '>=');

	$upload_dir          = $cf->upload_path;
	$upload_dir_exists   = is_dir($upload_dir);
	$upload_dir_writable = $upload_dir_exists && is_writable($upload_dir);

	$disk_free_gb = null;
	$disk_ok      = null;
	$disk_target  = $upload_dir_exists ? $upload_dir : ABSPATH;
	if (function_exists('disk_free_space')) {
		$bytes = @disk_free_space($disk_target);
		if ($bytes !== false) {
			$disk_free_gb = round($bytes / (1024 * 1024 * 1024), 2);
			$disk_ok      = $disk_free_gb >= 25.0;
		}
	}

	$api_key_set     = !empty($cf->api_key);
	$api_user_id_set = !empty($cf->api_user_id);
	$api_connected   = null;
	if ($check_api && $api_key_set) {
		try {
			$api_connected = $cf->checkApi();
		} catch (\Throwable $e) {
			$api_connected = false;
		}
	}

	$wp_cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;

	$issues = [];
	if (!$php_ok) {
		$issues[] = 'PHP version must be 7.4 or higher.';
	}
	if (!$wp_ok) {
		$issues[] = 'WordPress version must be 5.8 or higher.';
	}
	if (!$wc_active) {
		$issues[] = 'WooCommerce is not active.';
	} elseif (!$wc_ok) {
		$issues[] = 'WooCommerce version must be 5.9 or higher.';
	}
	if (!$upload_dir_exists) {
		$issues[] = 'Upload directory does not exist: ' . $upload_dir;
	} elseif (!$upload_dir_writable) {
		$issues[] = 'Upload directory is not writable: ' . $upload_dir;
	}
	if ($disk_ok === false) {
		$issues[] = 'Less than 25 GB of free disk space available (' . $disk_free_gb . ' GB).';
	}
	if (!$api_key_set) {
		$issues[] = 'Oasis API key is not configured.';
	} elseif ($api_connected === false) {
		$issues[] = 'Oasis API key failed connectivity check.';
	}

	return [
		'ok'                  => empty($issues),
		'php_version'         => $php_version,
		'php_ok'              => $php_ok,
		'wp_version'          => $wp_version,
		'wp_ok'               => $wp_ok,
		'woocommerce_active'  => $wc_active,
		'woocommerce_version' => $wc_version,
		'woocommerce_ok'      => $wc_ok,
		'upload_dir'          => $upload_dir,
		'upload_dir_exists'   => $upload_dir_exists,
		'upload_dir_writable' => $upload_dir_writable,
		'disk_free_gb'        => $disk_free_gb,
		'disk_ok'             => $disk_ok,
		'api_key_set'         => $api_key_set,
		'api_user_id_set'     => $api_user_id_set,
		'api_connected'       => $api_connected,
		'wp_cron_disabled'    => $wp_cron_disabled,
		'issues'              => $issues,
	];
}

function oasis_import_ability_get_config() {
	$cf          = new OasisConfig(['init' => true]);
	$raw_options = get_option('oasis_import_options', []);

	$cat_relation = [];
	foreach ($cf->categories_rel as $oasis_cat_id => $rels) {
		foreach ($rels as $rel) {
			$cat_relation[] = $oasis_cat_id . '_' . $rel['id'];
		}
	}

	return [
		'api_key_set'       => !empty($cf->api_key),
		'api_key_masked'    => oasis_import_ability_mask_secret($cf->api_key),
		'api_user_id'       => (string) $cf->api_user_id,
		'currency'          => (string) $cf->currency,
		'limit'             => $cf->limit,
		'is_import_run'     => !empty($raw_options['is_import_run']),
		'is_import_anytime' => $cf->is_import_anytime,
		'categories'        => array_values(array_map('intval', $cf->categories)),
		'cat_relation'      => $cat_relation,
		'category_rel'      => $cf->category_rel,
		'price_factor'      => $cf->price_factor,
		'price_increase'    => $cf->price_increase,
		'is_price_dealer'   => $cf->is_price_dealer,
		'is_no_vat'         => $cf->is_no_vat,
		'is_not_on_order'   => $cf->is_not_on_order,
		'is_not_defect'     => $cf->is_not_defect,
		'is_show_stopped'   => $cf->is_show_stopped,
		'is_not_wh_remote'  => $cf->is_not_wh_remote,
		'is_not_up_cat'     => $cf->is_not_up_cat,
		'is_brands'         => $cf->is_brands,
		'is_branding'       => $cf->is_branding,
		'is_up_photo'       => $cf->is_up_photo,
		'is_cdn_photo'      => $cf->is_cdn_photo,
		'is_fast_import'    => $cf->is_fast_import,
		'is_without_quotes' => $cf->is_without_quotes,
		'is_comments'       => $cf->is_comments,
		'is_disable_sales'  => $cf->is_disable_sales,
		'price_from'        => $cf->price_from,
		'price_to'          => $cf->price_to,
		'rating'            => $cf->rating,
		'grouping'          => $cf->grouping,
	];
}

function oasis_import_ability_update_config($input = []) {
	if (!is_array($input) || empty($input)) {
		return new \WP_Error('oasis_empty_input', 'No configuration fields provided.');
	}

	$options = get_option('oasis_import_options', []);
	if (!is_array($options)) {
		$options = [];
	}

	$prev_import_run = !empty($options['is_import_run']);
	$updated_fields  = [];

	$string_fields = ['api_key', 'api_user_id', 'currency'];
	$int_fields    = ['limit', 'rating', 'grouping', 'category_rel'];
	$float_fields  = ['price_factor', 'price_increase', 'price_from', 'price_to'];
	$bool_fields   = [
		'is_import_run',
		'is_import_anytime',
		'is_price_dealer',
		'is_no_vat',
		'is_not_on_order',
		'is_not_defect',
		'is_show_stopped',
		'is_not_wh_remote',
		'is_not_up_cat',
		'is_brands',
		'is_branding',
		'is_up_photo',
		'is_cdn_photo',
		'is_fast_import',
		'is_without_quotes',
		'is_comments',
		'is_disable_sales',
	];

	foreach ($string_fields as $field) {
		if (array_key_exists($field, $input)) {
			$options[$field]  = sanitize_text_field(trim((string) $input[$field]));
			$updated_fields[] = $field;
		}
	}

	foreach ($int_fields as $field) {
		if (array_key_exists($field, $input)) {
			$options[$field]  = ($input[$field] === null || $input[$field] === '') ? '' : (int) $input[$field];
			$updated_fields[] = $field;
		}
	}

	foreach ($float_fields as $field) {
		if (array_key_exists($field, $input)) {
			$options[$field]  = ($input[$field] === null || $input[$field] === '') ? '' : (float) $input[$field];
			$updated_fields[] = $field;
		}
	}

	foreach ($bool_fields as $field) {
		if (array_key_exists($field, $input)) {
			if (!empty($input[$field])) {
				$options[$field] = '1';
			} else {
				unset($options[$field]);
			}
			$updated_fields[] = $field;
		}
	}

	if (array_key_exists('categories', $input) && is_array($input['categories'])) {
		$options['categories'] = array_values(array_unique(array_filter(array_map('intval', $input['categories']))));
		$updated_fields[]      = 'categories';
	}

	if (array_key_exists('cat_relation', $input)) {
		if (!is_array($input['cat_relation'])) {
			return new \WP_Error('oasis_invalid_cat_relation', 'cat_relation must be an array of "<oasis_category_id>_<wc_term_id>" strings.');
		}
		$sanitized_rel = [];
		foreach ($input['cat_relation'] as $rel) {
			if (!is_string($rel) || preg_match('/^[1-9][0-9]*_[1-9][0-9]*$/', $rel) !== 1) {
				return new \WP_Error(
					'oasis_invalid_cat_relation',
					sprintf('Invalid cat_relation entry: "%s". Expected "<oasis_category_id>_<wc_term_id>".', is_scalar($rel) ? (string) $rel : gettype($rel))
				);
			}
			$sanitized_rel[$rel] = $rel;
		}
		$options['cat_relation'] = array_values($sanitized_rel);
		$updated_fields[]        = 'cat_relation';
	}

	if (empty($updated_fields)) {
		return new \WP_Error('oasis_no_valid_fields', 'No recognized configuration fields provided.');
	}

	update_option('oasis_import_options', $options);

	$new_import_run = !empty($options['is_import_run']);
	if ($prev_import_run !== $new_import_run) {
		wp_unschedule_hook('oasis_import_schedule');
		if ($new_import_run) {
			wp_schedule_event(time(), 'hourly', 'oasis_import_schedule', [null]);
		}
	}

	$cf = new OasisConfig(['init' => true]);
	$cf->progressClear();

	return [
		'updated_fields' => $updated_fields,
		'api_key_set'    => !empty($cf->api_key),
		'api_key_masked' => oasis_import_ability_mask_secret($cf->api_key),
		'wp_cron_active' => (bool) wp_next_scheduled('oasis_import_schedule', [null]),
	];
}

function oasis_import_ability_schedule_import($input = []) {
	$action = (is_array($input) && !empty($input['action'])) ? (string) $input['action'] : 'up';
	if (!in_array($action, ['run', 'up'], true)) {
		return new \WP_Error('oasis_invalid_action', 'Action must be "run" or "up".');
	}

	$cf = new OasisConfig(['init' => true]);
	if (!$cf->checkKey()) {
		return new \WP_Error('oasis_missing_api_key', 'Oasis API key is not configured.');
	}

	if ($action === 'run' && !$cf->checkPermissionImport()) {
		return new \WP_Error(
			'oasis_import_once_per_day',
			'Full import already completed today. Enable is_import_anytime to override.'
		);
	}

	$timestamp = time();
	$scheduled = wp_schedule_single_event($timestamp, 'oasis_import_schedule', [$action]);
	if (is_wp_error($scheduled)) {
		return $scheduled;
	}

	return [
		'scheduled' => (bool) $scheduled,
		'action'    => $action,
		'timestamp' => $timestamp,
	];
}

function oasis_import_ability_export_order($input = []) {
	if (!function_exists('wc_get_order')) {
		return new \WP_Error('oasis_woocommerce_missing', 'WooCommerce is not active.');
	}

	$order_id = is_array($input) ? (int) ($input['order_id'] ?? 0) : 0;
	$force    = is_array($input) && !empty($input['force']);

	if ($order_id <= 0) {
		return new \WP_Error('oasis_invalid_order_id', 'A valid WooCommerce order_id is required.');
	}

	$cf = new OasisConfig(['init' => true]);
	if (empty($cf->api_key) || empty($cf->api_user_id)) {
		return new \WP_Error('oasis_missing_credentials', 'Both api_key and api_user_id must be configured to export orders.');
	}

	$order = wc_get_order($order_id);
	if (!$order) {
		return new \WP_Error('oasis_order_not_found', 'WooCommerce order not found.');
	}

	$existing_queue_id = (string) $order->get_meta('oasis_queue_id', true);
	if (!empty($existing_queue_id) && !$force) {
		return [
			'order_id' => $order_id,
			'queue_id' => $existing_queue_id,
			'status'   => 'already_exported',
		];
	}

	$data = [
		'userId' => $cf->api_user_id,
	];

	$branding_data = json_decode((string) $order->get_meta('oasis_branding', true), true);
	if (!empty($branding_data) && is_array($branding_data)) {
		$data += $branding_data;
	} else {
		$data['items'] = [];
		foreach ($order->get_items() as $item) {
			$oasis_product_id = Main::getOasisProductIdByOrderItem($item);
			if (is_null($oasis_product_id)) {
				return new \WP_Error('oasis_invalid_order_items', 'Order contains non-Oasis items and cannot be exported.');
			}
			$data['items'][] = [
				'productId' => $oasis_product_id,
				'quantity'  => $item->get_quantity(),
			];
		}
		if (empty($data['items'])) {
			return new \WP_Error('oasis_empty_order', 'Order has no items to export.');
		}
	}

	try {
		$response = Api::sendOrder($data);
	} catch (\Throwable $e) {
		return new \WP_Error('oasis_api_error', $e->getMessage());
	}

	if (!empty($response->error)) {
		$msg = is_string($response->error) ? $response->error : wp_json_encode($response->error);
		return new \WP_Error('oasis_api_error', $msg);
	}

	if (empty($response->queueId)) {
		return new \WP_Error('oasis_unexpected_response', 'Oasis API did not return a queueId.');
	}

	$queue_id = (string) $response->queueId;
	$order->update_meta_data('oasis_queue_id', $queue_id);
	$order->save();

	return [
		'order_id' => $order_id,
		'queue_id' => $queue_id,
		'status'   => 'queued',
	];
}
