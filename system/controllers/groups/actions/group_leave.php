<?php
/**
 * @property \modelGroups $model
 */
class actionGroupsGroupLeave extends cmsAction {

    public $lock_explicit_call = true;

    public function run($group) {

        if (!cmsForm::validateCSRFToken($this->request->get('csrf_token', ''))) {
            return cmsCore::error404();
        }

        if (!$group['access']['is_member'] || $group['access']['is_owner']) {
            return cmsCore::error404();
        }

        $group = cmsEventsManager::hook('group_before_leave', $group);

        $this->model->deleteMembership($group['id'], $this->cms_user->id);

        $group = cmsEventsManager::hook('group_after_leave', $group);

        cmsUser::addSessionMessage(LANG_GROUPS_LEAVE_MESSAGE, 'info');

        return $this->redirectToAction($group['slug']);
    }

}
