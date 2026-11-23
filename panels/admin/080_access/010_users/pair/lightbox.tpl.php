<?php
/** @var \Systopic\System\Panels\Root\Admin\Access\Users\Pair\Panel $this  pair/, or a way below it */
$fixedUser = $this->user;
if (!$fixedUser) return;
$fixedMode = $this->way;
$list = $this->pair()->parent;
$fixedClose = $list->href;
$fixedRefresh = $list->href . 'refreshDevices';
include dirname(__DIR__, 3) . '/user/fixedDialogs.tpl.php';
