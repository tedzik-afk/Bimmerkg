<?php
declare(strict_types=1);
function bk_cms_file(): string {return __DIR__.'/data/site.json';}
function bk_cms_load(): array {
  $f=bk_cms_file();if(!is_file($f))return [];
  $s=@file_get_contents($f);$v=is_string($s)?json_decode($s,true):null;
  return is_array($v)?$v:[];
}
function bk_cms_save(array $v): bool {
  $f=bk_cms_file();$temp=@tempnam(dirname($f),'site_');if(!$temp)return false;
  $data=json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
  if(!is_string($data)||file_put_contents($temp,$data,LOCK_EX)===false){@unlink($temp);return false;}
  @chmod($temp,0640);if(!@rename($temp,$f)){@unlink($temp);return false;}return true;
}
function bk_cms_render(string $html,array $cms):string{
  // Artwork is always a real file path; all replacements are escaped in editor and validated
  foreach(($cms['images']??[]) as $filename=>$url){
    if(!preg_match('/^[a-z0-9-]+\\.webp$/',$filename)||!preg_match('~^/media/site/[a-f0-9]{32}\\.(jpg|png|webp)$~',(string)$url))continue;
    $html=str_replace('/assets/'.$filename,$url,$html);
  }
  $css=[];$selectors=[
   'hero-workshop.webp'=>'.hero-photo',
   'hero-reference.webp'=>'.hero-photo',
   'contact-car.webp'=>'.contact-banner,.contact-photo',
   'editorial-detail.webp'=>'.subhero:after',
  ];
  foreach($selectors as $filename=>$selector){$url=$cms['images'][$filename]??null;
    if(is_string($url)&&preg_match('~^/media/site/[a-f0-9]{32}\\.(jpg|png|webp)$~',$url))$css[]=$selector.'{background-image:url("'.$url.'")!important}';
  }
  if(isset($cms['style']['gold'])&&preg_match('/^#[a-fA-F0-9]{6}$/',$cms['style']['gold'])){
    $css[]=':root{--gold:'.$cms['style']['gold'].';--gold2:'.$cms['style']['gold'].'}';
  }
  if($css)$html=str_replace('</head>','<style>'.implode("\n",$css).'</style></head>',$html);
  $phone=preg_replace('/\\D/','',(string)($cms['contact']['phone']??''));
  if(strlen($phone)===9){
    $html=str_replace(['883 133 330','+48883133330','48883133330'],[substr($phone,0,3).' '.substr($phone,3,3).' '.substr($phone,6,3),'+48'.$phone,'48'.$phone],$html);
  }
  $wa=preg_replace('/\\D/','',(string)($cms['contact']['whatsapp']??''));
  if(strlen($wa)===9){$html=preg_replace('~https://wa\\.me/48\\d{9}~','https://wa.me/48'.$wa,$html);}
  $address=trim((string)($cms['contact']['address']??''));
  if($address!=='' && bk_len($address)<160){
    $html=str_replace('Folwarecka 44, 44-240 Żory',htmlspecialchars($address,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),$html);
  }
  return $html;
}
