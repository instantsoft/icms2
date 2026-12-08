<?php

class modelMenu extends cmsModel {

    private static $all_menus      = null;
    private static $rendered_menus = [];

    private static function loadAllMenus() {
        if (self::$all_menus === null) {

            $model = new self();

            self::$all_menus = $model->filterEqual('is_enabled', 1)->getAllMenuItemsTree();
        }
    }

    public static function getMenuItemsByName($menu_name, $build_as_childs = false) {

        self::loadAllMenus();

        if (!empty(self::$all_menus[$menu_name])) {

            if (!in_array($menu_name, self::$rendered_menus)) {

                self::$rendered_menus[] = $menu_name;

                self::$all_menus[$menu_name] = self::buildMenu(self::$all_menus[$menu_name], true, $build_as_childs);
            }

            return self::$all_menus[$menu_name];
        }

        return [];
    }

    public function addMenu($item) {

        cmsCache::getInstance()->clean('menu.items');

        return $this->insert('menu', $item);
    }

    public function updateMenu($id, $item) {

        cmsCache::getInstance()->clean('menu.items');

        return $this->update('menu', $id, $item);
    }

    public function deleteMenu($id) {

        cmsCache::getInstance()->clean('menu.items');

        $this->delete('menu', $id);

        return $this->filterEqual('menu_id', $id)->deleteFiltered('menu_items');
    }

    public function getMenus() {

        return $this->limit(false)->orderBy('id', 'asc')->get('menu') ?: [];
    }

    public function getMenu($id, $by_field = 'id') {

        $this->useCache('menu.menus');

        return $this->getItemByField('menu', $by_field, $id);
    }

    public function getMenuItems($menu_id = false, $parent_id = false) {

        $this->useCache('menu.items');

        $this->select('COUNT(childs.id)', 'childs_count');

        $this->joinLeft('menu_items', 'childs', 'childs.parent_id = i.id AND childs.is_enabled = 1');

        if ($menu_id !== false) {
            $this->filterEqual('menu_id', $menu_id);
        }

        if ($parent_id !== false) {
            $this->filterEqual('parent_id', $parent_id);
        }

        $this->groupBy('id')->orderBy('ordering', 'asc');

        return $this->get('menu_items', function ($item, $model) {
            $item['options'] = cmsModel::yamlToArray($item['options']);
            $item['groups_view'] = cmsModel::yamlToArray($item['groups_view']);
            $item['groups_hide'] = cmsModel::yamlToArray($item['groups_hide']);
            return $item;
        });
    }

    public function getAllMenuItemsTree() {

        $menus = $this->select('menu.name', 'menu_name')->joinLeft('menu', 'menu', 'menu.id = i.menu_id')->getMenuItems();

        $result = [];

        if ($menus) {
            $menus = cmsEventsManager::hook('menu_before_list', $menus);
            foreach ($menus as $menu) {
                $result[$menu['menu_name']][$menu['id']] = $menu;
            }
        }

        return $result;
    }

