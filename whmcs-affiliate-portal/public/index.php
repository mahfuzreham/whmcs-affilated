<?php
if(version_compare(PHP_VERSION,'8.2.0','<')){http_response_code(500);exit('PHP 8.2 or newer is required.');}
define('BASE_PATH',dirname(__DIR__));
require BASE_PATH.'/app/entry.php';
