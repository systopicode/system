<?php

use Systopic\System\Config\Tree;
use Systopic\System\Media\GroupPolicy;
use Systopic\System\Settings\EnvironmentFile;

if ($this->action !== 'saveGroup') return;
$name = (string) http::get('entry');
$values = (array) http::posted();
$mode = $values['templateMode'] ?? null;
if (!is_string($values['label'] ?? null) || !in_array($mode, ['all', 'selected'], true)) {
    message::error('That change was not saved.');
    return;
}

$keys = ['packages', 'cms', 'media', 'groups', $name];
$types = array_values(array_intersect(array_keys(GroupPolicy::TYPES), array_filter((array) ($values['types'] ?? []), 'is_string')));
$knownTemplates = array_keys((array) template::getAll());
$submittedTemplates = array_filter((array) ($values['templates'] ?? []), 'is_string');
$label = trim($values['label']);
if (!\Systopic\System\Auth\Approval::confirmed('media.policy',['group'=>$name,'label'=>$label,'types'=>array_values($types),
    'mode'=>$mode,'templates'=>array_values($submittedTemplates)])) return;
$saved = EnvironmentFile::update(EnvironmentFile::PROJECT, static function (array $data) use ($keys, $label, $types, $mode, $knownTemplates, $submittedTemplates): ?array {
    $group = Tree::get($data, $keys);
    if (!is_array($group)) return null;

    if ($label === '') unset($group['label']);
    else $group['label'] = $label;

    $previousTypes = GroupPolicy::parse((string) ($group['file_extension'] ?? ''));
    if (array_diff($previousTypes, $types) || array_diff($types, $previousTypes)) {
        if ($types === []) unset($group['file_extension']);
        else $group['file_extension'] = implode(',', $types);
    }

    $previousTemplates = array_filter(array_map('trim', explode(';', (string) ($group['templates'] ?? ''))));
    $templates = array_intersect([...$knownTemplates, ...array_diff($previousTemplates, ['__none__'])], $submittedTemplates);
    if ($mode === 'all') unset($group['templates']);
    else $group['templates'] = $templates === [] ? '__none__' : implode(';', array_unique($templates));

    Tree::put($data, $keys, $group === [] ? new stdClass() : $group);
    return $data;
});

if (!$saved) {
    message::error('That change was not saved.');
    return;
}
message::confirm('Media group saved.');
$this->updateView('lightbox');
$this->parent->updateView('main');
