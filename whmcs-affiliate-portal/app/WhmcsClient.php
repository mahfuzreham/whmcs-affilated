<?php
declare(strict_types=1);
final class WhmcsException extends RuntimeException { public function __construct(string $m,public readonly string $kind='api',public readonly ?string $ip=null){parent::__construct($m);} }
final class WhmcsClient {
    public function __construct(private string $baseUrl,private string $identifier,private string $secret,private ?string $accessKey=null){}
    public static function normalizeUrl(string $u): ?string { $u=trim($u);if(!preg_match('~^https?://~i',$u))return null;$p=parse_url($u);if(!$p||empty($p['host']))return null;$path=preg_replace('~/(includes/api\.php|admin(/.*)?)$~i','',rtrim((string)($p['path']??''),'/'));return strtolower($p['scheme']).'://'.strtolower($p['host']).($p['port']??'') . ($path?:''); }
    public function call(string $action,array $params=[]): array {
        $base=self::normalizeUrl($this->baseUrl);if(!$base)throw new WhmcsException('Invalid WHMCS URL','url');$host=(string)parse_url($base,PHP_URL_HOST);
        $post=$params+['identifier'=>$this->identifier,'secret'=>$this->secret,'action'=>$action,'responsetype'=>'json'];if($this->accessKey)$post['accesskey']=$this->accessKey;
        $ch=curl_init($base.'/includes/api.php');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS]);$body=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
        if($body===false)throw new WhmcsException('WHMCS network error: '.$err,'network');if($code>=300&&$code<400)throw new WhmcsException('WHMCS redirected request','redirect');$d=json_decode((string)$body,true);if(!is_array($d))throw new WhmcsException('Invalid WHMCS API response','json');if(($d['result']??'')==='error')throw new WhmcsException((string)($d['message']??'WHMCS API error'),'api');return $d;
    }
    public function verify(): array {
        $out=['connected'=>false,'message'=>'','permissions'=>[]];
        try{$this->call('GetClients',['limitnum'=>1]);$out['connected']=true;}catch(Throwable $e){$out['message']=$e->getMessage();return $out;}
        foreach(['GetClients','GetClientsProducts','GetClientsDomains','GetInvoices','GetProducts'] as $a){try{$this->call($a,['limitnum'=>1]);$out['permissions'][]=['action'=>$a,'ok'=>true];}catch(Throwable $e){$out['permissions'][]=['action'=>$a,'ok'=>false,'message'=>$e->getMessage()];}}
        return $out;
    }
}