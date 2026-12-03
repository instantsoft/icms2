<?php
/**
 * @property \modelContent $model_backend_content
 */
class actionAdminContentCatsDelete extends cmsAction {

    public function run($ctype_id, $category_id) {

        $ctype = $this->model_backend_content->getContentType($ctype_id);
        if (!$ctype) {
            return cmsCore::error404();
        }

        $this->cms_core->uri_controller = 'content';
        $this->cms_core->controller     = 'content';
        $this->cms_core->uri_action     = $ctype['name'];
        $this->cms_core->uri            = $ctype['name'] . '/delcat/' . $category_id;

        $controller = cmsCore::getController('content', $this->request);

        $back_url = $this->getRequestBackUrl(href_to($this->name, 'content'));

        $controller->request->set('ctype_name', $ctype['name']);
        $controller->request->set('id', $category_id);
        $controller->request->set('back', $back_url);

        return $controller->executeAction('category_delete', []);
    }

}
