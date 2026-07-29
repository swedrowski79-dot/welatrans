<?php

declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
$db = $config['db'];
$host=(string)($db['host']??'mysql'); $port=(string)($db['port']??'3306');
$database=(string)($db['database']??'afs_extras'); $username=(string)($db['username']??'stage');
$password=(string)($db['password']??'stage'); $charset=(string)($db['charset']??'utf8mb4');
$options=$db['options']??[];

try {
    $pdo=connectWithRetry($host,$port,$username,$password,$charset,$options);
    $quoted='`'.str_replace('`','``',$database).'`';
    $pdo->exec("CREATE DATABASE IF NOT EXISTS {$quoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE {$quoted}");
    importSchema($pdo, (string)file_get_contents(__DIR__.'/../schema.sql'));
    migrateAttributeTranslationTable($pdo);

    ensureColumn($pdo,'category_translations','description','MEDIUMTEXT NULL AFTER `translated_name`');
    ensureColumn($pdo,'attribute_name_translations','attribute_value',"VARCHAR(255) NOT NULL DEFAULT '' AFTER `attribute_name`");
    ensureColumn($pdo,'attribute_name_translations','translated_value','VARCHAR(255) NULL AFTER `translated_name`');
    ensureIndex($pdo,'attribute_name_translations','idx_attribute_translations_name',['attribute_name','attribute_value'],false);
    ensureIndex($pdo,'attribute_name_translations','uniq_afs_extras_attribute_name_translation',['attribute_name','attribute_value','language'],true);

    echo "[db-setup] afs_extras vollständig geprüft.\n";
    exit(0);
} catch(Throwable $e) {
    fwrite(STDERR,"[db-setup] FEHLER: {$e->getMessage()}\n");
    exit(1);
}

function connectWithRetry(string $h,string $p,string $u,string $pw,string $c,array $o): PDO {
    $last=null;
    for($i=1;$i<=60;$i++){
        try{return new PDO("mysql:host={$h};port={$p};charset={$c}",$u,$pw,$o+[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);}
        catch(PDOException $e){$last=$e;echo "[db-setup] Warte auf MySQL ({$i}/60) ...\n";sleep(2);}
    }
    throw new RuntimeException($last?->getMessage()??'MySQL nicht erreichbar');
}
function ensureColumn(PDO $pdo,string $t,string $c,string $d):void{
    $s=$pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');$s->execute([$t,$c]);
    if($s->fetchColumn()){echo "[db-setup] OK Spalte {$t}.{$c}\n";return;}
    safe($pdo,"ALTER TABLE `{$t}` ADD COLUMN `{$c}` {$d}","Spalte {$t}.{$c}");
}
function ensureIndex(PDO $pdo,string $t,string $i,array $cols,bool $unique):void{
    $s=$pdo->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?');$s->execute([$t,$i]);
    if($s->fetchColumn())return;
    $q=implode(', ',array_map(fn($c)=>"`{$c}`",$cols)); $kind=$unique?'UNIQUE KEY':'KEY';
    safe($pdo,"ALTER TABLE `{$t}` ADD {$kind} `{$i}` ({$q})","Index {$i}");
}
function safe(PDO $pdo,string $sql,string $label):void{
    try{$pdo->exec($sql);echo "[db-setup] OK {$label}\n";}
    catch(PDOException $e){$code=(int)($e->errorInfo[1]??0);if(in_array($code,[1050,1060,1061,1091,1826],true)){echo "[db-setup] Hinweis {$label} bereits vorhanden.\n";return;}echo "[db-setup] WARNUNG {$label}: {$e->getMessage()}\n";}
}
function importSchema(PDO $pdo,string $schema):void{
    foreach(splitSql($schema) as $sql){$sql=trim($sql);if($sql==='')continue;safe($pdo,$sql,'Schema-Statement');}
}
function migrateAttributeTranslationTable(PDO $pdo): void {
    $s=$pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $s->execute(['attribute_translations']);
    $columns=array_map(static fn($row)=>$row['COLUMN_NAME']??'', $s->fetchAll(PDO::FETCH_ASSOC));
    if ($columns===[]) {
        return;
    }

    if (in_array('normalized_key', $columns, true)) {
        return;
    }

    if (!in_array('article_id', $columns, true)) {
        return;
    }

    $backup='attribute_translations_legacy_'.date('Ymd');
    $exists=$pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $exists->execute([$backup]);
    if ((int)$exists->fetchColumn() === 0) {
        safe($pdo, "RENAME TABLE `attribute_translations` TO `{$backup}`", "Backup legacy attribute_translations");
    } else {
        safe($pdo, 'DROP TABLE IF EXISTS `attribute_translations`', 'Entferne altes attribute_translations');
    }

    safe($pdo, "CREATE TABLE `attribute_translations` (
        `id` int NOT NULL AUTO_INCREMENT,
        `source_text` varchar(255) NOT NULL,
        `normalized_key` varchar(255) NOT NULL,
        `de` varchar(255) DEFAULT NULL,
        `en` varchar(255) DEFAULT NULL,
        `fr` varchar(255) DEFAULT NULL,
        `nl` varchar(255) DEFAULT NULL,
        `source_directory` varchar(255) DEFAULT NULL,
        `is_active` tinyint(1) NOT NULL DEFAULT '1',
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_attribute_translations_normalized_key` (`normalized_key`),
        KEY `idx_attribute_translations_is_active` (`is_active`),
        KEY `idx_attribute_translations_source_text` (`source_text`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci", 'Erstelle neues attribute_translations');
}
function splitSql(string $sql):array{
    $sql=preg_replace('/\/\*.*?\*\//s','',$sql)??$sql;$sql=preg_replace('/^\s*--.*$/m','',$sql)??$sql;
    $out=[];$buf='';$quote=null;$n=strlen($sql);
    for($i=0;$i<$n;$i++){$ch=$sql[$i];$prev=$i?$sql[$i-1]:'';if(($ch==="'"||$ch==='"'||$ch==='`')&&$prev!=='\\')$quote=$quote===$ch?null:($quote??$ch);if($ch===';'&&$quote===null){$out[]=$buf;$buf='';}else{$buf.=$ch;}}
    if(trim($buf)!=='')$out[]=$buf;return $out;
}
