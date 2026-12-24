<?php

class actionGroupsRemoveStaff extends cmsAction {

    public function run($group_id, $user_id) {

        $group = $this->model->getGroup($group_id);
        if (!$group) {
            return cmsCore::error404();
        }

        $group['access'] = $this->getGroupAccess($group);

        if (!$group['access']['is_owner'] && !$this->cms_user->is_admin) {
            return cmsCore::error404();
        }

        $membership = $this->model->getMembership($group['id'], $user_id);
        if (!$membership || $membership['role'] != modelGroups::ROLE_STAFF) {
            return cmsCore::error404();
        }

        $member = cmsCore::getModel('users')->getUser($membership['user_id']);
        if (!$member || $member['id'] == $group['owner_id']) {
            return cmsCore::error404();
        }

        if ($this->request->has('submit')) {

            $csrf_token = $this->request->get('csrf_token', '');
            if (!cmsForm::validateCSRFToken($csrf_token)) {
                return cmsCore::error404();
            }

            $this->model->updateMembershipRole($group['id'], $member['id'], modelGroups::ROLE_MEMBER);

            cmsUser::addSessionMessage(sprintf(LANG_GROUPS_STAFF_REMOVE_SUCCESS, $member['nickname']));

            $messenger = cmsCore::getController('messages');

            $messenger->addRecipient($member['id']);

            $group_link = '<a href="' . href_to('groups', $group['id']) . '">' . $group['title'] . '</a>';

            $notice = [
                'content' => sprintf(LANG_GROUPS_STAFF_REMOVE_NOTICE, $group_link),
                'options' => [
                    'is_closeable' => true
                ]
            ];

            $messenger->sendNoticePM($notice, 'groups_invite');

            return $this->redirectToAction($group['slug'], 'members');

        } else {

            // спрашиваем подтверждение
            return $this->cms_template->render('group_confirm', [
                'confirm' => [
                    'title'  => sprintf(LANG_GROUPS_STAFF_REMOVE_CONFIRM, $member['nickname']),
                    'action' => href_to('groups', 'remove_staff', [$group['id'], $user_id])
                ]
            ]);
        }
    }

}
