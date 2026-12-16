<?php
declare(strict_types=1);

namespace Systopic\System\Auth;

/** Authorise a whole multi-request backup job once, scoped to this login and selection. */
final class BackupApproval
{
    private static function selection(string $mode, object $state): array
    {
        $names = $mode==='restore' ? ['restoreDatabase','restoreMedia','restorePageSettings'] :
            ['backupFiles','backupPageSettings'];
        return array_intersect_key((array)$state,array_flip($names));
    }

    public static function begin(string $mode, object $state, array $source=[]): bool
    {
        if (!Approval::required()) return true;
        unset($_SESSION['fluxoBackupJob']);
        $target = $source + self::selection($mode,$state);
        if (!Approval::confirmed('backup.'.$mode,$target)) return false;
        $_SESSION['fluxoBackupJob'] = [Session::id(),$mode,$target,time()+1800];
        return true;
    }

    public static function step(string $mode,object $state,string $action): bool
    {
        if (!Approval::required()) return true;
        $job = $_SESSION['fluxoBackupJob'] ?? null;
        $source = $mode==='restore' ? ['file'=>$state->spanbasename??null,'folder'=>$state->varFolder??null] : [];
        $expected = $state->taskList[$state->taskListNextIndex??-1]['action'] ?? null;
        if (!$job || $job[0]!==Session::id() || $job[1]!==$mode ||
            $job[2]!==($source + self::selection($mode,$state)) || time()>=$job[3] ||
            $expected!==$action || !Approval::link()) {
            unset($_SESSION['fluxoBackupJob']);
            \message::error('Start the backup or restore again and confirm it in Approvals.');
            return false;
        }
        if (str_starts_with($action,'finish')) unset($_SESSION['fluxoBackupJob']);
        return true;
    }
}
