<?php

if(!empty($page_title)) {
    $this->setPageTitle($page_title);
}

if(!empty($breadcrumbs)) {
    foreach ($breadcrumbs as $breadcrumb) {

        if(!is_array($breadcrumb)){
            $breadcrumb = [$breadcrumb, ''];
        }

        $this->addBreadcrumb(string_replace_keys_values($breadcrumb[0], $data), string_replace_keys_values($breadcrumb[1], $data));
    }
}
?>
<?php if(!empty($page_hint)) { ?>
    <div class="alert alert-info">
        <?php echo $page_hint; ?>
    </div>
<?php } ?>
<?php if(!empty($page_danger)) { ?>
    <div class="alert alert-danger">
        <?php echo $page_danger; ?>
    </div>
<?php } ?>
<?php
$this->renderForm($form, $data, [
    'action' => $action,
    'submit' => ['title' => ($submit_title ?? LANG_SAVE)],
    'method' => $this->controller->request->isAjax() ? 'ajax' : 'post'
], $errors);

?>
<?php ob_start(); ?>
<script>
function reloadDataGrid(form_data, result){

    icms.datagrid.loadRows();

    icms.forms.submitted = false;

    icms.modal.close();
}
</script>
<?php $this->addBottom(ob_get_clean()); ?>