<?php

use Systopic\System\Media\GroupPolicy;
use Systopic\System\Settings\EnvironmentFile;

$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES);
$name = (string) http::get('entry');
$group = EnvironmentFile::effective('cms')['media']['groups'][$name] ?? null;
$back = $this->parent->href . '?package=cms';
$types = GroupPolicy::parse((string) ($group['file_extension'] ?? ''));
$templates = array_filter(array_map('trim', explode(';', (string) ($group['templates'] ?? ''))));
$templateChoices = [];
foreach ((array) template::getAll() as $key => $template) {
    $templateChoices[$key] = [trim(str_replace(['_', '-'], ' ', (string) ($template->name ?? $key))), ''];
}
foreach (array_diff($templates, ['__none__']) as $key) {
    $templateChoices[$key] ??= [$key, ''];
}
$choices = static function (string $field, array $choices, array $picked) use ($e): void { ?>
    <div class="mediaTypeChoices">
        <?php foreach ($choices as $key => [$label, $hint]) { $id = 'media-group-' . $field . '-' . md5((string) $key); ?>
        <div class="mediaTypeChoice">
            <input class="custom" id="<?= $id ?>" type="checkbox" name="<?= $field ?>[]" data-feedback="none" value="<?= $e($key) ?>" <?= in_array($key, $picked, true) ? 'checked' : '' ?>>
            <label for="<?= $id ?>" aria-hidden="true"></label><label class="mediaChoiceText" for="<?= $id ?>"><?= $e($label) ?><?php if ($hint !== '') { ?><small><?= $e($hint) ?></small><?php } ?></label>
        </div>
        <?php } ?>
    </div>
<?php };
?>
<div class="cmslightbox cms" data-size="1">
<section>
    <header>
        <h1><?= is_array($group) ? 'Edit media group · ' . $e($name) : 'Media group not found' ?></h1>
        <ul class="barmenu"><li><a class="ajax" href="<?= $e($back) ?>" aria-label="Close"><i class="cmsIcon cmsIcon-xmark-large"></i></a></li></ul>
    </header>
    <main>
        <?php if (is_array($group)) { ?>
        <form id="mediaGroupForm" class="ajax" method="put" data-feedback="parameters" action="<?= $e($this->href . 'saveGroup?package=cms&entry=' . rawurlencode($name)) ?>">
            <section class="widget is-list">
                <header><h2>Media group</h2></header>
                <main><div class="fieldGrid is-stack">
                    <label class="field"><span>Label</span><input name="label" value="<?= $e($group['label'] ?? '') ?>" placeholder="<?= $e($name) ?>" autocomplete="off"></label>
                    <label class="field"><span>Key</span><input value="<?= $e($name) ?>" readonly><small>The key your templates use. It stays the same if you change the label.</small></label>
                </div></main>
            </section>
            <section class="widget is-list mediaTypes">
                <header><h2>File types</h2></header>
                <main>
                    <p class="tagsHint">No selection allows all supported types. Changes apply to uploads, replacements and moves.</p>
                    <?php $choices('types', GroupPolicy::TYPES, $types); ?>
                </main>
            </section>
            <section class="widget is-list mediaTypes">
                <header><h2>Template visibility</h2></header>
                <main>
                    <div class="choiceCards mediaTemplateMode" role="group" aria-label="Available in" data-feedback="none">
                        <label><input type="radio" name="templateMode" value="all" <?= !$templates ? 'checked' : '' ?>><span><b>All templates</b><small>Offer this group in every template.</small></span></label>
                        <label><input type="radio" name="templateMode" value="selected" <?= $templates ? 'checked' : '' ?>><span><b>Selected templates</b><small>Choose the templates below.</small></span></label>
                    </div>
                    <?php $choices('templates', $templateChoices, $templates); ?>
                </main>
            </section>
        </form>
        <?php } ?>
    </main>
    <?php if (is_array($group)) { ?>
    <footer><button type="submit" form="mediaGroupForm" class="button submit"><i class="cmsIcon cmsIcon-check"></i><span>Save changes</span></button></footer>
    <?php } ?>
</section>
</div>
