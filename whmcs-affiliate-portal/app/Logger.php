<?php
declare(strict_types=1);
final class Logger {
    private static array $secrets=[];
    public static function addSecret(string $v): void { if($v!=='')self::$secrets[]=$v; }
    public static function log(string $channel,string $level,string $message): void { self::write($channel,$level,$message); }
    public static function write(string $channel,string $level,string $message): void {
        foreach(self::$secrets as $s)$message=str_replace($s,'[REDACTED]',$message);
        $dir=BASE_PATH.'/storage/logs'; if(!is_dir($dir))@mkdir($dir,0750,true);
        @file_put_contents($dir.'/'.preg_replace('/[^a-z0-9_-]/i','',$channel).'.log','['.date('c')."] {$level} {$message}\n",FILE_APPEND|LOCK_EX);
    }
}