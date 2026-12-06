<?php
declare(strict_types=1);
require __DIR__.'/lib.php';
install_page('Cron setup','<p>Add a five-minute cron job:</p><pre>*/5 * * * * php '.install_h(BASE_PATH).'/cron/run.php</pre>');
