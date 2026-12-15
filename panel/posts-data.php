<?php
declare(strict_types=1);
function bk_posts_file(): string {return __DIR__.'/data/articles.php';}
function bk_posts_all(): array {
    if(!is_file(bk_posts_file()))return [];
    $rows=require bk_posts_file();return is_array($rows)?array_values(array_filter($rows,'is_array')):[];
}
function bk_post_find(string $slug): ?array {foreach(bk_posts_all() as $row){if(($row['slug']??'')===$slug)return $row;}return null;}
function bk_posts_save(array $rows): bool {
    $dir=__DIR__.'/data';if(!is_dir($dir)||!is_writable($dir))return false;
    $temp=tempnam($dir,'post_');if($temp===false)return false;
    $bytes=file_put_contents($temp,"<?php\nreturn ".var_export(array_values($rows),true).";\n",LOCK_EX);
    if($bytes===false){@unlink($temp);return false;}@chmod($temp,0640);
    if(!@rename($temp,bk_posts_file())){@unlink($temp);return false;}return true;
}
function bk_article_url(array $row,bool $en=false):string{return ($en?'/en':'').'/poradniki/'.rawurlencode((string)$row['slug']);}
function bk_article_excerpt(string $str,int $max=155):string{
    $str=preg_replace('/\s+/u',' ',trim($str));
    return function_exists('mb_substr')?mb_substr($str,0,$max,'UTF-8'):substr($str,0,$max);
}
