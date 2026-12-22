<?php

namespace OasiscatalogImporter;

use OasiscatalogImporter\Main;
use OasiscatalogImporter\Cli;
use OasiscatalogImporter\Api;

class Config {
	public const VERSION = '3.0.5';

	public const IMG_SIZE_THUMBNAIL = [80, 60];
	public const IMG_SIZE_SMALL     = [220, 165];
	public const IMG_SIZE_BIG       = [640, 480];
	public const IMG_SIZE_SUPERBIG  = [1000, 750];

	public bool $is_info = false;
	public bool $is_info_log = false;
	public string $mode;
	public int $opt_bits;
	public string $upload_path;

	public string $api_key;
	public string $api_user_id;

	public string $currency;

	public array $categories;
	public array $categories_rel;
	private array $categories_easy;
	public ?int $category_rel;
	public string $category_rel_label;

	public array $progress;
	private bool $is_progress = false;

	public array $currencies;

	public bool $is_not_up_cat;
	public bool $is_import_anytime;

	public ?int $limit;

	public ?\DateTime $import_date;
	public ?\DateTime $stock_date;

	public ?float $price_factor;
	public ?float $price_increase;
	public bool $is_price_dealer;

	public bool $is_no_vat;
	public bool $is_not_on_order;
	public bool $is_not_defect;
	public bool $is_show_stopped;
	public ?float $price_from;
	public ?float $price_to;
	public ?int $rating;
	public ?int $grouping;
	public bool $is_not_wh_remote;

	public bool $is_comments;
	public bool $is_brands;
	public bool $is_disable_sales;
	public bool $is_branding;
	public bool $is_up_photo;
	public bool $is_cdn_photo;
	public bool $is_fast_import;
	public bool $is_without_quotes;

	private bool $is_init = false;
	private bool $is_init_rel = false;

	/*
	private $is_import_run;

	*/

	private static $instance;

	/**
	 * @param $opt
	 * @return mixed
	 */
	public static function instance($opt = []) {
		if (!isset(self::$instance)) {
			self::$instance = new self($opt);
		} else {
			if(!empty($opt['init'])){
				self::$instance->init();
			}
			if(!empty($opt['init_rel'])){
				self::$instance->initRelation();
			}
			if(!empty($opt['load_currencies'])){
				self::$instance->loadCurrencies();
			}
		}

		return self::$instance;
	}

	/**
	 * @param $opt
	 */
	public function __construct($opt = []) {
		$upload_dir = wp_upload_dir();
		$this->upload_path = $upload_dir['basedir'] . '/oasiscatalog-importer';

		$this->is_info     = !empty($opt['info']);
		$this->is_info_log = !empty($opt['info_log']);
		$this->mode        = $opt['mode'] ?? '';

		Cli::$cf = $this;
		Main::$cf = $this;
		Api::$cf = $this;

		if(!empty($opt['init'])){
			$this->init();
		}
		if(!empty($opt['init_rel'])){
			$this->initRelation();
		}
		if(!empty($opt['load_currencies'])){
			$this->loadCurrencies();
		}
	}

