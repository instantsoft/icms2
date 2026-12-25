<?php

class actionCommentsRefresh extends cmsAction {

    public $request_params = [
        'tc' => [
            'default' => '',
            'rules'   => [
                ['required'],
                ['sysname'],
                ['max_length', 32]
            ]
        ],
        'ts' => [
            'default' => '',
            'rules'   => [
                ['required'],
                ['sysname'],
                ['max_length', 32]
            ]
        ],
        'ti' => [
            'default' => 0,
            'rules'   => [
                ['required'],
                ['digits']
            ]
        ],
        'tud' => [
            'default' => 0,
            'rules'   => [
                ['digits']
            ]
        ],
        'timestamp' => [
            'default' => 0,
            'rules'   => [
                ['required'],
                ['digits']
            ]
        ]
    ];

    public function run() {

        if (!$this->request->isAjax()) {
            return cmsCore::error404();
        }
        if (!$this->cms_user->is_logged) {
            return cmsCore::error404();
        }

        $timestamp         = $this->request->get('timestamp');
        $target_controller = $this->request->get('tc');
        $target_subject    = $this->request->get('ts');
        $target_id         = $this->request->get('ti');
        $target_user_id    = $this->request->get('tud');

        // Проверяем наличие контроллера и модели
        if (!(cmsCore::isControllerExists($target_controller) &&
                cmsCore::isModelExists($target_controller) &&
                cmsController::enabled($target_controller))) {
            return $this->cms_template->renderJSON([
                'error'  => false, 'total'  => 0, 'exists' => 0
            ]);
        }

        $comments_per_request = 5;

        if (!cmsUser::isAllowed('comments', 'view_all')) {
            $this->model->filterPrivacy();
        }

        $this->model->
                filterEqual('target_controller', $target_controller)->
                filterEqual('target_subject', $target_subject)->
                filterEqual('target_id', $target_id)->
                filterTimestampGt('date_pub', $timestamp)->
                filterNotEqual('user_id', $this->cms_user->id)->
                orderBy('id')->
                limit($comments_per_request);

        $total_count = $this->model->getCommentsCount();

        if (!$total_count) {
            return $this->cms_template->renderJSON([
                'error'  => false, 'total'  => 0, 'exists' => 0
            ]);
        }

        $comments = $this->model->joinCommentsRating($this->cms_user->id)->getComments($this->getCommentActions());

        // Получаем модель целевого контроллера
        $target_model = cmsCore::getModel($target_controller);

        // получаем опции, если есть
        $target_options = [];
        if (method_exists($target_model, 'getCommentsOptions')) {
            $target_options = $target_model->getCommentsOptions($target_subject);
        }

        $comments_collection = [];

        $template_name = !empty($target_options['template']) ? $target_options['template'] : $this->comment_template;

        foreach ($comments as $comment) {
            $comments_collection[] = [
                'id'        => $comment['id'],
                'parent_id' => $comment['parent_id'],
                'level'     => $comment['level'],
                'timestamp' => strtotime($comment['date_pub']),
                'html'      => $this->cms_template->render($template_name, [
                    'comments'       => [$comment],
                    'target_user_id' => $target_user_id,
                    'user'           => $this->cms_user,
                    'is_levels'      => true,
                    'is_controls'    => true,
                    'is_show_target' => false
                ], new cmsRequest([], cmsRequest::CTX_INTERNAL))
            ];
        }

        // Формируем и возвращаем результат
        return $this->cms_template->renderJSON([
            'error'    => false,
            'total'    => $total_count,
            'exists'   => $total_count > $comments_per_request ? $total_count - $comments_per_request : 0,
            'comments' => $comments_collection
        ]);
    }

}
