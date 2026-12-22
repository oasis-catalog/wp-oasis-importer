<?php

namespace OasiscatalogImporter;

use OasiscatalogImporter\Config as OasisConfig;
use OasiscatalogImporter\Main;
use Exception;

class Cli {
	public static OasisConfig $cf;

	/**
	 * @param $com
	 * @param $opt
	 * @return void
	 */
	public static function Run($com, $opt = [])
	{
		set_time_limit(0);
		ini_set('memory_limit', '2G');

		while (ob_get_level()) {
			ob_end_flush();
		}

		$cf = new OasisConfig($opt);

		if ($com == 'repair_image'){
			$cf->init();
			if (!$cf->checkKey()) {
				$cf->fatal('Invalid key');
			}
			if ($cf->is_cdn_photo) {
				$cf->fatal('Error! On CDN photo');
			}
			self::RepairImage();
		}
		elseif (in_array($com, ['add_image', 'up_image'])){
			$cf->init();
			if (!$cf->checkKey()) {
				$cf->fatal('Invalid key');
			}
			self::AddImage([
				'oid' => $opt['oid'] ?? '',
				'sku' => $opt['sku'] ?? '',
				'is_up' => $com == 'up_image'
			]);
		}
		else {
			$cf->lock(function() use ($cf, $com, $opt) {
				$cf->init();

				if (!$cf->checkKey()) {
					$cf->fatal('Invalid key');
				}

				switch ($com) {
					case 'run':
						$cf->initRelation();

						if(!$cf->checkPermissionImport()) {
							$cf->fatal('Import once day');
						}
						self::Import($opt);
						break;

					case 'up':
						self::UpStock();
						break;
				}
			}, function() use ($cf) {
				$cf->fatal('Already running');
			});
		}
	}

	/**
	 * @param $opt
	 * @return mixed
	 */
	public static function Import($opt = []) {
		try {
			self::$cf->log('Начало обновления товаров');

			Main::prepareAttributeData();
			Main::prepareCategories();
			if(self::$cf->is_brands){
				Main::prepareBrands();
			}

			$args = [];
			if (!empty($opt['oid'])) {
				$args['ids'] = is_array($opt['oid']) ? implode(',', $opt['oid']) : $opt['oid'];
			}
			elseif (!empty($opt['sku'])) {
				$args['articles'] = is_array($opt['sku']) ? implode(',', $opt['sku']) : $opt['sku'];
			}
			else {
				$args['category'] = implode(',', self::$cf->categories ?: Main::getOasisMainCategories());

				if (self::$cf->limit > 0) {
					$args['limit']  = self::$cf->limit;
					$args['offset'] = self::$cf->limit * self::$cf->progress['step'];
				}
				self::$cf->progressOn();
			}

			[$groups, $stepTotal] = self::getGroupsProduct($args);

			$dbDataGroup = [];
			$dbDataProductType = [];
			foreach (Main::getOasisDbRows() as $dbProduct) {
				if (Main::getNeedOptUp($dbProduct, 0b10)) {
					Main::deleteProductForPostId($dbProduct['post_id']);
				}
				else {
					$type      = $dbProduct['type'];
					$groupId   = $dbProduct['group_id'];
					$productId = $dbProduct['product_id'];

					$dbDataGroup[$groupId][] = $dbProduct;
					$dbDataProductType[$groupId][$productId][$type] = $dbProduct;
				}
			}

			if (self::$cf->limit > 0) {
				self::$cf->progressStart(Api::getStatProducts()->products, $stepTotal);
			} else {
				self::$cf->progressStart($stepTotal, $stepTotal);
			}

			$total = count($groups);
			$count = 0;

			foreach ($groups as $groupId => $products) {
				self::$cf->log('Начало обработки модели ' . $groupId);
				$totalStock = array_reduce($products, function($sum, $product) {
    				return $sum + Main::getStock($product);
				}, 0);
				$dbProducts = $dbDataGroup[$groupId] ?? [];

				if (count($products) === 1) {
					$product   = reset($products);
					$dbProduct = reset($dbProducts);
					if (count($dbProducts) > 1) {
						Main::deleteProductForPostId(array_map(fn($item) => $item['post_id'], $dbProducts));
						$dbProduct = null;
					}	

					if ($dbProduct) {
						Main::upWcProduct($dbProduct, $product, $products, $totalStock);
						self::$cf->log('Обновлен товар OAId='.$product->id.', WPId=' . $dbProduct['post_id']);
					} else {
						Main::addWcProduct($groupId, $product, $products, $totalStock);
						self::$cf->log('Добавлен товар id '.$product->id);
					}
					self::$cf->progressUp();
				}
				else {
					if (count($dbProducts) == 1) {
						Main::checkDeleteGroup($groupId);
						unset($dbDataProductType[$groupId]);
					}
					$product          = reset($products);
					$dbProduct        = $dbDataProductType[$groupId][$product->id]['product'] ?? null;
					$dbFirstVariation = $dbDataProductType[$groupId][$product->id]['product_variation'] ?? null;

					if ($dbFirstVariation && Main::getNeedOptUp($dbFirstVariation, 0b11)) {
						Main::deleteProductForPostId($dbFirstVariation['post_id']);
						unset($dbDataProductType[$groupId][$product->id]['product_variation']);
					}

					if ($dbProduct) {
						$wcProductId = $dbProduct['post_id'];
						Main::upWcProduct($dbProduct, $product, $products, $totalStock, true);
						self::$cf->log('Обновлен товар OAId=' . $product->id . ', WPId=' . $wcProductId);
					} else {
						if (!empty($dbDataProductType[$groupId])) {
							Main::checkDeleteGroup($groupId);
							unset($dbDataProductType[$groupId]);
						}
						
						$wcProductId = Main::addWcProduct($groupId, $product, $products, $totalStock, true);
						if (!$wcProductId) {
							continue;
						}
						self::$cf->log('Добавлен товар id ' . $product->id);
					}

					foreach ($products as $variation) {
						$dbVariation = $dbDataProductType[$groupId][$variation->id]['product_variation'] ?? null;

						if ($dbVariation) {
							Main::upWcVariation($dbVariation, $variation);
							self::$cf->log(' - обновлен вариант OAId=' . $variation->id . ', WPId=' . $dbVariation['post_id']);
						} else {
							Main::addWcVariation($groupId, $wcProductId, $variation);
							self::$cf->log(' - добавлен вариант id ' . $variation->id);
						}
						self::$cf->progressUp();
					}
				}
				self::$cf->log('Done ' . ++$count . ' from ' . $total);
			}
			self::$cf->progressEnd();
			self::$cf->log('Окончание обновления товаров');
		} catch (Exception $e) {
			self::$cf->fatal($e->getMessage());
		}
	}