	/**
	 * @return void
	 */
	public function init() {
		if($this->is_init) {
			return;
		}

		$this->progress = get_option('oasis_import_progress', [
			'item'       => 0,  // count updated products
			'total'      => 0,  // count all products
			'step'       => 0,  // step (for limit)
			'step_item'  => 0,  // count updated products for step
			'step_total' => 0,  // count step total products
			'date'       => '', // date end import
			'date_step'  => '', // date end import for step
			'date_stock' => '', // date end stock
		]);

		$opt = get_option('oasis_import_options', []);

		$this->api_key     = $opt['api_key'] ?? '';
		$this->api_user_id = $opt['api_user_id'] ?? '';
		$this->currency    = $opt['currency'] ?? 'rub';
		$this->limit       = !empty($opt['limit']) ? intval($opt['limit']) : null;
		$this->categories  = $opt['categories'] ?? [];

		$this->categories_rel = self::parseCategoryRelations((array) ($opt['cat_relation'] ?? []));

		$this->price_factor      = !empty($opt['price_factor']) ? floatval(str_replace(',', '.', $opt['price_factor'])) : null;
		$this->price_increase    = !empty($opt['price_increase']) ? floatval(str_replace(',', '.', $opt['price_increase'])) : null;
		$this->is_price_dealer   = !empty($opt['is_price_dealer']);
		$this->is_import_anytime = !empty($opt['is_import_anytime']);

		$dt = null;
		if(!empty($this->progress['date'])){
			$dt = \DateTime::createFromFormat('d.m.Y H:i:s', $this->progress['date']);
		}
		$this->import_date = $dt;

		$dt = null;
		if(!empty($this->progress['date_stock'])){
			$dt = \DateTime::createFromFormat('d.m.Y H:i:s', $this->progress['date_stock']);
		}
		$this->stock_date = $dt;

		$this->category_rel       = !empty($opt['category_rel']) ? intval($opt['category_rel']) : null;
		$this->category_rel_label = '';

		$this->is_not_up_cat     = !empty($opt['is_not_up_cat']);
		$this->is_no_vat         = !empty($opt['is_no_vat']);
		$this->is_not_on_order   = !empty($opt['is_not_on_order']);
		$this->is_not_defect     = !empty($opt['is_not_defect']);
		$this->is_show_stopped   = !empty($opt['is_show_stopped']);
		$this->price_from        = !empty($opt['price_from']) ? floatval(str_replace(',', '.', $opt['price_from'])) : null;
		$this->price_to          = !empty($opt['price_to']) ? floatval(str_replace(',', '.', $opt['price_to'])) : null;
		$this->rating            = !empty($opt['rating']) ? intval($opt['rating']) : null;
		$this->grouping          = !empty($opt['grouping']) ? intval($opt['grouping']) : null;
		$this->is_not_wh_remote  = !empty($opt['is_not_wh_remote']);
		$this->is_comments       = !empty($opt['is_comments']);
		$this->is_brands         = !empty($opt['is_brands']);
		$this->is_disable_sales  = !empty($opt['is_disable_sales']);
		$this->is_branding       = !empty($opt['is_branding']);
		$this->is_up_photo       = !empty($opt['is_up_photo']);
		$this->is_cdn_photo      = !empty($opt['is_cdn_photo']);
		$this->is_fast_import    = !empty($opt['is_fast_import']);
		$this->is_without_quotes = !empty($opt['is_without_quotes']);

		$this->opt_bits = 0;
		if ($this->is_cdn_photo) {
			$this->opt_bits |= (1 << 0);
		}
		if ($this->grouping === 1) {
			$this->opt_bits |= (1 << 1);
		}

		$this->is_init = true;
	}

	/**
	 * @param array $relations
	 * @return array
	 */
	private static function parseCategoryRelations(array $relations): array {
		$byCategory = [];
		foreach ($relations as $relation) {
			if (!is_string($relation) || preg_match('/^[1-9][0-9]*_[1-9][0-9]*$/', $relation) !== 1) {
				continue;
			}
			[$categoryId, $termId] = array_map('intval', explode('_', $relation, 2));
			$byCategory[$categoryId][$termId] = ['id' => $termId, 'rel_label' => null];
		}

		return array_map('array_values', $byCategory);
	}

	/**
	 * @return void
	 */
	public function initRelation() {
		if($this->is_init_rel){
			return;
		}

		$cacheLabels = [];
		foreach ($this->categories_rel as $cat_id => $rels) {
			foreach ($rels as $idx => $rel) {
				$rel_id = $rel['id'];
				if (!isset($cacheLabels[$rel_id])) {
					$cacheLabels[$rel_id] = $this->getRelLabel($rel_id);
				}
				$this->categories_rel[$cat_id][$idx]['rel_label'] = $cacheLabels[$rel_id];
			}
		}
		if (isset($this->category_rel)) {
			$this->category_rel_label = $this->getRelLabel($this->category_rel);
		}

		$this->is_init_rel = true;
	}

	/**
	 * @param int $rel_id
	 * @return mixed
	 */
	private function getRelLabel(int $rel_id) {
		$parents = get_ancestors($rel_id, 'product_cat', 'taxonomy');
		array_unshift($parents, $rel_id);

		$list = [];
		foreach (array_reverse($parents) as $term_id) {
			$parent = get_term($term_id, 'product_cat');
			if ($parent && !is_wp_error($parent)) {
				$list[] = $parent->name;
			}
		}
		return implode(' / ', $list);
	}

	/**
	 * @return void
	 */
	public function progressOn() {
		$this->is_progress = true;
	}

	/**
	 * @param int $total
	 * @param int $stepTotal
	 * @return void
	 */
	public function progressStart(int $total, int $stepTotal) {
		if (!$this->is_progress) {
			return;
		}

		$this->progress['total'] = $total;
		$this->progress['step_total'] = $stepTotal;
		$this->progress['step_item'] = 0;
		update_option('oasis_import_progress', $this->progress);

		if ($this->mode == 'WP_CLI' && !$this->is_info && !$this->is_info_log) {
			global $oasis_import_wp_cli_progess;
			$oasis_import_wp_cli_progess = \WP_CLI\Utils\make_progress_bar('Status', $stepTotal);
		}
	}

