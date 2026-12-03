<?php
/**
 * @property \modelAdmin $model
 */
class actionAdminControllersEventsToggle extends cmsAction {

    public function run($id) {

        if (!cmsForm::validateCSRFToken($this->request->get('csrf_token', ''))) {
            return $this->cms_template->renderJSON([
                'error' => true
            ]);
        }

        $item = $this->model->getItemByField('events', 'id', $id);
        if (!$item) {
            return $this->cms_template->renderJSON([
                'error' => true
            ]);
        }

        $is_pub = $item['is_enabled'] ? 0 : 1;

        $this->model->update('events', $id, [
            'is_enabled' => $is_pub
        ]);

        cmsCache::getInstance()->clean('events');

        return $this->cms_template->renderJSON([
            'error' => false,
            'is_on' => $is_pub
        ]);
    }

}