	/**
	 * @return void
	 */
	public static function UpStock()
	{
		try {
			self::$cf->log('Начало обновления остатков');

			$oasisProducts = [];

			foreach (Main::getOasisDbRows() as $row) {
				if (empty($oasisProducts[$row['product_id']]) || $row['type'] == 'product_variation') {
					$oasisProducts[$row['product_id']] = $row['post_id'];
				}
			}

			$stock = [];
			foreach (Api::getStockOasis() as $item) {
				$stock[$item->id] = $item;
			}

			foreach ($oasisProducts as $product_id => $post_id) {
				$stock_item = $stock[$product_id] ?? null;
				if ($stock_item) {
					$val = self::$cf->is_not_wh_remote ? (int)$stock_item->stock : ((int)$stock_item->stock + (int)$stock_item->{"stock-remote"});
					update_post_meta($post_id, '_stock', $val);
				}
				else {
					self::$cf->log('Удаление OAId=' . $product_id);
					Main::checkDeleteProduct($product_id);
				}
			}

			self::$cf->progressStockEnd();
			self::$cf->log('Окончание обновления остатков');
		} catch (Exception $e) {
			self::$cf->fatal($e->getMessage());
		}
	}

	/**
	 * @param $opt
	 * @return void
	 */
	public static function AddImage($opt = []) {
		try {
			self::$cf->log('Начало обновления картинок товаров');

			$args = [
				'fields' => 'id,images',
			];
			if (!empty($opt['oid'])) {
				$args['ids'] = is_array($opt['oid']) ? implode(',', $opt['oid']) : $opt['oid'];
			}
			if (!empty($opt['sku'])) {
				$args['ids'] = [];

				$sku_arr = is_array($opt['sku']) ? $opt['sku'] : explode(',', $opt['sku']);
				foreach ($sku_arr as $sku) {
					$post_id = wc_get_product_id_by_sku($sku);
					if (empty($post_id))
						continue;

					$id = Main::getOasisProductIdByPostId($post_id);
					if (empty($id))
						continue;

					$args['ids'][] = $id;
				}
			}

			$is_up    = !empty($opt['is_up']);
			$products = Api::getOasisProducts($args);
			$total    = count($products);
			$count    = 0;

			foreach ($products as $product) {
				foreach (Main::checkProducts($product->id) as $dbProduct) {
					if ($dbProduct['type'] == 'product_variation') {
						Main::wcVariationAddImage($dbProduct['post_id'], $product, $is_up);
					}
					else {
						Main::wcProductAddImage($dbProduct['post_id'], $product, $is_up);
					}
				}
				self::$cf->log('Выполнено ' . ++$count . ' из ' . $total . ' OAId=' . $product->id);
			}
			self::$cf->log('Окончание обновления картинок товаров');
		} catch (Exception $e) {
			self::$cf->fatal($e->getMessage());
		}
	}

