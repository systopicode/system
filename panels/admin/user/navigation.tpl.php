<div class="cmsChoices accountSectionLinks">
<?php foreach ($sections as $key => [$label, $description, $icon, $href]) { ?>
    <a data-account-selected="<?= $key === $area ? '1' : '0' ?>" class="cmsChoice ajax<?= $key === $area ? ' selected' : '' ?>" href="<?= $e($href) ?>"<?= $key === $area ? ' aria-current="page"' : '' ?>>
        <i class="cmsIcon cmsIcon-<?= $e($icon) ?>" aria-hidden="true"></i>
        <span><b><?= $e($label) ?></b><small><?= $e($description) ?></small></span>
        <span class="button transparent icononly summaryToggle" aria-hidden="true"><i class="cmsIcon cmsIcon-chevron-right"></i></span>
    </a>
<?php } ?>
</div>
