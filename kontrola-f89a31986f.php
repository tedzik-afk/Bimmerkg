<?php
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
echo "BIMMERKINGZ / Test OVH\n";
echo "PHP: ".PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION."\n";
echo "PHP 8+: ".(PHP_VERSION_ID>=80000?'TAK':'NIE')."\n";
echo "JSON: ".(extension_loaded('json')?'TAK':'NIE')."\n";
echo "mbstring: ".(extension_loaded('mbstring')?'TAK':'NIE (zastepstwo w kodzie)')."\n";
echo "Panel data: ".(is_dir(__DIR__.'/panel/data')?(is_writable(__DIR__.'/panel/data')?'ZAPIS OK':'BRAK ZAPISU'):'BRAK KATALOGU')."\n";
echo "Media: ".(is_dir(__DIR__.'/media/site')?(is_writable(__DIR__.'/media/site')?'ZAPIS OK':'BRAK ZAPISU'):'BRAK KATALOGU')."\n";
echo "index.php: ".(is_file(__DIR__.'/index.php')?'JEST':'BRAK')."\n";
