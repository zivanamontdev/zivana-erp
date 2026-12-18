<?php
/** Copy real column values, excluding computed columns (NOT DEFAULT_GENERATED timestamps). */
function eraporCopyCloneRows(PDO $db,string $source,string $target,string $table): void
{
    foreach([$source,$target,$table] as $id)if(!preg_match('/^[a-zA-Z0-9_]+$/D',$id))throw new RuntimeException('Unsafe clone identifier.');
    $columns=[];foreach($db->query("SHOW COLUMNS FROM `$source`.`$table`")->fetchAll(PDO::FETCH_ASSOC) as $row)if(!preg_match('/(?:VIRTUAL|STORED) GENERATED/i',$row['Extra']))$columns[]='`'.$row['Field'].'`';
    if(!$columns)throw new RuntimeException('No ordinary clone columns.');$sql=implode(',',$columns);
    $db->exec("INSERT INTO `$target`.`$table` ($sql) SELECT $sql FROM `$source`.`$table`");
}