    public static function buildMenu($menus, $parse_hooks = true, $build_as_childs = false) {

        $user     = cmsUser::getInstance();
        $replaced = ['csrf_token' => cmsForm::getCSRFToken()];

        $items = [];
        $delta = [];

        foreach ($menus as $item) {

            // Проверка доступа
            if (
                ($item['groups_view'] && !$user->isInGroups($item['groups_view'])) ||
                ($item['groups_hide'] && $user->isInGroups($item['groups_hide']))
            ) {
                if ($item['parent_id']) {
                    $delta[$item['parent_id']] = ($delta[$item['parent_id']] ?? 0) + 1;
                }
                continue;
            }

            $hook_result = ['items' => []];

            if ($parse_hooks && !empty($item['title']) && strpos($item['title'], '{user.') !== false) {
                $item['title'] = string_replace_user_properties($item['title']);
            }

            $is_root_added = false;

            // Обработка URL
            if ($parse_hooks && !empty($item['url'])) {

                $matches = [];

                $item['url'] = string_replace_keys_values($item['url'], $replaced);

                // если URL пункта меню содержит свойство пользователя
                if (strpos($item['url'], '{user.') !== false) {

                    $item['url'] = string_replace_user_properties($item['url']);

                // если URL пункта меню содержит шаблон {controller:action} или {controller:action:subject}
                // или с параметрами {controller:action?id=123&foo=bar} {controller:action:subject?id=123}
                } elseif (preg_match('/^{([a-z0-9]+):([a-z0-9_]+)(?::([a-z0-9_]+))?(?:\?([^}]+))?}$/i', $item['url'], $matches)) {

                    // то вызываем хук menu указанного контроллера
                    $controller = $matches[1];
                    $action     = $matches[2];
                    $subject    = $matches[3] ?? null;
                    $options    = [];

                    if (!empty($matches[4])) {
                        parse_str($matches[4], $options);
                    }

                    $hook_result = cmsEventsManager::hook('menu_' . $controller, [
                        'action'        => $action,
                        'options'       => $options,
                        'subject'       => $subject,
                        'menu_item_id'  => $item['id'],
                        'menu_item_url' => $item['url'],
                        'menu_item'     => $item
                    ], false);

                    if (!$hook_result) {
                        continue;
                    }

                    // Хук заменяет основной пункт своими пунктами
                    if (!empty($hook_result['replace'])) {

                        foreach ($hook_result['items'] as $i) {
                            $i['menu_id'] = $item['menu_id'];

                            $options = $i['options'] ?? [];
                            $options['class'] = $options['class'] ?? '';
                            $i['options'] = array_merge($item['options'], $options);

                            $items[$i['id']] = $i;
                        }

                        continue;
                    }

                    $item['url']          = $hook_result['url'] ?? '';
                    $item['counter']      = $hook_result['counter'] ?? ($item['counter'] ?? 0);
                    $item['title']        = $hook_result['title'] ?? $item['title'];
                    $item['childs_count'] = !empty($hook_result['items']) ? count($hook_result['items']) : $item['childs_count'];

                    $is_root_added = true;
                }

                $is_external = mb_strpos($item['url'], '://') !== false;
                $is_hash     = mb_strpos($item['url'], '#') === 0;

                if (!$is_root_added && !$is_external && !$is_hash) {
                    $item['url'] = href_to($item['url']);
                }
            }

            // Добавляем основной пункт меню
            $items[$item['id']] = $item;

            // получаем дополнительные пункты меню
            if (!empty($hook_result['items'])) {
                foreach ($hook_result['items'] as $i) {
                    $i['menu_id']    = $item['menu_id'];
                    $options = $i['options'] ?? [];
                    $options['class'] = $options['class'] ?? '';
                    $i['options']    = array_merge($item['options'], $options);
                    $items[$i['id']] = $i;
                }
            }
        }

        // Коррекция счетчиков дочерних элементов
        foreach ($delta as $item_id => $d) {
            if (isset($items[$item_id])) {
                $items[$item_id]['childs_count'] -= $d;
            }
        }

        $tree = [];

        cmsModel::buildTreeRecursive($items, $tree, 0, 1, $build_as_childs);

        return $tree;
    }

    public function getMenuItemsTree($menu_id, $parse_hooks = true) {

        $result = $this->getMenuItems($menu_id);

        if (!$result) {
            return false;
        }

        return self::buildMenu($result, $parse_hooks);
    }

    public function getMenuItem($id) {

        return $this->getItemById('menu_items', $id, function ($item, $model) {
            $item['options'] = cmsModel::yamlToArray($item['options']);
            $item['groups_view'] = cmsModel::yamlToArray($item['groups_view']);
            $item['groups_hide'] = cmsModel::yamlToArray($item['groups_hide']);
            return $item;
        });
    }

    public function addMenuItem($item) {

        $this->filterEqual('parent_id', $item['parent_id']);

        $item['ordering'] = $this->getNextOrdering('menu_items');

        cmsCache::getInstance()->clean('menu.items');

        return $this->insert('menu_items', $item);
    }

    public function updateMenuItem($id, $item) {

        cmsCache::getInstance()->clean('menu.items');

        return $this->update('menu_items', $id, $item);
    }

    public function copyMenuItem($menu_id, $items) {

        $id_map = [];

        $rows = $this->filterIn('id', $items)->
                orderByRaw('i.parent_id ASC, i.ordering ASC')->
                get('menu_items') ?: [];

        foreach ($rows as $item) {

            $old_id = $item['id'];

            unset($item['id']);

            $item['menu_id'] = $menu_id;
            $item['parent_id'] = $id_map[$item['parent_id']] ?? ($item['parent_id'] ?: 0);

            $id = $this->insert('menu_items', $item);

            $id_map[$old_id] = $id;
        }

        cmsCache::getInstance()->clean('menu.items');

        return true;
    }

    public function moveMenuItem($menu_id, $items) {

        cmsCache::getInstance()->clean('menu.items');

        foreach ($items as $item_id) {
            if ($item_id && is_numeric($item_id)) {
                $this->update('menu_items', $item_id, ['menu_id' => $menu_id]);
            }
        }

        return true;
    }

    public function deleteMenuItem($id) {

        $item = $this->getMenuItem($id);

        $tree = $this->getMenuItemsTree($item['menu_id'], false);

        $level      = false;
        $node_start = false;
        $to_delete  = [$id];
        $to_reorder = [];

        foreach ($tree as $item) {

            if ($item['id'] == $id) {
                $node_start = true;
                $level      = $item['level'];
                continue;
            }

            if ($node_start) {
                if ($item['level'] > $level) {
                    $to_delete[] = $item['id'];
                    continue;
                } else {
                    $node_start = false;
                }
            }

            $to_reorder[] = $item['id'];
        }

        foreach ($to_delete as $item_id) {
            $this->delete('menu_items', $item_id);
        }

        $this->reorderByList('menu_items', $to_reorder);

        cmsCache::getInstance()->clean('menu.items');

        return true;
    }

}
