<?php if (!$items){ ?>
    <p class="alert alert-info mt-4">
        <?php echo LANG_LIST_EMPTY; ?>
    </p>
<?php return; } ?>

<?php
    $last_date = null;
    $today_date = date('j F Y');
    $yesterday_date = date('j F Y', time()-3600*24);
    $is_can_delete = cmsUser::isAllowed('activity', 'delete');
?>

<div class="icms-card icms-activity__list mt-3 mt-md-4">
    <?php foreach($items as $item) { ?>

        <?php $timestamp = strtotime($item['date_pub']); ?>
        <?php $item_date = date('j F Y', $timestamp); ?>
        <?php if ($item_date != $last_date){ ?>

            <?php
                switch($item_date){
                    case $today_date: $date = LANG_TODAY; break;
                    case $yesterday_date: $date = LANG_YESTERDAY; break;
                    default: $date = lang_date($item_date);
                }
            ?>
            <?php if ($last_date) { ?>
                </div>
            <?php } ?>
            <div class="icms-activity__list-day">
                <h4 class="icms-activity__list-day-title"><?php echo $date; ?></h4>
            <?php $last_date = $item_date; ?>

        <?php } ?>

        <?php $url = href_to_profile($item['user']); ?>

        <div class="icms-activity__list-item">
            <a href="<?php echo $url; ?>" class="icms-user-avatar small <?php if (!empty($item['user']['is_online'])){ ?>peer_online<?php } else { ?>peer_no_online<?php } ?>">
                <?php if($item['user']['avatar']){ ?>
                    <?php echo html_avatar_image($item['user']['avatar'], 'micro', $item['user']['nickname']); ?>
                <?php } else { ?>
                    <?php echo html_avatar_image_empty($item['user']['nickname'], 'avatar__mini'); ?>
                <?php } ?>
            </a>
            <div class="icms-activity__list-item-body">
                <h6 class="my-0 d-flex flex-wrap gap-1">
                    <a href="<?php echo $url; ?>">
                        <?php html($item['user']['nickname']); ?>
                    </a>
                    <span><?php echo $item['description']; ?></span>
                    <?php if ($item['is_private']) { ?>
                        <span class="is_private" title="<?php html(LANG_PRIVACY_PRIVATE); ?>">
                            <?php html_svg_icon('solid', 'lock'); ?>
                        </span>
                    <?php } ?>
                </h6>
                <?php if (!empty($item['images'])) { ?>
                    <div class="icms-activity__list-item-images icms-activity__list-item-desc">
                        <?php foreach($item['images'] as $image){ ?>
                            <a href="<?php echo $image['url']; ?>">
                                <img src="<?php echo $image['src']; ?>" class="img-fluid" alt="<?php html(!empty($image['title']) ? $image['title'] : $item['subject_title']); ?>">
                            </a>
                        <?php } ?>
                        <?php if($item['images_count'] > 5){ ?>
                            <a class="icms-activity__list-item-images-more" href="<?php echo $item['subject_url']; ?>">
                                +<span><?php echo ($item['images_count']-4); ?></span>
                            </a>
                        <?php } ?>
                    </div>
                <?php } ?>
                <div class="details">
                    <span class="date small text-muted<?php if(!empty($item['is_new'])){ ?> highlight_new<?php } ?>"><?php echo date('H:i', $timestamp); ?></span>
                    <span class="badge badge-activity"><?php echo $item['type_title']; ?></span>
                    <?php if (!empty($item['reply_url']) && cmsUser::isLogged()) { ?>
                        <a href="<?php echo $item['reply_url']; ?>" class="btn btn-sm">
                            <?php html_svg_icon('solid', 'reply'); ?>
                            <?php echo LANG_REPLY; ?>
                        </a>
                    <?php } ?>
                </div>
            </div>
            <?php if ($is_can_delete) { ?>
                <div class="dropdown">
                    <button class="btn btn-dylan" type="button" data-toggle="dropdown">
                        <?php html_svg_icon('solid', 'ellipsis-v'); ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right">
                        <a class="dropdown-item text-danger" href="<?php echo $this->href_to('delete', $item['id'], ['csrf_token' => cmsForm::getCSRFToken()]); ?>">
                            <?php html_svg_icon('solid', 'trash'); ?>
                            <?php html(LANG_DELETE); ?>
                        </a>
                    </div>
                </div>
            <?php } ?>
        </div>

    <?php } ?>
</div>
<?php if ($last_date) { ?>
    </div>
<?php } ?>
<?php echo html_pagebar($page, $perpage, $total, $page_url, $filters); ?>