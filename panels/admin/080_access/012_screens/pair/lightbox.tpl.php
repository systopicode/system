<?php
$fixedUser = $this->screen;
if (!$fixedUser) return;
$fixedMode = $this->scanning ? 'scan' : 'create';
$fixedClose = $this->pair()->parent->href;
$fixedRefresh = $this->pair()->parent->href . 'refreshDevices';
include dirname(__DIR__, 3) . '/user/fixedDialogs.tpl.php';
