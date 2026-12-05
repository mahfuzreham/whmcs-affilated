<?php
declare(strict_types=1);
final class Crypto {
    public static function encrypt(string $plain,string $key): string {
        $raw=self::key($key); $iv=random_bytes(12); $tag='';
        $cipher=openssl_encrypt($plain,'aes-256-gcm',$raw,OPENSSL_RAW_DATA,$iv,$tag);
        if($cipher===false) throw new RuntimeException('Encryption failed');
        return base64_encode($iv.$tag.$cipher);
    }
    public static function decrypt(string $encoded,string $key): string {
        $raw=base64_decode($encoded,true);
        if($raw===false||strlen($raw)<28) throw new RuntimeException('Invalid encrypted value');
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key($key),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
        if($plain===false) throw new RuntimeException('Unable to decrypt stored value');
        return $plain;
    }
    private static function key(string $key): string {
        if(str_starts_with($key,'base64:')) { $d=base64_decode(substr($key,7),true); if($d!==false&&strlen($d)===32)return $d; }
        return hash('sha256',$key,true);
    }
}