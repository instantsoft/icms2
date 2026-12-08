<?php
/**
 * @property \modelContent $model
 */
class onContentMenuContent extends cmsAction {

    public function run($item) {

        switch ($item['action']) {
            case 'add':

                return $this->getMenuAddItems($item['menu_item_id']);

            case 'add_full':

                return $this->getMenuAddItems($item['menu_item_id'], true);

            case 'private_list':

                if (!$this->cms_user->is_logged) {
                    return false;
                }

                return $this->getMenuPrivateItems($item['menu_item_id']);

            case 'trash':

                if (!$this->cms_user->is_logged) {
                    return false;
                }

                $ctypes = $this->model->getContentTypes();
                if (!$ctypes) {
                    return false;
                }

                $allow_restore = false;

                foreach ($ctypes as $ctype) {
                    if (cmsUser::isAllowed($ctype['name'], 'restore')) {
                        $allow_restore = true;
                        break;
                    }
                }

                if (!$allow_restore) {
                    return false;
                }

                return [
                    'url'   => href_to($this->name, 'trash'),
                    'items' => false
                ];

            case 'filters':

                return $this->getMenuFiltersItems($item['menu_item_id']);

            default:
                break;
        }


        $ctype = $this->model->getContentTypeByName($item['action']);
        if (!$ctype) {
            return false;
        }

        return $this->getMenuCategoriesItems($item['menu_item_id'], $ctype, $item['options']);
    }

    private function getMenuFiltersItems($menu_item_id) {

        $current_ctype = cmsModel::getCachedResult('current_ctype');
        $current_ctype_category = cmsModel::getCachedResult('current_ctype_category');

        if (!$current_ctype) {
            return false;
        }

        if(!$this->model->isFiltersTableExists($current_ctype['name'])){
            return false;
        }

        $ctype_root = ((cmsConfig::get('ctype_default') && in_array($current_ctype['name'], cmsConfig::get('ctype_default'))) ? '' : $current_ctype['name']);

        $cat_id = 1;
        if ($current_ctype_category) {
            $cat_id = $current_ctype_category['id'] ?: 1;
        }

        $filters = $this->model->getContentFilters($current_ctype['name']);

        if (!$filters) {
            return false;
        }

        $result = ['replace' => true, 'items' => []];

        foreach ($filters as $filter) {

            if ($filter['cats'] && !in_array($cat_id, $filter['cats'])) {
                continue;
            }

            $result['items'][] = [
                'id'           => 'filters_list' . $filter['id'] . '.' . $menu_item_id,
                'parent_id'    => 0,
                'title'        => $filter['title'],
                'childs_count' => 0,
                'url'          => href_to($ctype_root, $current_ctype_category['slug']??null, $filter['slug'])
            ];
        }

        return $result;
    }

}
