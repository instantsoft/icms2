<?php

class actionUsersProfileEditSessionsDelete extends cmsAction {

    public $lock_explicit_call = true;

    public function run($profile, $id = null) {

        if (!$id || !cmsForm::validateCSRFToken($this->request->get('csrf_token', ''))) {
            return cmsCore::error404();
        }

        // проверяем наличие доступа
        if (!$this->is_own_profile && !$this->cms_user->is_admin) {
            return cmsCore::error404();
        }

        // Сессии других администраторов нельзя удалить
        if ($this->cms_user->is_admin && !$this->is_own_profile && $profile['is_admin']) {
            return cmsCore::error404();
        }

        $ses = $this->model->getItemById('{users}_auth_tokens', $id);
        if (!$ses || $ses['user_id'] != $profile['id']) {
            return cmsCore::error404();
        }

        $this->model->deleteAuthToken($ses['auth_token']);

        cmsUser::addSessionMessage(LANG_USERS_SESSIONS_DELETE, 'success');

        return $this->redirectToAction($profile['id'], ['edit', 'sessions']);
    }

}