	/**
	 * @return void
	 */
	public function progressUp() {
		if (!$this->is_progress) {
			return;
		}

		$this->progress['step_item']++;

		if ($this->mode == 'WP_CLI') {
			global $oasis_import_wp_cli_progess;
			if (!empty($oasis_import_wp_cli_progess)) {
				$oasis_import_wp_cli_progess->tick();
			}
		}

		update_option('oasis_import_progress', $this->progress);
	}

	/**
	 * @return void
	 */
	public function progressEnd() {
		if (!$this->is_progress) {
			return;
		}

		$dt = (new \DateTime())->format('d.m.Y H:i:s');
		$this->progress['date_step'] = $dt;

		$is_stop_fast_import = false;
		if ($this->limit > 0) {
			$this->progress['item'] += $this->progress['step_item'];

			if(($this->limit * ($this->progress['step'] + 1)) > $this->progress['total']) {
				$this->progress['step'] = 0;
				$this->progress['item'] = 0;
				$this->progress['date'] = $dt;
				$is_stop_fast_import = true;
			}
			else {
				$this->progress['step']++;
			}
		}
		else {
			$this->progress['item'] = 0;
			$this->progress['date'] = $dt;
			$is_stop_fast_import = true;
		}

		$this->progress['step_item'] = 0;
		$this->progress['step_total'] = 0;

		if ($this->is_fast_import && $is_stop_fast_import) {
			$this->is_fast_import = false;
			$_opt = get_option('oasis_import_options', []);
			$_opt['is_fast_import'] = false;
			update_option('oasis_import_options', $_opt);
		}

		if ($this->mode == 'WP_CLI') {
			global $oasis_import_wp_cli_progess;
			if (!empty($oasis_import_wp_cli_progess)) {
				$oasis_import_wp_cli_progess->finish();
			}
		}

		update_option('oasis_import_progress', $this->progress);
	}

	/**
	 * @return void
	 */
	public function progressStockEnd() {
		$dt = (new \DateTime())->format('d.m.Y H:i:s');
		$this->progress['date_stock'] = $dt;
		update_option('oasis_import_progress', $this->progress);
	}

	/**
	 * @return void
	 */
	public function progressClear() {
		$this->progress['total']      = 0;
		$this->progress['step']       = 0;
		$this->progress['item']       = 0;
		$this->progress['step_item']  = 0;
		$this->progress['step_total'] = 0;
		$this->progress['date']       = '';
		$this->progress['date_step']  = '';
		$this->progress['date_stock'] = '';
		update_option('oasis_import_progress', $this->progress);
	}

	/**
	 * @return void
	 */
	public function getOptBar() {
		$is_process = $this->checkLockProcess();

		$opt = $this->progress;
		$p_total = 0;
		$p_step = 0;

		if (!empty($opt['step_item']) && !empty($opt['step_total'])) {
			$p_step = round(($opt['step_item'] / $opt['step_total']) * 100, 2, PHP_ROUND_HALF_DOWN );
			$p_step = min($p_step, 100);
		}

		if (!(empty($opt['item']) && empty($opt['step_item'])) && !empty($opt['total'])) {
			$p_total = round((($opt['item'] + $opt['step_item']) / $opt['total']) * 100, 2, PHP_ROUND_HALF_DOWN );
			$p_total = min($p_total, 100);
		}

		return [
			'is_process' =>	$is_process,
			'p_total' =>	$p_total,
			'p_step' =>		$p_step,
			'step' =>		$opt['step'] ?? 0,
			'steps' =>		($this->limit > 0 && !empty($opt['total'])) ? (ceil($opt['total'] / $this->limit)) : 0,
			'date' =>		$opt['date_step'] ?? ''
		];
	}

	/**
	 * @return bool
	 */
	public function checkKey(): bool {
		return !empty($this->api_key);
	}

	/**
	 * @return bool
	 */
	public function checkApi(): bool {
		return !empty(Api::getCurrenciesOasis());
	}

	/**
	 * @param $fn
	 * @param $fn_error
	 * @return void
	 */
	public function lock($fn, $fn_error) {
		$lock = fopen($this->upload_path . '/start.lock', 'w');
		if ($lock && flock($lock, LOCK_EX | LOCK_NB)) {
			$fn();
		}
		else{
			$fn_error();
		}
	}

