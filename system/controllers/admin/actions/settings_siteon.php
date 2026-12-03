<?php

class actionAdminSettingsSiteon extends cmsAction {

    public function run() {

        if (!cmsForm::validateCSRFToken($this->request->get('csrf_token', ''))) {
            return $this->redirectBack();
        }

        $result = cmsConfig::getInstance()->update('is_site_on', 1);

        if (!$result) {
            cmsUser::addSessionMessage(
                LANG_CP_SETTINGS_NOT_WRITABLE . ' ' . sprintf(LANG_CP_CHECK_PERM_FILE_DIR, '/system/config/config.php', '/system/config/'),
                'error'
            );
        }

        return $this->redirectBack();
    }

}
