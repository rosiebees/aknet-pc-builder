<?php
/**
 * AKNET PC builder: read-only stock feed.
 *
 * GET index.php?route=extension/pcbuilder/feed&cat=gpu
 * GET index.php?route=extension/pcbuilder/feed&cat=all
 *
 * Returns public catalogue fields only (product id, name, price, stock state, stock label)
 * for the PC builder's part categories. Never writes to the database, never reads customer,
 * order or settings data, and takes no user input into SQL: the only input is "cat", which
 * must match the whitelist below. Results are cached on disk for a few minutes.
 *
 * Row format: [product_id, name, price, state, stock_label]
 *   state 0 = in stock, 1 = not in stock (see stock_label), 2 = no price / price on request
 */
class ControllerExtensionPcbuilderFeed extends Controller {
	// Builder part type => store category IDs (aknet.com.bd). Sub-categories are included.
	private $categories = array(
		'cpu'      => array(1418),
		'cooler'   => array(1718),
		'board'    => array(1387),
		'ram'      => array(1400),
		'storage'  => array(1402, 1640),
		'gpu'      => array(1386),
		'psu'      => array(1624),
		'case'     => array(1655, 1733),
		'fans'     => array(1796),
		'monitor'  => array(1394),
		'keyboard' => array(1383, 1479),
		'mouse'    => array(1384, 1471),
		'speaker'  => array(1515),
		'webcam'   => array(1527)
	);

	private $cache_seconds = 300;

	public function index() {
		$cat = isset($this->request->get['cat']) ? (string)$this->request->get['cat'] : '';

		if ($cat !== 'all' && !isset($this->categories[$cat])) {
			$this->respond(400, array('error' => 'Unknown part type'));
			return;
		}

		$wanted = ($cat === 'all') ? array_keys($this->categories) : array($cat);
		$out = array('updated' => date('c'), 'parts' => array());

		foreach ($wanted as $key) {
			$out['parts'][$key] = $this->getRows($key);
		}

		$this->respond(200, $out);
	}

	private function getRows($key) {
		$file = DIR_CACHE . 'pcbuilder.feed.' . $key . '.json';

		if (is_file($file) && (time() - filemtime($file)) < $this->cache_seconds) {
			$cached = json_decode(file_get_contents($file), true);

			if (is_array($cached)) {
				return $cached;
			}
		}

		$rows = $this->query($this->categories[$key]);

		// Write atomically so a reader never sees a half-written file.
		$tmp = $file . '.' . getmypid() . '.tmp';
		if (@file_put_contents($tmp, json_encode($rows)) !== false) {
			@rename($tmp, $file);
		}

		return $rows;
	}

	private function query(array $category_ids) {
		$ids = implode(',', array_map('intval', $category_ids));
		$language_id = (int)$this->config->get('config_language_id');
		$store_id = (int)$this->config->get('config_store_id');
		$customer_group_id = (int)$this->config->get('config_customer_group_id');

		$sql = "SELECT DISTINCT p.product_id, pd.name, p.price, p.quantity, p.tax_class_id, ss.name AS stock_label,
				(SELECT ps.price FROM " . DB_PREFIX . "product_special ps
					WHERE ps.product_id = p.product_id AND ps.customer_group_id = '" . $customer_group_id . "'
					AND (ps.date_start = '0000-00-00' OR ps.date_start < NOW())
					AND (ps.date_end = '0000-00-00' OR ps.date_end > NOW())
					ORDER BY ps.priority ASC, ps.price ASC LIMIT 1) AS special
			FROM " . DB_PREFIX . "category_path cp
			JOIN " . DB_PREFIX . "product_to_category p2c ON p2c.category_id = cp.category_id
			JOIN " . DB_PREFIX . "product p ON p.product_id = p2c.product_id
			JOIN " . DB_PREFIX . "product_description pd ON pd.product_id = p.product_id AND pd.language_id = '" . $language_id . "'
			JOIN " . DB_PREFIX . "product_to_store p2s ON p2s.product_id = p.product_id AND p2s.store_id = '" . $store_id . "'
			LEFT JOIN " . DB_PREFIX . "stock_status ss ON ss.stock_status_id = p.stock_status_id AND ss.language_id = '" . $language_id . "'
			WHERE cp.path_id IN (" . $ids . ")
			AND p.status = '1' AND p.date_available <= NOW()
			ORDER BY p.product_id";

		$rows = array();

		foreach ($this->db->query($sql)->rows as $r) {
			$base = ($r['special'] !== null) ? (float)$r['special'] : (float)$r['price'];
			$price = (int)round($this->tax->calculate($base, (int)$r['tax_class_id'], $this->config->get('config_tax')));

			if ($price <= 0) {
				$state = 2;
			} elseif ((int)$r['quantity'] > 0) {
				$state = 0;
			} else {
				$state = 1;
			}

			$rows[] = array(
				(int)$r['product_id'],
				html_entity_decode($r['name'], ENT_QUOTES, 'UTF-8'),
				$price,
				$state,
				$state === 1 ? (string)$r['stock_label'] : ''
			);
		}

		return $rows;
	}

	private function respond($status, $data) {
		if ($status !== 200) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' ' . $status . ' Bad Request');
		}

		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->addHeader('Cache-Control: public, max-age=' . ($status === 200 ? $this->cache_seconds : 0));
		$this->response->setOutput(json_encode($data, JSON_UNESCAPED_UNICODE));
	}
}
