<?php
/**
 * AKNET PC builder page: /pc-builder (SEO address) or index.php?route=extension/pcbuilder/page
 * Shows the builder inside the store's normal header and footer. The builder itself is a
 * static page (catalog/view/javascript/pcbuilder/index.html) loaded in a frame, so its styles
 * and the theme's styles can't affect each other.
 *
 * SEO: title, description and canonical address are set here; page.twig adds a short visible
 * guide and FAQ, plus structured data (WebApplication, BreadcrumbList, FAQPage).
 */
class ControllerExtensionPcbuilderPage extends Controller {
	public function index() {
		$url = self::pageUrl($this->registry);

		$this->document->setTitle('PC Builder BD – Build Your Custom PC Online in Bangladesh | AKNET');
		$this->document->setDescription('AKNET PC Builder BD: build your own PC online in Bangladesh with live prices and stock, automatic compatibility and size checks, a 3D preview and one-click add to cart. Free to use.');
		$this->document->setKeywords('pc builder, pc builder bd, pc builder bangladesh, custom pc build, build pc online, gaming pc builder, aknet pc builder');
		$this->document->addLink($url, 'canonical');

		$data['heading_title'] = 'PC Builder BD: build your custom PC online in Bangladesh';
		$data['page_url'] = $url;
		$data['home_url'] = $this->url->link('common/home');
		$data['contact_url'] = $this->url->link('information/contact');
		$data['store_name'] = $this->config->get('config_name');

		// FAQ shown on the page and repeated in the structured data (same text in both, as search engines require).
		$data['faq'] = array(
			array('q' => 'Is the PC Builder free to use?', 'a' => "Yes. It's free, and you don't need an account to build or add parts to your cart."),
			array('q' => 'Are the prices up to date?', 'a' => 'Yes. Prices and stock are read from the AKNET store and refreshed every few minutes. Out-of-stock parts are shown too, and you can add them to your wishlist.'),
			array('q' => 'Can I save a build for later?', 'a' => "Yes. Save it and it appears in your wishlist. If you're signed in to your AKNET account, saved builds stay on your account."),
			array('q' => 'Need help choosing parts?', 'a' => "Start from one of the suggested builds, or contact AKNET and we'll help you pick.")
		);

		$faq_ld = array();
		foreach ($data['faq'] as $f) {
			$faq_ld[] = array('@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $f['a']));
		}

		$data['jsonld'] = json_encode(array(
			'@context' => 'https://schema.org',
			'@graph' => array(
				array(
					'@type' => 'WebApplication',
					'name' => 'AKNET PC Builder',
					'url' => $url,
					'applicationCategory' => 'UtilitiesApplication',
					'operatingSystem' => 'Any (web browser)',
					'description' => 'Build a custom PC online with live AKNET prices and stock, compatibility, space, power and cooling checks, and a 3D preview.',
					'offers' => array('@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'BDT'),
					'provider' => array('@type' => 'Organization', 'name' => $data['store_name'], 'url' => $data['home_url'])
				),
				array(
					'@type' => 'BreadcrumbList',
					'itemListElement' => array(
						array('@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $data['home_url']),
						array('@type' => 'ListItem', 'position' => 2, 'name' => 'PC Builder', 'item' => $url)
					)
				),
				array('@type' => 'FAQPage', 'mainEntity' => $faq_ld)
			)
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

		$data['breadcrumbs'] = array(
			array('text' => 'Home', 'href' => $data['home_url']),
			array('text' => 'PC Builder', 'href' => $url)
		);

		// Root-relative, so it works at /pc-builder and at index.php?route=...; versioned by file time
		// so browsers pick up a new builder straight away.
		$file = DIR_APPLICATION . 'view/javascript/pcbuilder/index.html';
		$data['frame_src'] = '/catalog/view/javascript/pcbuilder/index.html?v=' . (is_file($file) ? filemtime($file) : 0);

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/pcbuilder/page', $data));
	}

	/**
	 * Sitemap with the PC Builder page (listed in robots.txt): index.php?route=extension/pcbuilder/page/sitemap
	 */
	public function sitemap() {
		$file = DIR_APPLICATION . 'view/javascript/pcbuilder/index.html';
		$loc = htmlspecialchars(self::pageUrl($this->registry), ENT_XML1 | ENT_QUOTES, 'UTF-8');
		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
			. '<url><loc>' . $loc . '</loc><lastmod>' . date('Y-m-d', is_file($file) ? filemtime($file) : time()) . '</lastmod><changefreq>daily</changefreq><priority>0.9</priority></url>' . "\n"
			. '</urlset>';

		$this->response->addHeader('Content-Type: application/xml; charset=utf-8');
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->setOutput($xml);
	}

	/**
	 * The page's address: https://<store>/pc-builder when SEO addresses are on and the keyword row exists
	 * (oc_seo_url: query 'extension/pcbuilder/page', keyword 'pc-builder'), otherwise the normal route link.
	 * Also used by the floating button.
	 */
	public static function pageUrl($registry) {
		static $url = null;
		if ($url !== null) {
			return $url;
		}

		$config = $registry->get('config');
		$url = $registry->get('url')->link('extension/pcbuilder/page');

		if ($config->get('config_seo_url')) {
			$query = $registry->get('db')->query("SELECT keyword FROM `" . DB_PREFIX . "seo_url` WHERE `query` = 'extension/pcbuilder/page' AND store_id = '" . (int)$config->get('config_store_id') . "' AND language_id = '" . (int)$config->get('config_language_id') . "' LIMIT 1");
			if ($query->num_rows && preg_match('/^[a-z0-9-]+$/', $query->row['keyword'])) {
				$base = defined('HTTPS_SERVER') && HTTPS_SERVER ? HTTPS_SERVER : HTTP_SERVER;
				$url = rtrim($base, '/') . '/' . $query->row['keyword'];
			}
		}

		return $url;
	}
}
