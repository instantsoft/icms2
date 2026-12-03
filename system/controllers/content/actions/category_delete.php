<?php
/**
 * @property \modelContent $model
 */
class actionContentCategoryDelete extends cmsAction {

    public function run() {

        // Получаем название типа контента и сам тип
        $ctype = $this->model->getContentTypeByName($this->request->get('ctype_name', ''));
        if (!$ctype) {
            return cmsCore::error404();
        }

        // проверяем наличие доступа
        if (!cmsUser::isAllowed($ctype['name'], 'delete_cat')) {
            return cmsCore::error404();
        }

        $category = $this->model->getCategory($ctype['name'], $this->request->get('id', 0));
        if (!$category) {
            return cmsCore::error404();
        }

        $data = ['back' => $this->getRequestBackUrl()];

        $form = $this->getForm('category_delete', [$ctype]);

        if ($this->request->has('move_cat_id')) {

            $data = $form->parse($this->request, true);

            $errors = $form->validate($this, $data);

            if ($errors) {
                return $this->cms_template->renderJSON([
                    'errors' => $errors
                ]);
            }

            $tree_path = $category['parent_id'] == 1 ? "{$ctype['id']}.1" : "/{$ctype['id']}.1/{$ctype['id']}.{$category['parent_id']}";

            cmsUser::setCookiePublic('content_tree_path', $tree_path);

            if ($category['path'] && count($category['path']) > 1) {
                $path   = array_values($category['path']);
                $parent = $path[count($category['path']) - 2];
            }

            [$ctype, $category] = cmsEventsManager::hook(
                ['content_category_before_delete', "content_{$ctype['name']}_category_before_delete"],
                [$ctype, $category],
                null,
                $this->request
            );

            $this->model->deleteCategory($ctype['name'], $category['id'], $data['is_delete_items'], $data['move_cat_id']);

            [$ctype, $category] = cmsEventsManager::hook(
                ['content_category_after_delete', "content_{$ctype['name']}_category_after_delete"],
                [$ctype, $category],
                null,
                $this->request
            );

            cmsUser::addSessionMessage(LANG_DELETE_SUCCESS, 'success');

            $back_url = $this->getRequestBackUrl();

            if (!$back_url) {
                if ($ctype['options']['list_on']) {
                    if (isset($parent)) {
                        $back_url = href_to($ctype['name'], $parent['slug']);
                    } else {
                        $back_url = href_to($ctype['name']);
                    }
                } else {
                    $back_url = href_to_home();
                }
            }

            $result = [
                'redirect_uri' => $back_url,
                'errors'       => false
            ];

            return $this->cms_template->renderJSON($result);
        }

        $this->cms_template->renderAsset('ui/typical_form', [
            'submit_title' => LANG_CONTINUE,
            'page_danger'  => sprintf(LANG_DELETE_CATEGORY_CONFIRM, $category['title']),
            'action'       => href_to($ctype['name'], 'delcat', [$category['id']]),
            'data'         => $data,
            'form'         => $form,
            'errors'       => false
        ], $this->request);
    }

}
