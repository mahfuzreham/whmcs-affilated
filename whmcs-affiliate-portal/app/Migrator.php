<?php
declare(strict_types=1);
final class MigrationException extends RuntimeException { public function __construct(string $m,public readonly string $migration,?Throwable $p=null){parent::__construct($m,0,$p);} }
final class Migrator {
    public function __construct(private PDO $pdo,private string $prefix,private string $directory) {
        if(!Db::validPrefix($prefix))throw new InvalidArgumentException('Invalid table prefix');
    }
    private function files(): array { $f=glob($this->directory.'/*.sql')?:[];sort($f,SORT_STRING);return $f; }
    private function ensureTable(): void { $this->pdo->exec('CREATE TABLE IF NOT EXISTS `'.$this->prefix.'schema_migrations` (migration VARCHAR(190) NOT NULL,checksum CHAR(64) NOT NULL,applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(migration)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'); }
    public function run(): array {
        $this->ensureTable();$done=$this->pdo->query('SELECT migration,checksum FROM `'.$this->prefix.'schema_migrations`')->fetchAll(PDO::FETCH_KEY_PAIR);$applied=[];$skipped=[];
        foreach($this->files() as $file){$name=basename($file);$raw=(string)file_get_contents($file);$sum=hash('sha256',$raw);
            if(isset($done[$name])){if(!hash_equals((string)$done[$name],$sum))throw new MigrationException("Migration {$name} checksum mismatch",$name);$skipped[]=$name;continue;}
            foreach(Db::splitSql(str_replace('{{prefix}}',$this->prefix,$raw)) as $i=>$sql){try{$this->pdo->exec($sql);}catch(Throwable $e){throw new MigrationException("Migration {$name} failed at statement ".($i+1),$name,$e);}}
            $s=$this->pdo->prepare('INSERT INTO `'.$this->prefix.'schema_migrations` (migration,checksum) VALUES (?,?)');$s->execute([$name,$sum]);$applied[]=$name;
        } return ['applied'=>$applied,'skipped'=>$skipped];
    }
}