<?php
/**
 * AKNET PC builder page: index.php?route=extension/pcbuilder/page
 * Shows the builder inside the store's normal header and footer. The builder itself is a
 * static page (catalog/view/javascript/pcbuilder/index.html) loaded in a frame, so its styles
 * and the theme's styles can't affect each other. Reads nothing from the database.
 */
class ControllerExtensionPcbuilderPage extends Controller {
	public function index() {
		$this->document->setTitle('PC Builder');
		$this->document->setDescription('Build your PC with parts in stock at AKNET: live prices, compatibility checks and a 3D preview.');

		$data['heading_title'] = 'PC Builder';

		$data['breadcrumbs'] = array(
			array('text' => 'Home', 'href' => $this->url->link('common/home')),
			array('text' => 'PC Builder', 'href' => $this->url->link('extension/pcbuilder/page'))
		);

		// Version the frame address by file time so browsers pick up a new builder straight away.
		$file = DIR_APPLICATION . 'view/javascript/pcbuilder/index.html';
		$data['frame_src'] = 'catalog/view/javascript/pcbuilder/index.html?v=' . (is_file($file) ? filemtime($file) : 0);

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/pcbuilder/page', $data));
	}
}
