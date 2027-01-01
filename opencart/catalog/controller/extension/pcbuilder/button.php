<?php
/**
 * AKNET PC builder: floating "Explore our PC Builder" button, bottom right of every store page.
 *
 * Runs on the event "catalog/view/common/footer/after" (one row in oc_event) and appends a link
 * to the page as it is sent out. No theme file is edited; deleting the event row turns it off.
 * Sits just left of the theme's own back-to-top button. Not shown on the builder page itself. Reads nothing from the database.
 */
class ControllerExtensionPcbuilderButton extends Controller {
	public function index(&$route, &$args, &$output) {
		if (isset($this->request->get['route']) && $this->request->get['route'] === 'extension/pcbuilder/page') {
			return;
		}

		if (!is_string($output) || strpos($output, 'id="pcb-fab"') !== false) {
			return;
		}

		// Same address as the page's canonical (/pc-builder when SEO addresses are on).
		require_once DIR_APPLICATION . 'controller/extension/pcbuilder/page.php';
		$href = htmlspecialchars(ControllerExtensionPcbuilderPage::pageUrl($this->registry), ENT_QUOTES, 'UTF-8');

		// On phones the button shows on the homepage only (elsewhere it could cover the page's own buttons).
		$route = isset($this->request->get['route']) ? (string)$this->request->get['route'] : '';
		$is_home = ($route === '' || $route === 'common/home');

		$html = '<a id="pcb-fab"' . ($is_home ? '' : ' class="pcb-inner"') . ' href="' . $href . '" aria-label="Explore our PC Builder">'
			. '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
			. '<rect x="6" y="2.5" width="12" height="19" rx="2"/><circle cx="12" cy="15" r="3"/><path d="M9 6.5h6M9 9h6"/></svg>'
			. '<span class="pcb-t"><span class="pcb-s">Explore our</span><span class="pcb-b">PC Builder</span></span></a>'
			. '<style>'
			. '#pcb-fab{position:fixed;right:72px;bottom:18px;z-index:999;display:inline-flex;align-items:center;gap:13px;'
			. 'padding:13px 30px 13px 18px;border-radius:999px;color:#fff!important;font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;'
			. 'text-decoration:none!important;letter-spacing:.01em;overflow:hidden;'
			. 'background:linear-gradient(135deg,#22a3ee 0%,#1376c8 50%,#6a3fe0 100%);'
			. 'box-shadow:0 6px 18px rgba(19,118,200,.38),inset 0 1px 0 rgba(255,255,255,.4);transition:transform .2s,box-shadow .2s}'
			. '#pcb-fab:hover{transform:translateY(-2px);box-shadow:0 10px 26px rgba(19,118,200,.48),inset 0 1px 0 rgba(255,255,255,.45)}'
			. '#pcb-fab:focus-visible{outline:3px solid #ffbf47;outline-offset:3px}'
			. '#pcb-fab svg{width:32px;height:32px;flex:none}'
			. '#pcb-fab .pcb-t{position:relative;z-index:1;display:flex;flex-direction:column;align-items:flex-start;gap:3px;text-align:left}'
			. '#pcb-fab .pcb-s{font-size:13.5px;font-weight:500;line-height:1.1;opacity:.92}'
			. '#pcb-fab .pcb-b{font-size:21px;font-weight:700;line-height:1.1;letter-spacing:.01em}'
			. '#pcb-fab::after{content:"";position:absolute;top:0;left:-60%;width:40%;height:100%;pointer-events:none;'
			. 'background:linear-gradient(100deg,transparent,rgba(255,255,255,.6),transparent);transform:skewX(-20deg);animation:pcbShine 3.2s ease-in-out infinite}'
			. '@keyframes pcbShine{0%,55%{left:-60%}100%{left:130%}}'
			. '@media (max-width:600px){#pcb-fab{right:60px;bottom:12px;gap:10px;padding:10px 20px 10px 14px}#pcb-fab svg{width:26px;height:26px}#pcb-fab .pcb-s{font-size:12px}#pcb-fab .pcb-b{font-size:17px}}'
			. '@media (prefers-reduced-motion:reduce){#pcb-fab::after{display:none}#pcb-fab{transition:none}}'
			. '@media (max-width:767px){#pcb-fab.pcb-inner{display:none!important}}'
			. '@media print{#pcb-fab{display:none}}'
			. '</style>';

		$pos = strripos($output, '</body>');
		$output = ($pos === false) ? $output . $html : substr_replace($output, $html, $pos, 0);
	}
}
