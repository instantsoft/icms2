<?php

    if($this->controller->listIsAllowed()){
        $this->addBreadcrumb(LANG_USERS, href_to('users'));
    }
    $this->addBreadcrumb($profile['nickname'], href_to_profile($profile));
    $this->addBreadcrumb($list_header, href_to_profile($profile, ['content', $ctype['name']]));

    if ($folders && $folder_id && isset($folders[$folder_id])){
        $this->addBreadcrumb($folders[$folder_id]['title']);
    }

    if (cmsUser::isAllowed($ctype['name'], 'add')) {

        $this->addToolButton([
            'class' => 'add',
            'icon' => 'plus-circle',
            'title' => sprintf(LANG_CONTENT_ADD_ITEM, $ctype['labels']['create']),
            'href'  => href_to($ctype['name'], 'add').(($folder_id  && is_numeric($folder_id) && ($user->id == $profile['id'] || $user->is_admin)) ? '?folder_id='.$folder_id : ''),
        ]);

    }

    if ($folder_id  && is_numeric($folder_id) && ($user->id == $profile['id'] || $user->is_admin)){

        $this->addToolButton([
            'class' => 'folder_edit',
            'icon' => 'pen-square',
            'title' => LANG_EDIT_FOLDER,
            'href'  => href_to($ctype['name'], 'editfolder', $folder_id),
        ]);

        $this->addToolButton([
            'class' => 'folder_delete',
            'icon'  => 'folder-minus',
            'title' => LANG_DELETE_FOLDER,
            'href'  => href_to($ctype['name'], 'delfolder', $folder_id),
            'data'  => ['confirm' => LANG_DELETE_FOLDER_CONFIRM]
        ]);

    }

    if ($user->is_admin){
        $this->addToolButton([
            'class' => 'page_gear',
            'icon' => 'wrench',
            'title' => sprintf(LANG_CONTENT_TYPE_SETTINGS, mb_strtolower($ctype['title'])),
            'href'  => href_to('admin', 'ctypes', ['edit', $ctype['id']])
        ]);
    }
?>
<?php if(empty($hide_h1)) { ?>

    <?php $this->renderChild('profile_header', ['profile' => $profile, 'meta_profile' => $meta_profile, 'is_can_view' => false, 'fields' => $fields]); ?>

    <div class="d-flex mt-3 mt-lg-4">
        <h2 class="m-0"><?php echo $list_header_h1; ?></h2>
        <?php if ($toolbar_html) { ?>
            <div class="ml-auto"><?php echo html_each($toolbar_html); ?></div>
        <?php } ?>
    </div>

<?php } ?>

<?php if (!empty($datasets) || $folders){ ?>
<div class="row align-content-end">
    <?php if (!empty($datasets)){ ?>
        <div class="col-sm">
            <?php $this->renderAsset('ui/datasets-panel', [
                'datasets'        => $datasets,
                'dataset_name'    => $dataset,
                'current_dataset' => $current_dataset,
                'base_ds_url'     => $base_ds_url
            ]); ?>
        </div>
    <?php } ?>
    <?php if ($folders){ ?>
        <div class="col-auto">
            <div class="dropdown mt-<?php echo (!empty($datasets) ? 'lg-' : ''); ?>3">
                <div class="dropdown-menu">
                    <?php foreach($folders as $folder){ ?>
                        <?php
                            $is_selected = $folder['id'] == $folder_id;
                            $url = $folder['id'] ?
                                    href_to_profile($profile, ['content', $ctype['name'], $folder['id']]) :
                                    href_to_profile($profile, ['content', $ctype['name']]);
                        ?>
                        <?php if ($is_selected){ $current_folder = $folder; ?>
                            <span class="dropdown-item active"><?php echo $folder['title']; ?></span>
                        <?php } else { ?>
                            <a class="dropdown-item" href="<?php echo $url; ?>">
                                <?php echo $folder['title']; ?>
                            </a>
                        <?php } ?>
                    <?php } ?>
                </div>
                <button class="btn btn-secondary dropdown-toggle" type="button" data-toggle="dropdown">
                    <?php echo (!empty($current_folder) ? $current_folder['title'] : LANG_ALL); ?>
                </button>
            </div>
        </div>
    <?php } ?>
</div>
<?php } ?>

<?php echo $html; ?>

<?php $hooks_html = cmsEventsManager::hookAll("content_{$ctype['name']}_items_html", ['user_view', $ctype, $profile, (!empty($current_folder) ? $current_folder : [])]); ?>
<?php if ($hooks_html) { ?>
    <div class="sub_items_list mt-3 mt-lg-4">
        <?php echo html_each($hooks_html); ?>
    </div>
<?php } ?>