	/**
	 * @return void
	 */
	public static function RepairImage()
	{
		self::$cf->log('Начало восстановления картинок');
		$products = Api::curlQuery('products', [
			'fields' => 'images',
			'showDeleted' => '1',
		]);
		$images = [];
		foreach ($products as $product) {
			foreach (($product->images ?? []) as $image) {
				if (!isset($image->superbig)) {
					continue;
				}
				$images[basename($image->superbig)] = $image->superbig;
			}
		}

		$post_ids = array_map(fn($row) => $row['post_id'], Main::getOasisDbRows());

		foreach (Main::getImagesForPostIds($post_ids) as $post_id => $attachments) {
			foreach ($attachments as $attachment_id) {
				$file_path = get_attached_file($attachment_id);
				if (empty($file_path)) {
					self::$cf->log('Путь к файлу не известен attachment_id: ' . $attachment_id);
					wp_delete_attachment($attachment_id, true);
					continue;
				}
				
				if (!file_exists($file_path)) {
					self::$cf->log('Файл не найден attachment_id: ' . $attachment_id);
					self::$cf->log(' - post_id: '. $post_id);
					self::$cf->log(' - path: '. $file_path);
					self::$cf->log(' - url: '. wp_get_attachment_url($attachment_id));

					$server_url = $images[basename($file_path)] ?? null;
					if ($server_url) {
						$file_dir = dirname($file_path);
						wp_mkdir_p($file_dir);
						$image_data = file_get_contents($server_url);
						if ($image_data === false){
							self::$cf->log('Error, get_contents False');
							continue;
						}
						if(file_put_contents($file_path, $image_data)) {;
							$metadata = wp_get_attachment_metadata($attachment_id);
							// Удаляем все файлы миниатюр
							if (isset($metadata['sizes'])) {
								foreach ($metadata['sizes'] as $size => $size_info) {
									$_thumb_path = $file_dir . '/' . $size_info['file'];
									if (file_exists($_thumb_path)) {
										self::$cf->log(' - удаляем миниатюру: ' . $_thumb_path);
										unlink($_thumb_path);
									}
								}
								$metadata['sizes'] = array();
								wp_update_attachment_metadata($attachment_id, $metadata);
							}
							self::$cf->log(' - ok');
						}
						else {
							self::$cf->log('Error, ошибка записи в файл');
						}
					}
					else {
						self::$cf->log('Error, нет картинки на сервере');
					}
				}
			}
		}
		self::$cf->log('Окончание восстановления картинок');
	}

	/**
	 * @param $args
	 * @return mixed
	 */
	private static function getGroupsProduct($args)
	{
		$groups = [];
		$stepTotal = 0;
		if (self::$cf->grouping === 1) {
			foreach (Api::getOasisProducts($args) as $product) {
				if (!empty($product->color_group_id)) {
					$groups[$product->color_group_id][$product->id] = $product;
				} else {
					$groups[$product->id][$product->id] = $product;
				}
				$stepTotal++;
			}
		}
		else {
			foreach (Api::getOasisProducts($args) as $product) {
				if (empty($product->size) && empty($product->colors)) {
					$groups[$product->id][$product->id] = $product;
				} else {
					$groups[$product->group_id][$product->id] = $product;
				}
				$stepTotal++;
			}
		}
		array_walk($groups, fn(&$g) => ksort($g));

		return [$groups, $stepTotal];
	}
}