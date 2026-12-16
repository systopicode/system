<?php

/** @var \Systopic\System\Panels\Root\Admin\Access\Roles\Panel $this */

use Systopic\System\Tables\Roles\Operator as RoleOperator;

switch ($this->action) {
    case 'addRole':
        if (!\Systopic\System\Auth\Approval::confirmed('roles.addRole',[])) break;
        $this->scope->save($role = RoleOperator::create());
        $this->scope->save(RoleOperator::named($role));
        $this->updateView('main');
        break;
}
