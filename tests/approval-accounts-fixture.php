<?php
declare(strict_types=1);

use Systopic\System\Queries\UserAdmin\UserAdmin;
use Systopic\System\Tables\Users\Model as User;
use Systopic\System\Tables\Roles\Model as Role;
use Systopic\System\Tables\Groups\Model as Group;
use Systopic\System\Tables\RolesOnGroups\Model as Grant;

if (PHP_SAPI!=='cli') exit;
function approvalDirectory(): UserAdmin
{
    $users=[];
    foreach ([5=>'Manager',6=>'Screen',7=>'Anna Keller',8=>'Ben <Brandt>',9=>'Blocked',10=>'Inactive',11=>'Editor',12=>'No email'] as $id=>$name) {
        $u = new User();
        $u->id=$id;
        $u->name='person'.$id;
        $u->fullname=$name;
        $u->type=$id===6?User::SCREEN:User::PERSON;
        $u->isActive=$id!==10;
        $u->isBlocked=$id===9;
        $u->email=match($id){7=>'editor@example.invalid',12=>'',default=>$u->name.'@example.invalid'};
        $users[$id]=$u;
        $assignments[$id]=[$id===11?3:2=>new \Systopic\System\Tables\UsersAtRoles\Model()];
    }
    $role=new Role(); $role->id=2; $role->key='cmsAdmin';
    $other=new Role(); $other->id=3; $other->key='cmsEditor';
    $group=new Group(); $group->id=4;
    $grant=new Grant(); $grant->write=true;
    $type=new ReflectionClass(UserAdmin::class);
    $admin=$type->newInstanceWithoutConstructor();
    $type->getConstructor()->invoke($admin,$users,[2=>$role,3=>$other],[4=>$group],$assignments,[4=>[3=>$grant]]);
    return $admin;
}
