<?php
namespace Opencart\Admin\Controller\Extension\Automatio\Module;

use Automatio\AutomatioException;
use Automatio\Client;
use Automatio\Desk;

require_once(DIR_EXTENSION . 'automatio/system/library/automatio/autoload.php');

/**
 * Class Automatio
 *
 * The settings, the page "Ask Automatio" and the calls that page makes.
 *
 * @package Opencart\Admin\Controller\Extension\Automatio\Module
 */
class Automatio extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/automatio/module/automatio';

	/**
	 * Index
	 *
	 * The settings.
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language(self::ROUTE);

		$this->document->setTitle($this->language->get('heading_title'));

		$data = $this->frame($this->language->get('text_settings'), self::ROUTE);

		$data['save'] = $this->link(self::ROUTE . '.save');
		$data['back'] = $this->link('marketplace/extension', '&type=module');

		$data['module_automatio_status'] = $this->config->get('module_automatio_status');

		// The saved key is never sent to the browser.
		$data['has_key'] = (string)$this->config->get('module_automatio_key') !== '';

		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	/**
	 * Save
	 *
	 * Checks a new key with Automatio before it is saved.
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		$key = trim((string)($this->request->post['module_automatio_key'] ?? ''));

		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		} elseif ($key !== '') {
			try {
				(new Client($key, null, 'opencart'))->key();
			} catch (AutomatioException $e) {
				$json['error']['key'] = $e->getMessage();
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_automatio', [
				'module_automatio_status' => (int)!empty($this->request->post['module_automatio_status']),
				'module_automatio_key'    => $key !== '' ? $key : (string)$this->config->get('module_automatio_key')
			]);

			$json['success'] = $this->language->get('text_saved');
		}

		$this->answer($json);
	}

	/**
	 * Panel
	 *
	 * The page "Ask Automatio".
	 *
	 * @return void
	 */
	public function panel(): void {
		$this->load->language(self::ROUTE);

		$this->document->setTitle($this->language->get('text_menu'));

		$folder = HTTP_CATALOG . 'extension/automatio/admin/view/';

		$this->document->addStyle($folder . 'stylesheet/desk.css?v=1.0.0');
		$this->document->addScript($folder . 'javascript/desk.js?v=1.0.0');

		$data = $this->frame($this->language->get('text_menu'), self::ROUTE . '.panel');

		$data['settings'] = $this->link(self::ROUTE);
		$data['desk'] = $this->isReady() ? $this->link(self::ROUTE . '.desk') : '';

		$this->response->setOutput($this->load->view(self::ROUTE . '_panel', $data));
	}

	/**
	 * Desk
	 *
	 * Answers one call of the panel. The panel calls again every few seconds, so no call waits for a task.
	 *
	 * @return void
	 */
	public function desk(): void {
		$this->load->language(self::ROUTE);

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || !$this->isReady() || !$this->user->hasPermission('modify', self::ROUTE)) {
			$this->answer(['ok' => false, 'message' => $this->language->get('error_permission')]);

			return;
		}

		$key = (string)$this->config->get('module_automatio_key');

		$desk = new Desk(new Client($key, null, 'opencart'), $key, (string)$this->user->getId(), function(string $title, string $html): array {
			return $this->draft($title, $html);
		});

		// OpenCart escapes what is posted. The text goes to Automatio as it was written.
		$input = array_map(static fn ($value) => is_string($value) ? html_entity_decode($value, ENT_COMPAT, 'UTF-8') : '', $this->request->post);

		$this->answer($desk->handle($input));
	}

	/**
	 * Install
	 *
	 * Adds the page to the menu.
	 *
	 * @return void
	 */
	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/module')) {
			return;
		}

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('automatio');
		$this->model_setting_event->addEvent([
			'code'        => 'automatio',
			'description' => 'Adds "Ask Automatio" to the menu of the admin.',
			'trigger'     => 'admin/view/common/column_left/before',
			'action'      => self::ROUTE . '.menu',
			'status'      => true,
			'sort_order'  => 1
		]);
	}

	/**
	 * Uninstall
	 *
	 * @return void
	 */
	public function uninstall(): void {
		if (!$this->user->hasPermission('modify', 'extension/module')) {
			return;
		}

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('automatio');
	}

	/**
	 * Menu
	 *
	 * Event for admin/view/common/column_left/before.
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	public function menu(string &$route, array &$data): void {
		if (!$this->isReady() || !isset($this->session->data['user_token']) || !$this->user->hasPermission('access', self::ROUTE)) {
			return;
		}

		$this->load->language(self::ROUTE, 'automatio');

		$item = [
			'id'       => 'menu-automatio',
			'icon'     => 'fa-solid fa-magnifying-glass',
			'name'     => $this->language->get('automatio_text_menu'),
			'href'     => $this->link(self::ROUTE . '.panel'),
			'children' => []
		];

		$place = array_search('menu-extension', array_column($data['menus'], 'id'));

		array_splice($data['menus'], $place === false ? count($data['menus']) : $place, 0, [$item]);
	}

	/**
	 * Saves an answer as a blog article that is switched off.
	 *
	 * @param string $title
	 * @param string $html
	 *
	 * @return array<string, string>
	 */
	private function draft(string $title, string $html): array {
		if (!$this->user->hasPermission('modify', 'cms/article')) {
			return ['message' => $this->language->get('error_permission')];
		}

		$this->load->model('localisation/language');

		$descriptions = [];

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$descriptions[$language['language_id']] = [
				'image'            => '',
				'name'             => htmlspecialchars(mb_substr($title, 0, 255), ENT_COMPAT, 'UTF-8'),
				'description'      => htmlspecialchars($html, ENT_COMPAT, 'UTF-8'),
				'tag'              => '',
				'meta_title'       => htmlspecialchars(mb_substr($title, 0, 255), ENT_COMPAT, 'UTF-8'),
				'meta_description' => '',
				'meta_keyword'     => ''
			];
		}

		$this->load->model('cms/article');

		$article_id = $this->model_cms_article->addArticle([
			'topic_id'            => 0,
			'author'              => $this->language->get('text_byline'),
			'status'              => 0,
			'article_description' => $descriptions,
			'article_store'       => [0],
			'article_seo_url'     => [],
			'article_layout'      => []
		]);

		return [
			'url'     => $this->link('cms/article.form', '&article_id=' . $article_id),
			'message' => $this->language->get('text_draft')
		];
	}

	private function isReady(): bool {
		return $this->config->get('module_automatio_status') && (string)$this->config->get('module_automatio_key') !== '';
	}

	private function link(string $route, string $more = ''): string {
		return $this->url->link($route, 'user_token=' . $this->session->data['user_token'] . $more, true);
	}

	/**
	 * @param string $title
	 * @param string $route
	 *
	 * @return array<string, mixed>
	 */
	private function frame(string $title, string $route): array {
		return [
			'title'       => $title,
			'breadcrumbs' => [
				['text' => $this->language->get('text_home'), 'href' => $this->link('common/dashboard')],
				['text' => $this->language->get('text_extension'), 'href' => $this->link('marketplace/extension', '&type=module')],
				['text' => $title, 'href' => $this->link($route)]
			],
			'header'      => $this->load->controller('common/header'),
			'column_left' => $this->load->controller('common/column_left'),
			'footer'      => $this->load->controller('common/footer')
		];
	}

	/**
	 * @param array<string, mixed> $json
	 *
	 * @return void
	 */
	private function answer(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
