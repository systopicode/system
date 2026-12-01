<?php

declare(strict_types=1);

namespace Systopic\System\Tables\Medias;

use Systopic\Db\Connection;
use Systopic\Db\Schema\Schema;
use Systopic\Db\Scope;
use Systopic\System\Tables\Acls\Model as Acl;
use Systopic\System\Tables\Junctions\Model as Junction;
use Systopic\System\Tables\MediaCrops\Model as Crop;
use Systopic\System\Tables\TagsInNodes\Model as TagInNode;

/**
 * A medium copied 1:1, placed right after its source in the same group.
 *
 * What the copy takes along:
 *   - the row: label, type, mime, file name, sizes, live area, points of
 *     interest, url, keywords (`CONTENT`) - created and modified are new
 *   - the node: an ACL of its own (an inherited one follows the parent anyway)
 *   - what points at the node: setting values (junctions) and tags
 *   - the crops of the medium
 *   - the files: original (with a video's poster), formats, variants, look
 *
 * The node-bound rows and the crops are copied past the unit of work, like
 * Removal deletes them: nobody holds those rows. The column lists are read
 * from the table, so a new column travels without a change here.
 */
final class Duplicate
{
    /** The columns of the row that make the medium what it is. */
    private const CONTENT = [
        'type', 'mimetype', 'label', 'filename', 'url', 'keywords',
        'width', 'height', 'masterWidth', 'masterHeight',
        'liveareaLeft', 'liveareaTop', 'liveareaWidth', 'liveareaHeight',
        'backgroundType', 'pois',
    ];

    /** The copy, saved - null when the source has no place to be copied into. */
    public static function of(Scope $scope, Model $source, ?int $userId): ?Model
    {
        $sourceNode = $source->node;
        $sourceNodeId = (int) ($sourceNode?->id ?? 0);
        $parentId = (int) ($sourceNode?->relationId('parentNode') ?? 0);
        if ($source->id === null || $sourceNodeId < 1 || $parentId < 1) {
            return null;
        }
        $group = (string) $source->group;

        [$copy, $rows] = Operator::create($scope, $parentId, $group, $userId);
        foreach (self::CONTENT as $property) {
            if ((new \ReflectionProperty(Model::class, $property))->isInitialized($source)) {
                $copy->$property = $source->$property;
            }
        }
        if (!$sourceNode->aclInherit) {
            $aclId = $sourceNode->relationId('acl');
            $copy->node->aclInherit = false;
            $copy->node->acl = $aclId !== null ? Acl::withId($aclId) : null;
        }
        Operator::touch($copy, $userId);
        $rows = [...$rows, ...Operator::placed($scope, $copy, $parentId, $group, null, $sourceNodeId)];

        $uow = $scope->uow();
        foreach ($rows as $row) {
            $uow->persist($row);
        }
        $connection = $scope->connection;
        $tables = [
            Schema::tableNameOf(Junction::class) => 'junction_node_id',
            Schema::tableNameOf(TagInNode::class) => 'tin_node_id',
        ];
        $crops = Schema::tableNameOf(Crop::class);
        $connection->transactional(static function () use ($uow, $connection, $tables, $crops, $copy, $source, $sourceNodeId): void {
            $uow->commit();
            $copyNodeId = (int) $copy->node->id;
            foreach ($tables as $table => $column) {
                self::copyRows($connection, $table, $column, $sourceNodeId, $copyNodeId);
            }
            self::copyRows($connection, $crops, 'media_crop_media_id', (int) $source->id, (int) $copy->id);
        });
        $scope->results->invalidate([...array_keys($tables), $crops]);

        self::copyFiles((int) $source->id, (int) $copy->id);
        return $copy;
    }

    /** Every row of $table with $column = $from once more, with $column = $to - auto ids left to the table. */
    private static function copyRows(Connection $connection, string $table, string $column, int $from, int $to): void
    {
        $columns = [];
        foreach ($connection->all("SHOW COLUMNS FROM `$table`") as $info) {
            if ($info['Field'] !== $column && !str_contains(strtolower((string) $info['Extra']), 'auto_increment')) {
                $columns[] = '`' . $info['Field'] . '`';
            }
        }
        $list = implode(', ', $columns);
        $connection->run(
            "INSERT INTO `$table` (`$column`" . ($list !== '' ? ", $list" : '') . ") SELECT ?" . ($list !== '' ? ", $list" : '') . " FROM `$table` WHERE `$column` = ?",
            [$to, $from],
        );
    }

    /**
     * The files of the source under the copy's id. The names stay: the
     * copy has the same file name, so every format and variant fits.
     */
    private static function copyFiles(int $from, int $to): void
    {
        $var = Files::varDir();
        $fromPath = str_replace('/', DIRECTORY_SEPARATOR, Files::idPath($from));
        $toPath = str_replace('/', DIRECTORY_SEPARATOR, Files::idPath($to));
        $pairs = [
            [$var . 'original' . DIRECTORY_SEPARATOR . $fromPath, $var . 'original' . DIRECTORY_SEPARATOR . $toPath],
            [Files::variantDir($from), Files::variantDir($to)],
            [$var . 'adjust' . DIRECTORY_SEPARATOR . $fromPath, $var . 'adjust' . DIRECTORY_SEPARATOR . $toPath],
        ];
        // the named formats of the old layout: var/formats/<format>/<id path>
        foreach (glob($var . 'formats' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $formatDir) {
            $pairs[] = [$formatDir . DIRECTORY_SEPARATOR . $fromPath, $formatDir . DIRECTORY_SEPARATOR . $toPath];
        }
        foreach ($pairs as [$source, $target]) {
            self::copyDir($source, $target);
        }
    }

    private static function copyDir(string $source, string $target): void
    {
        if (!is_dir($source)) {
            return;
        }
        foreach (scandir($source) ?: [] as $name) {
            if ($name === '.' || $name === '..' || str_ends_with($name, '.tmp')) {
                continue;
            }
            $from = rtrim($source, '\\/') . DIRECTORY_SEPARATOR . $name;
            $to = rtrim($target, '\\/') . DIRECTORY_SEPARATOR . $name;
            if (is_dir($from)) {
                // an id path nests: 000/42/ holds no other medium, but 000/ does
                continue;
            }
            if (!is_dir($target)) {
                @mkdir($target, 0775, true);
            }
            if (@copy($from, $to)) {
                @chmod($to, 0664);
            }
        }
    }
}
