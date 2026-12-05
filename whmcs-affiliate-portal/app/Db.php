<?php
declare(strict_types=1);
final class Db {
    public static function connect(array $c): PDO {
        $dsn=sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$c['host'],(int)$c['port'],$c['name']);
        $pdo=new PDO($dsn,(string)$c['user'],(string)$c['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>8]);
        $pdo->exec("SET NAMES utf8mb4"); $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        return $pdo;
    }
    public static function validPrefix(string $p): bool { return (bool)preg_match('/^[a-z][a-z0-9]{0,14}_$/',$p); }
    public static function serverVersion(PDO $pdo): array { $v=(string)$pdo->query('SELECT VERSION()')->fetchColumn(); return [stripos($v,'mariadb')!==false?'mariadb':'mysql',$v]; }
    public static function tableExists(PDO $pdo,string $t): bool { $s=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$s->execute([$t]);return (int)$s->fetchColumn()>0; }
    public static function countPrefixedTables(PDO $pdo,string $p): int { $s=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE ?');$s->execute([$p.'%']);return (int)$s->fetchColumn(); }
    public static function hasCompletedInstall(PDO $pdo,string $p): bool { if(!self::tableExists($pdo,$p.'settings'))return false;$s=$pdo->prepare('SELECT setting_value FROM `'.$p.'settings` WHERE setting_key=?');$s->execute(['installed_at']);$v=$s->fetchColumn();return $v!==false&&$v!==null&&$v!==''; }
    public static function upsertSetting(PDO $pdo,string $p,string $k,?string $v,bool $secret=false): void { $s=$pdo->prepare('INSERT INTO `'.$p.'settings` (setting_key,setting_value,is_secret) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),is_secret=VALUES(is_secret)');$s->execute([$k,$v,$secret?1:0]); }
    public static function getSetting(PDO $pdo,string $p,string $k): ?string { $s=$pdo->prepare('SELECT setting_value FROM `'.$p.'settings` WHERE setting_key=?');$s->execute([$k]);$v=$s->fetchColumn();return $v===false||$v===null?null:(string)$v; }
    public static function splitSql(string $sql): array {
        $out=[];$buf='';$q=null;$n=strlen($sql);
        for($i=0;$i<$n;$i++){ $c=$sql[$i];if($q!==null){$buf.=$c;if($c==='\\'&&$q!=='`'&&$i+1<$n)$buf.=$sql[++$i];elseif($c===$q)$q=null;continue;}
            if($c==="'"||$c==='"'||$c==='`'){$q=$c;$buf.=$c;}
            elseif(($c==='-'&&($sql[$i+1]??'')==='-'&&in_array($sql[$i+2]??' ',[' ',"\t","\r","\n"],true))||$c==='#'){while($i<$n&&$sql[$i]!=="\n")$i++;$buf.="\n";}
            elseif($c===';'){if(trim($buf)!=='')$out[]=trim($buf);$buf='';}else $buf.=$c;
        }
        if(trim($buf)!=='')$out[]=trim($buf);return $out;
    }
    public static function explain(Throwable $e): array { $m=$e->getMessage();return ['title'=>'Database error','message'=>'The database reported an error.','hint'=>'Check credentials, schema privileges and storage/logs/installer.log.']; }
}