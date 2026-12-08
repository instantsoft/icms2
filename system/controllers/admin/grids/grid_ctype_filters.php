<?php

function grid_ctype_filters($controller, $ctype = []) {

    $options = [
        'is_sortable'   => false,
        'is_filter'     => false,
        'is_pagination' => false,
        'is_draggable'  => true,
        'drag_save_url' => href_to('admin', 'reorder', [$controller->model->getContentTypeTableName($ctype['name'], '_filters')]),
        'order_by'      => 'ordering',
        'order_to'      => 'asc',
        'show_id'       => false
    ];

    $cats = $controller->model->getCategoriesTree($ctype['name']);

    $ctype_root = ((cmsConfig::get('ctype_default') && in_array($ctype['name'], cmsConfig::get('ctype_default'))) ? '' : $ctype['name']);

    $columns = [
        'id' => [
            'title' => 'id'
        ],
        'title' => [
            'title' => LANG_TITLE,
            'href'  => href_to($controller->name, 'ctypes', ['filters_add', $ctype['id'], '{id}', 'edit']),
            'editable' => [
                'attributes' => ['placeholder' => '{title}'],
                'rules' => [
                    ['required'],
                    ['max_length', 100]
                ]
            ]
        ],
        'cats' => [
            'title' => LANG_CATEGORIES,
            'handler' => function ($value, $row) use($cats, $ctype_root) {
                $allowed_cats = json_decode($value, true);

                if (!$allowed_cats) {
                    return LANG_ALL;
                }

                $display_cats = '';

                foreach ($allowed_cats as $cat_id) {
                    $display_cats .= ' <a href="'.href_to($ctype_root, $cats[$cat_id]['slug'], $row['slug']).'" target="__blank" class="badge badge-secondary">'.$cats[$cat_id]['title'].'</a>';
                }

                return $display_cats;
            }
        ],
        'slug' => [
            'title' => LANG_SYSTEM_NAME,
            'width' => 350
        ]
    ];

    $actions = [
        [
            'title'  => LANG_VIEW,
            'icon'   => 'eye',
            'target' => '_blank',
            'href'   => href_to($ctype_root, '{slug}')
        ],
        [
            'title' => LANG_EDIT,
            'icon'  => 'pen',
            'href'  => href_to($controller->name, 'ctypes', ['filters_add', $ctype['id'], '{id}', 'edit'])
        ],
        [
            'title'   => LANG_DELETE,
            'class'   => 'text-danger',
            'icon'    => 'times-circle',
            'href'    => href_to($controller->name, 'ctypes', ['filters_delete', $ctype['id'], '{id}']),
            'confirm' => LANG_CP_FILTER_DELETE_CONFIRM
        ]
    ];

    return [
        'options' => $options,
        'columns' => $columns,
        'actions' => $actions
    ];
}
