<?php
class formContentCategoryDelete extends cmsForm {

    public function init($ctype) {

        return [
            'basic' => [
                'type' => 'fieldset',
                'childs' => [
                    new fieldHidden('back', []),
                    new fieldCheckbox('is_delete_items', [
                        'title' => LANG_CONTENT_DELETE_CATEGORY_ITEMS,
                        'hint'  => LANG_CONTENT_DELETE_CATEGORY_ITEMS_HINT
                    ]),
                    new fieldList('move_cat_id', [
                        'title' => LANG_CONTENT_MOVE_CATEGORY_ITEMS,
                        'hint'  => LANG_CONTENT_MOVE_CATEGORY_ITEMS_HINT,
                        'generator' => function($cat) use ($ctype) {

                            $content_model = cmsCore::getModel('content');
                            $tree = $content_model->limit(0)->getCategoriesTree($ctype['name'], true);

                            if ($tree){
                                foreach($tree as $item){
                                    $items[$item['id']] = str_repeat('- ', $item['ns_level']).' '.$item['title'];
                                }
                            }

                            return $items;
                        },
                        'visible_depend' => ['is_delete_items' => ['show' => ['0']]]
                    ])
                ]
            ]
        ];
    }

}