	/**
	 * @return bool
	 */
	public function checkLockProcess(): bool {
		if (!is_dir($this->upload_path) || !is_writable($this->upload_path)) {
			return false;
		}
		$lock = @fopen($this->upload_path . '/start.lock', 'c+');
		if (!$lock) {
			return false;
		}
		$locked = !flock($lock, LOCK_EX | LOCK_NB);
		if (!$locked) {
			flock($lock, LOCK_UN);
		}
		fclose($lock);
		return $locked;
	}

	/**
	 * @return bool
	 */
	public function checkPermissionImport(): bool {
		if (!$this->is_import_anytime && 
			$this->import_date &&
			$this->import_date->format("Y-m-d") == (new \DateTime())->format('Y-m-d')) {
				return false;
		}
		return true;
	}

	/**
	 * @return bool
	 */
	public function checkNeedUpStock(): bool {
		if (empty($this->import_date) || 
			($this->stock_date && $this->stock_date->getTimestamp() > ((new \DateTime())->getTimestamp() - 21600))  // 6 часов
		) {
			return false;
		}
		return true;
	}

	/**
	 * @param $str
	 * @return void
	 */
	public function log($str) {
		if ($this->is_info || $this->is_info_log) {
			$str = date('H:i:s') . ' ' . $str;

			if ($this->is_info_log) {
				file_put_contents($this->upload_path . '/oasis_'.date('Y-m-d').'.log', $str . "\n", FILE_APPEND);
			} else {
				if ($this->mode == 'WP_CLI') {
					\WP_CLI::log($str);
				}
				else {
					echo $str . PHP_EOL;
				}
			}
		}
	}

	/**
	 * @param $str
	 * @return void
	 */
	public function error($str) {
		$str = date('H:i:s') . ' ' . $str;

		if ($this->is_info_log) {
			file_put_contents($this->upload_path . '/oasis_'.date('Y-m-d').'.log', $str . "\n", FILE_APPEND);
		} else {
			if ($this->mode == 'WP_CLI') {
				\WP_CLI::error($str);
			}
			else {
				echo $str . PHP_EOL;
			}
		}
	}

	/**
	 * @param $str
	 * @return void
	 */
	public function fatal($str) {
		$str = date('H:i:s') . ' ' . $str;
		if ($this->is_info_log) {
			file_put_contents($this->upload_path . '/oasis_'.date('Y-m-d').'.log', $str . "\n", FILE_APPEND);
		} else {
			if ($this->mode == 'WP_CLI') {
				\WP_CLI::error($str);
			}
			else {
				echo $str . PHP_EOL;
			}
		}
		die();
	}

	/**
	 * @param $oasis_cat_id
	 * @return array
	 */
	public function getRelCategoryIds($oasis_cat_id): array {
		if (!empty($this->categories_rel[$oasis_cat_id])) {
			return array_column($this->categories_rel[$oasis_cat_id], 'id');
		}
		if (isset($this->category_rel)) {
			return [$this->category_rel];
		}
		return [];
	}

	/**
	 * @param $oasis_cat_id
	 * @return mixed
	 */
	public function getRelCategoryId($oasis_cat_id) {
		$ids = $this->getRelCategoryIds($oasis_cat_id);
		return $ids ? reset($ids) : null;
	}

	/**
	 * @return void
	 */
	public function activate() {
		if (!is_dir($this->upload_path)) {
			if (!wp_mkdir_p($this->upload_path)) {
				$this->fatal('Failed to create directories: ' . $this->upload_path);
			}
		}
	}

	/**
	 * @return bool
	 */
	public function loadCurrencies(): bool {
		$data = Api::getCurrenciesOasis();
		if(empty($data))
			return false;

		$currencies = [];
		foreach ($data as $currency) {
			$currencies[] = [
				'code' => $currency->code,
				'name' => $currency->full_name
			];
		}
		$this->currencies = $currencies;
		return true;
	}

	/**
	 * @return void
	 */
	public function deactivate() {
		delete_option('oasis_import_options');
		delete_option('oasis_import_progress');
		$this->rmdDir($this->upload_path);
	}

	/**
	 * @param $dir
	 * @return void
	 */
	private function rmdDir($dir) {
		foreach (glob( $dir . '/*') as $file) {
			if (is_dir($file)){
				self::rmdDir($file);
			} else {
				unlink($file);
			}
		}
		rmdir($dir);
	}

	/**
	 * @param $key
	 * @return mixed
	 */
	public static function get($key) {
		$options = get_option('oasis_import_options', []);
		return $options[$key] ?? null;
	}
}