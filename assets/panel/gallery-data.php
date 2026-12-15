<?php
declare(strict_types=1);
function bk_gallery_file(): string { return __DIR__.'/data/projects.php'; }
function bk_gallery_all(): array {
    if (!is_file(bk_gallery_file())) return [];
    $items = require bk_gallery_file();
    if (!is_array($items)) return [];
    return array_values(array_filter($items,'is_array'));
}
function bk_gallery_find(string $id): ?array {
    foreach (bk_gallery_all() as $item) if (($item['id']??'') === $id) return $item;
    return null;
}
function bk_gallery_save(array $items): bool {
    $dir=__DIR__.'/data';
    if(!is_dir($dir) || !is_writable($dir)) return false;
    $tmp=tempnam($dir, 'bk_');
    if($tmp===false) return false;
    $bytes=file_put_contents($tmp, "<?php\nreturn ".var_export(array_values($items),true).";\n",LOCK_EX);
    if($bytes===false){ @unlink($tmp); return false; }
    @chmod($tmp,0640);
    if(!rename($tmp,bk_gallery_file())){ @unlink($tmp); return false; }
    return true;
}
function bk_e(string $value): string {return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function bk_project_url(array $item, bool $en=false): string {
   return ($en?'/en':'').'/realizacje/'.rawurlencode((string)$item['id']);
}

function bk_len(string $s): int { return function_exists('mb_strlen')?mb_strlen($s,'UTF-8'):strlen($s); }
function bk_excerpt(string $s, int $length): string { return function_exists('mb_substr')?mb_substr($s,0,$length,'UTF-8'):substr($s,0,$length); }
