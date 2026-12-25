<?php
/**
 * @property \modelActivity $model
 */
class onActivityGroupsAfterUpdate extends cmsAction {

    public function run($group) {

        $update = ['subject_title' => $group['title']];
        if (!empty($group['slug'])) {
            $update['subject_url'] = href_to_rel('groups', $group['slug']);
        }

        $this->updateEntry('groups', 'join', $group['id'], $update);
        $this->updateEntry('groups', 'leave', $group['id'], $update);

        cmsCache::getInstance()->clean('activity.entries');

        $this->model->filterEqual('group_id', $group['id'])->
            updateFiltered('activity', [
                'is_parent_hidden' => !empty($group['is_closed']) ? 1 : null
            ]);

        return $group;
    }

}
