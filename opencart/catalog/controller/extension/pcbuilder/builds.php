<?php
/**
 * AKNET PC builder: saved builds on the customer's own account.
 *
 * GET  index.php?route=extension/pcbuilder/builds         -> {"logged":false} or {"logged":true,"builds":[...]}
 * POST index.php?route=extension/pcbuilder/builds/save    name, parts (JSON {"cpu":123,...}) -> {"ok":true,"build":{...}}
 * POST index.php?route=extension/pcbuilder/builds/delete  build_id                           -> {"ok":true}
 * POST index.php?route=extension/pcbuilder/builds/wishremove  product_id                     -> {"ok":true,"total":n}
 *
 * The GET also returns "wishlist": the product IDs in the store's own wishlist (the signed-in customer's
 * saved wishlist, or a guest's session wishlist), so the builder shows the same list. Adding uses the store's
 * own route (account/wishlist/add). wishremove removes one product from that same wishlist; it works for guests
 * too because the store itself has no way to remove from a guest's wishlist.
 *
 * Security:
 *  - Signed-in customers only, and every query is limited to that customer's own customer_id.
 *  - Writes must be POST with the header "X-Requested-With: XMLHttpRequest" and, when the browser sends
 *    an Origin header, it must be this store. Other websites cannot send that header without permission
 *    the store never gives, so they cannot save or delete builds for a signed-in visitor (CSRF).
 *  - Only whitelisted part types and whole-number product IDs of enabled products are stored (plus
 *    ram_qty, 1-4, when more than one RAM kit is chosen). Names are
 *    reduced to letters, digits and a few symbols. Nothing else from the request reaches the database.
 *  - Stores only: customer_id, build name, list of product IDs, date. No other customer data.
 *  - At most 20 builds per customer.
 *
 * Needs table DB_PREFIX . 'pcb_build' (see README).
 */
class ControllerExtensionPcbuilderBuilds extends Controller {
	private $types = array('cpu', 'cooler', 'board', 'ram', 'storage', 'gpu', 'psu', 'case', 'fans', 'monitor', 'keyboard', 'mouse', 'speaker', 'webcam');
	private $max_builds = 20;

	public function index() {
		if (!$this->customer->isLogged()) {
			$this->respond(200, array('logged' => false, 'wishlist' => $this->wishIds()));
			return;
		}

		$this->respond(200, array('logged' => true, 'builds' => $this->listBuilds((int)$this->customer->getId()), 'wishlist' => $this->wishIds()));
	}

	public function wishremove() {
		if (!$this->checkWrite(false)) {
			return;
		}

		$pid = isset($this->request->post['product_id']) ? (int)$this->request->post['product_id'] : 0;
		if ($pid <= 0) {
			$this->respond(400, array('error' => 'Unknown product.'));
			return;
		}

		if ($this->customer->isLogged()) {
			$this->load->model('account/wishlist');
			$this->model_account_wishlist->deleteWishlist($pid);
		}

		if (isset($this->session->data['wishlist']) && is_array($this->session->data['wishlist'])) {
			$this->session->data['wishlist'] = array_values(array_filter($this->session->data['wishlist'], function ($x) use ($pid) {
				return (int)$x !== $pid;
			}));
		}

		$this->respond(200, array('ok' => true, 'total' => count($this->wishIds())));
	}

	// Product IDs in the store's wishlist for this visitor (whole numbers only).
	private function wishIds() {
		$ids = array();

		if ($this->customer->isLogged()) {
			$this->load->model('account/wishlist');
			foreach ($this->model_account_wishlist->getWishlist() as $row) {
				$ids[] = (int)$row['product_id'];
			}
		} elseif (isset($this->session->data['wishlist']) && is_array($this->session->data['wishlist'])) {
			foreach ($this->session->data['wishlist'] as $pid) {
				$ids[] = (int)$pid;
			}
		}

		return array_values(array_unique(array_filter($ids)));
	}

	public function save() {
		if (!$this->checkWrite()) {
			return;
		}

		$customer_id = (int)$this->customer->getId();

		$name = isset($this->request->post['name']) ? $this->cleanName($this->request->post['name']) : '';
		if ($name === '') {
			$name = 'Your build';
		}

		// OpenCart html-escapes POST values; undo that before decoding the JSON.
		$raw = isset($this->request->post['parts']) ? html_entity_decode((string)$this->request->post['parts'], ENT_QUOTES, 'UTF-8') : '';
		$parts = $this->cleanParts($raw);

		if (!$parts) {
			$this->respond(400, array('error' => 'Nothing valid to save.'));
			return;
		}

		$json = json_encode($parts);

		// Same parts already saved: return that build instead of a copy.
		foreach ($this->listBuilds($customer_id) as $build) {
			if ($build['parts'] == $parts) {
				$this->respond(200, array('ok' => true, 'build' => $build, 'existing' => true));
				return;
			}
		}

		$count = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "pcb_build` WHERE customer_id = '" . $customer_id . "'");
		if ((int)$count->row['total'] >= $this->max_builds) {
			$this->respond(400, array('error' => 'You can keep up to ' . $this->max_builds . ' builds. Delete one to save another.'));
			return;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "pcb_build` SET customer_id = '" . $customer_id . "', name = '" . $this->db->escape($name) . "', parts = '" . $this->db->escape($json) . "', date_added = NOW()");
		$id = (int)$this->db->getLastId();

