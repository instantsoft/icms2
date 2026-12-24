<?php
/**
 * @property \modelGroups $model
 */
class actionGroupsGroupEnter extends cmsAction {

    public $lock_explicit_call = true;

    public function run($group) {

        if (!cmsForm::validateCSRFToken($this->request->get('csrf_token', ''))) {
            return cmsCore::error404();
        }

        if (!$this->cms_user->is_logged) {
            return cmsCore::error404();
        }

        if ($group['access']['is_member'] || $group['join_policy'] == modelGroups::JOIN_POLICY_FREE) {
            return $this->redirectToAction($group['slug']);
        }

        if ($this->model->getMembership($group['id'], $this->cms_user->id)) {
            return $this->redirectToAction($group['slug']);
        }

        $is_send_request = $this->model->getInviteRequest($group['id'], $this->cms_user->id);

        if ($is_send_request) {

            cmsUser::addSessionMessage(LANG_GROUPS_REQ_ERROR, 'error');

            return $this->redirectToAction($group['slug']);
        }

        $this->model->addInvite([
            'group_id' => $group['id'],
            'user_id'  => $this->cms_user->id
        ]);

        $messenger = cmsCore::getController('messages');

        $staff = $this->model->getMembers($group['id'], modelGroups::ROLE_STAFF);

        foreach ($staff as $user) {

            $messenger->clearRecipients()->addRecipient($user['id']);

            //
            // Личное сообщение
            //
            $sender_link = '<a href="' . href_to_profile($this->cms_user) . '">' . $this->cms_user->nickname . '</a>';
            $group_link  = '<a href="' . href_to('groups', $group['slug']) . '">' . $group['title'] . '</a>';

            $notice = [
                'content' => sprintf(LANG_GROUPS_REQUEST_NOTICE, $sender_link, $group_link),
                'options' => [
                    'is_closeable' => true
                ],
                'actions' => [
                    'accept'  => [
                        'title'      => LANG_ACCEPT,
                        'controller' => $this->name,
                        'action'     => 'accept_request',
                        'params'     => [$group['id'], $this->cms_user->id]
                    ],
                    'decline' => [
                        'title'      => LANG_DECLINE,
                        'controller' => $this->name,
                        'action'     => 'decline_request',
                        'params'     => [$group['id'], $this->cms_user->id]
                    ]
                ]
            ];

            $messenger->sendNoticePM($notice, 'groups_invite');

            //
            // E-mail
            //
            $messenger->sendNoticeEmail('groups_request', [
                'user_nickname' => $this->cms_user->nickname,
                'user_url'      => href_to_profile($this->cms_user, false, true),
                'group_title'   => $group['title'],
                'group_url'     => href_to_abs('groups', $group['slug']),
                'requests_url'  => href_to_abs('groups', $group['slug'], ['edit', 'requests'])
            ], 'groups_invite');
        }

        cmsUser::addSessionMessage(LANG_GROUPS_REQ_SUCCESS, 'success');

        return $this->redirectToAction($group['slug']);
    }

}
