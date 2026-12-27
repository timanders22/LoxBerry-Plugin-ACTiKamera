<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'ACTi Kamera',
    'bibliothek' => 'html/cam_lib.php',
    'lage' => 'cam_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('cam.json' => '.backup.json'),
    'vorher' => function () { cam_selbstheilung(false); },
);