		$this->respond(200, array('ok' => true, 'build' => array('id' => $id, 'name' => $name, 'parts' => $parts, 'at' => date('c'))));
	}

	public function delete() {
		if (!$this->checkWrite()) {
			return;
		}

		$id = isset($this->request->post['build_id']) ? (int)$this->request->post['build_id'] : 0;
		if ($id <= 0) {
			$this->respond(400, array('error' => 'Unknown build.'));
			return;
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "pcb_build` WHERE build_id = '" . $id . "' AND customer_id = '" . (int)$this->customer->getId() . "'");

		$this->respond(200, array('ok' => true));
	}

	private function checkWrite($need_login = true) {
		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$this->respond(405, array('error' => 'Use POST.'));
			return false;
		}

		if (($this->request->server['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
			$this->respond(403, array('error' => 'Not allowed.'));
			return false;
		}

		$origin = $this->request->server['HTTP_ORIGIN'] ?? '';
		if ($origin !== '') {
			$allowed = array();
			foreach (array($this->config->get('config_url'), $this->config->get('config_ssl'), HTTP_SERVER, defined('HTTPS_SERVER') ? HTTPS_SERVER : '') as $u) {
				$host = parse_url((string)$u, PHP_URL_HOST);
				if ($host) {
					$allowed[] = strtolower($host);
				}
			}
			// The host this request was sent to also counts (e.g. www.aknet.com.bd and aknet.com.bd).
			$req_host = strtolower(preg_replace('/:\d+$/', '', (string)($this->request->server['HTTP_HOST'] ?? '')));
			if ($req_host !== '') {
				$allowed[] = $req_host;
			}
			$oh = strtolower((string)parse_url($origin, PHP_URL_HOST));
			if ($oh === '' || !in_array($oh, $allowed, true)) {
				$this->respond(403, array('error' => 'Not allowed.'));
				return false;
			}
		}

		if ($need_login && !$this->customer->isLogged()) {
			// 403 rather than 401: a 401 can make browsers show a password box (and the test site uses one).
			$this->respond(403, array('error' => 'Please sign in to save builds to your account.', 'login' => true));
			return false;
		}

		return true;
	}

	private function cleanName($name) {
		$name = html_entity_decode((string)$name, ENT_QUOTES, 'UTF-8');
		$name = preg_replace('/[^\p{L}\p{N} \-_.#()]/u', '', $name);
		$name = trim(preg_replace('/\s+/u', ' ', (string)$name));

		return function_exists('mb_substr') ? mb_substr($name, 0, 60, 'UTF-8') : substr($name, 0, 60);
	}

	// Returns array(type => product_id) with only known types and enabled products, or array() if nothing is valid.
	private function cleanParts($raw) {
		if (strlen($raw) > 2000) {
			return array();
		}

		$in = json_decode($raw, true);
		if (!is_array($in)) {
			return array();
		}

		$parts = array();
		$ram_qty = 1;
		foreach ($in as $type => $pid) {
			// How many of the chosen RAM kit (1-4): the only non-product value that is kept.
			if ($type === 'ram_qty' && is_numeric($pid) && (int)$pid == $pid && (int)$pid >= 1 && (int)$pid <= 4) {
				$ram_qty = (int)$pid;
				continue;
			}
			if (in_array($type, $this->types, true) && is_numeric($pid) && (int)$pid > 0 && (int)$pid == $pid) {
				$parts[$type] = (int)$pid;
			}
		}

		if (!$parts) {
			return array();
		}

		$ids = implode(',', array_map('intval', array_unique(array_values($parts))));
		$query = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE product_id IN (" . $ids . ") AND status = '1'");

		$ok = array();
		foreach ($query->rows as $row) {
			$ok[(int)$row['product_id']] = true;
		}

		foreach ($parts as $type => $pid) {
			if (!isset($ok[$pid])) {
				unset($parts[$type]);
			}
		}

		if (isset($parts['ram']) && $ram_qty > 1) {
			$parts['ram_qty'] = $ram_qty;
		}

		ksort($parts);

		return $parts;
	}

	private function listBuilds($customer_id) {
		$query = $this->db->query("SELECT build_id, name, parts, date_added FROM `" . DB_PREFIX . "pcb_build` WHERE customer_id = '" . (int)$customer_id . "' ORDER BY build_id ASC LIMIT " . (int)$this->max_builds);

		$out = array();
		foreach ($query->rows as $row) {
			$parts = json_decode($row['parts'], true);
			if (!is_array($parts)) {
				continue;
			}
			ksort($parts);
			$out[] = array('id' => (int)$row['build_id'], 'name' => $row['name'], 'parts' => $parts, 'at' => date('c', strtotime($row['date_added'])));
		}

		return $out;
	}

	private function respond($status, $data) {
		$text = array(200 => 'OK', 400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 405 => 'Method Not Allowed');
		if ($status !== 200) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' ' . $status . ' ' . $text[$status]);
		}

		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->addHeader('Cache-Control: no-store, private');
		$this->response->setOutput(json_encode($data, JSON_UNESCAPED_UNICODE));
	}
}
