<?php
declare(strict_types=1);
require __DIR__.'/panel/gallery-data.php';require __DIR__.'/panel/posts-data.php';
$bkLocalCities=require __DIR__.'/panel/local-seo.php';
header('Content-Type: application/xml; charset=utf-8');header('Cache-Control: public, max-age=300');
$urls=[];
$pages=['/','/serwis','/realizacje','/poradniki','/o-nas','/kontakt'];
foreach(['remonty-silnikow','diagnostyka','elektronika-kodowanie','skrzynie-biegow','zawieszenie','m-power','rozrzady'] as $s)$pages[]='/serwis/'.$s;
foreach($pages as $s)$urls[]=[$s,null];
$urls[]=['/dekoder-vin',null];
$urls[]=['/serwis-bmw-slask',null];
$urls[]=['/polityka-prywatnosci',null];
foreach(array_keys($bkLocalCities) as $city)$urls[]=['/serwis-bmw/'.$city,null];
foreach(bk_gallery_all() as $x)if(preg_match('/^[a-f0-9]{16}$/D',(string)($x['id']??'')))$urls[]=['/realizacje/'.$x['id'],$x['created']??null];
foreach(bk_posts_all() as $x)if(preg_match('/^[a-z0-9-]{3,90}$/D',(string)($x['slug']??'')))$urls[]=['/poradniki/'.$x['slug'],$x['modified']??($x['created']??null)];
$esc=static fn($s)=>htmlspecialchars((string)$s,ENT_XML1|ENT_QUOTES,'UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
// Usuwamy powtórzenia bez zmieniania kolejności — każda kanoniczna ścieżka tylko raz.
$seen=[];
$urls=array_values(array_filter($urls,static function($entry) use (&$seen){
  if(isset($seen[$entry[0]]))return false;
  $seen[$entry[0]]=true;return true;
}));
foreach($urls as [$path,$date])foreach(['pl','en'] as $lang){
 $hasEn=true;
 if(str_starts_with($path,'/poradniki/')){foreach(bk_posts_all() as $a){if('/poradniki/'.($a['slug']??'')===$path){$hasEn=trim((string)($a['title_en']??''))!==''&&trim((string)($a['content_en']??''))!=='';break;}}}
 if(str_starts_with($path,'/realizacje/')){foreach(bk_gallery_all() as $g){if('/realizacje/'.($g['id']??'')===$path){$hasEn=trim((string)($g['title_en']??''))!==''&&trim((string)($g['description_en']??''))!=='';break;}}}
 if(str_starts_with($path,'/serwis-bmw/')||in_array($path,['/serwis-bmw-slask','/dekoder-vin','/polityka-prywatnosci'],true))$hasEn=false;
 if($lang==='en'&&!$hasEn)continue;
 $pl='https://bimmerkingz.pl'.$path; $en='https://bimmerkingz.pl/en'.($path==='/'?'/':$path);$loc=$lang==='pl'?$pl:$en;
 echo '<url><loc>'.$esc($loc).'</loc>';
 if($date&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',(string)$date))echo '<lastmod>'.$esc($date).'</lastmod>';
 echo '<xhtml:link rel="alternate" hreflang="pl" href="'.$esc($pl).'"/>';if($hasEn)echo '<xhtml:link rel="alternate" hreflang="en" href="'.$esc($en).'"/>';echo '<xhtml:link rel="alternate" hreflang="x-default" href="'.$esc($pl).'"/>';echo '</url>'."\n";
}
echo '</urlset>';
