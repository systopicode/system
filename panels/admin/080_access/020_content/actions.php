<?php

/** @var \Systopic\System\Panels\Root\Admin\Access\Content\Panel $this */

use Systopic\System\Tables\Groups\Operator as GroupOperator;
use Systopic\System\Tables\Roles\Operator as RoleOperator;
use Systopic\System\Tables\RolesOnGroups\Operator as PermissionOperator;

switch ($this->action) {
	case 'addGroup':
		if (!\Systopic\System\Auth\Approval::confirmed('groups.addGroup',[])) break;
		$this->scope->save($group = GroupOperator::create());
		$this->scope->save(GroupOperator::named($group));
		$this->updateView('main');
		break;

	case 'addRole':
		if (!\Systopic\System\Auth\Approval::confirmed('roles.addRole',[])) break;
		$this->scope->save($role = RoleOperator::create());
		$this->scope->save(RoleOperator::named($role));
		$this->updateView('main');
		break;

	case 'addReadRoleToGroup':
	case 'addWriteRoleToGroup':
	case 'removeReadRoleFromGroup':
	case 'removeWriteRoleFromGroup':
		if ($this->group && $this->role) {
            if (!\Systopic\System\Auth\Approval::confirmed('groups.'.$this->action,
                ['group'=>(int)$this->group->id,'role'=>(int)$this->role->id])) break;
			$right = str_contains($this->action, 'Read') ? 'read' : 'write';
			$this->scope->write(...PermissionOperator::permit($this->admin->permission($this->group, $this->role), $this->group, $this->role, $right, str_starts_with($this->action, 'add')));
		}
		$this->updateView('main');
		break;
}
