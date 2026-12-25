<?php

    $this->addMenuItems('group_tabs', $this->controller->getGroupTabs($group));
    $this->addMenuItems('toolbar', $this->controller->getToolButtons($group));

    $this->setPagePatternTitle($group);
    if(!empty($filter_titles)){ $this->addToPageTitle(implode(', ', $filter_titles)); }
    $this->setPagePatternDescription($group);
    $this->setPagePatternH1($group);
$cover_img = '';
if(!empty($group['fields']['cover']['is_in_item']) && !empty($group['cover'])) {
    $cover_img = html_image_src($group['cover'], $group['fields']['cover']['handler']->getOption('size_full'), true);
}
?>

<div class="icms-groups-profile-header">
    <div class="icms-groups-profile-header__cover icms-bg__cover"<?php if ($cover_img){ ?> style="background-image: url(<?php echo $cover_img; ?>);"<?php } ?>></div>
    <div class="icms-groups-profile-header__info">
        <div class="icms-groups-profile-header__content d-flex flex-column flex-lg-row align-items-center align-items-lg-start">
            <div class="icms-groups-profile-header__avatar d-flex align-items-center justify-content-center mr-lg-3">
                <?php if (!empty($group['fields']['logo']['is_in_item']) && $group['logo']) { ?>
                    <div class="avatar icms-user-avatar d-flex">
                        <?php echo html_image($group['logo'], $group['fields']['logo']['handler']->getOption('size_full'), $group['title']); ?>
                    </div>
                <?php } ?>
            </div>

            <div class="name text-center text-lg-left pt-3">
                <?php if (!empty($group['fields']['title']['is_in_item'])) { ?>
                    <h1 class="h2 m-0 text-break">
                        <span>
                            <?php $this->pageH1(); ?>
                            <?php if (!empty($group['sub_title'])) { ?>
                                <span class="d-none d-lg-inline-block text-muted"> &middot; <?php html($group['sub_title']); ?></span>
                            <?php } ?>
                        </span>
                        <?php if ($group['is_closed']) { ?>
                            <span class="is_closed text-muted ml-2" data-toggle="tooltip" data-placement="top" title="<?php html(LANG_GROUP_IS_CLOSED_ICON); ?>">
                                <?php html_svg_icon('solid', 'lock'); ?>
                            </span>
                        <?php } ?>
                    </h1>
                <?php } ?>
            </div>
            <div class="icms-groups-g__header_counts d-grid grid-row gap-3 text-muted align-items-center pt-4 ml-lg-auto">
                <div title="<?php echo LANG_RATING; ?>" data-toggle="tooltip" data-placement="top">
                    <?php html_svg_icon('solid', 'star'); ?>
                    <span><?php echo $group['rating']; ?></span>
                </div>
                <div title="<?php echo LANG_GROUP_INFO_CREATED_DATE; ?>" data-toggle="tooltip" data-placement="top">
                    <?php html_svg_icon('solid', 'calendar-alt'); ?>
                    <span><?php echo string_date_age_max($group['date_pub'], true); ?></span>
                </div>
                <div title="<?php echo LANG_GROUP_INFO_OWNER; ?>" data-toggle="tooltip" data-placement="top">
                    <?php html_svg_icon('solid', 'user'); ?>
                    <a class="text-muted" href="<?php echo href_to('users', $group['owner_id']); ?>">
                        <?php html($group['owner_nickname']); ?>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!$group['is_closed'] || ($group['access']['is_member'] || $group['access']['is_moderator'])){ ?>
<div class="mobile-menu-wrapper mobile-menu-wrapper__tab mt-3">
    <?php $this->menu('group_tabs', true, 'icms-groups__tabs nav nav-tabs', 6); ?>
</div>
<?php } ?>