<?php
// TEMPORARY diagnostic - will be deleted.
header('Content-Type: text/plain');
$from='email@greenhavenoutdoor.com';
$r=@mail('connor@greenhavenoutdoor.com','Green Haven mail check '.date('H:i:s'),"Mail check from the new site.\n","From: Green Haven Website <$from>\r\n",'-f'.$from);
echo "mail() returned: ".var_export($r,true)."\n";
echo "last error: ".print_r(error_get_last(),true)."\n";
echo "sendmail_path: ".ini_get('sendmail_path')."\n";
$csv=dirname($_SERVER['DOCUMENT_ROOT']).'/leads/quote-requests.csv';
echo "backup exists: ".(file_exists($csv)?'yes, '.filesize($csv).' bytes':'no')."\n";
echo "disabled: ".ini_get('disable_functions')."\n";
