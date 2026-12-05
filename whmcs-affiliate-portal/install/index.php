<?php
declare(strict_types=1);
if(version_compare(PHP_VERSION,'8.2.0','<')){http_response_code(500);exit('PHP 8.2+ required');}
define('BASE_PATH',dirname(__DIR__));
require BASE_PATH.'/app/bootstrap.php';
require BASE_PATH.'/install/lib.php';
require BASE_PATH.'/install/requirements.php';
