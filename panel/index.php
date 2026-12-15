<?php
declare(strict_types=1);
require __DIR__.'/config.php';
require __DIR__.'/gallery-data.php';
require __DIR__.'/posts-data.php';
require __DIR__.'/cms-lib.php';
$cms=bk_cms_load();
$seoDefaults=json_decode((string)file_get_contents(__DIR__.'/seo-defaults.json'),true) ?: [];
$secure=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
if(PHP_VERSION_ID<80000){http_response_code(500);exit('Wymagany PHP 8.0 lub nowszy.');}
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_name('BKV3ADMIN');
session_set_cookie_params(['lifetime'=>0,'path'=>'/panel/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
session_start();
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
$authFile=__DIR__.'/data/owner.php';
$owner=is_file($authFile)?(require $authFile):null;
$installed=is_array($owner)&&isset($owner['hash']);
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
$csrf=(string)$_SESSION['csrf'];
$logged=$installed&&($_SESSION['admin']??false)===true;
$error='';$success='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    if(!hash_equals($csrf,(string)($_POST['csrf']??''))){http_response_code(403);exit('Błąd zabezpieczenia formularza. Odśwież stronę.');}
    $action=(string)($_POST['action']??'');
    if($action==='setup'&&!$installed){
        $pw=(string)($_POST['password']??'');
        if(!hash_equals(BK_SETUP_CODE,(string)($_POST['setupcode']??'')))$error='Nieprawidłowy kod instalacyjny.';
        elseif(strlen($pw)<12)$error='Hasło musi mieć co najmniej 12 znaków.';
        elseif(!hash_equals($pw,(string)($_POST['password2']??'')))$error='Hasła nie są takie same.';
        elseif(!is_writable(__DIR__.'/data'))$error='Folder panel/data nie ma uprawnień do zapisu.';
        else {
            $content="<?php\nreturn ".var_export(['hash'=>password_hash($pw,PASSWORD_DEFAULT)],true).";\n";
            $created=@fopen($authFile,'x');
            if(!$created)$error='Nie można utworzyć konta lub konto już istnieje.';
            else{fwrite($created,$content);fclose($created);@chmod($authFile,0640);session_regenerate_id(true);$_SESSION['admin']=true;header('Location: /panel/?setup=ok',true,303);exit;}
        }
    }elseif($action==='login'&&$installed){
        $until=(int)($_SESSION['until']??0);
        if(time()<$until)$error='Zbyt wiele prób. Spróbuj ponownie za kilka minut.';
        elseif(password_verify((string)($_POST['password']??''),(string)$owner['hash'])){
            session_regenerate_id(true);$_SESSION['admin']=true;$_SESSION['tries']=0;unset($_SESSION['until']);
            header('Location: /panel/',true,303);exit;
        }else{$_SESSION['tries']=(int)($_SESSION['tries']??0)+1;if($_SESSION['tries']>=5){$_SESSION['until']=time()+300;$_SESSION['tries']=0;}$error='Nieprawidłowe hasło.';}
    }elseif($action==='logout'&&$logged){
        $_SESSION=[];session_regenerate_id(true);header('Location: /panel/',true,303);exit;
    }elseif($logged&&$action==='cms_save'){
      $section=(string)($_POST['section']??'');
      if($section==='texts'){
        $defaults=json_decode((string)file_get_contents(__DIR__.'/text-defaults.json'),true);
        $allow=array_column($defaults,'id');$new=[];
        foreach($allow as $key){
          $pl=trim(strip_tags((string)($_POST['pl'][$key]??'')));$en=trim(strip_tags((string)($_POST['en'][$key]??'')));
          if(bk_len($pl)>1200||bk_len($en)>1200){$error='Zbyt długi tekst.';break;}
          // Blank means: use original website text
          if($pl!==''||$en!=='')$new[$key]=array_filter(['pl'=>$pl,'en'=>$en],static fn($v)=>$v!=='');
        }
        if(!$error){$cms['texts']=$new;if(!bk_cms_save($cms))$error='Nie udało się zapisać tekstów.';else $success='Teksty zostały zapisane.';}
      }elseif($section==='services'){
        $slugs=['remonty-silnikow','diagnostyka','elektronika-kodowanie','skrzynie-biegow','zawieszenie','m-power','rozrzady'];$new=[];
        foreach($slugs as $slug)foreach([0,1,2,3] as $i){$key='svc:'.$slug.':'.$i;$v=trim(strip_tags((string)($_POST['service'][$key]??'')));
          if(bk_len($v)>450){$error='Opis usługi jest zbyt długi.';break 2;}if($v!=='')$new[$key]=$v;
        }
        if(!$error){$cms['services']=$new;if(!bk_cms_save($cms))$error='Nie udało się zapisać usług.';else $success='Opisy usług zostały zapisane.';}
      }elseif($section==='contact'){
        $phone=preg_replace('/\\D/','',(string)($_POST['phone']??''));$wa=preg_replace('/\\D/','',(string)($_POST['whatsapp']??''));$address=trim(strip_tags((string)($_POST['address']??'')));$fb=trim((string)($_POST['facebook']??''));
        if(strlen($phone)!==9||strlen($wa)!==9||bk_len($address)>155||!preg_match('~^https://(?:www\.)?facebook\.com/[A-Za-z0-9._/-]+/?$~D',$fb))$error='Sprawdź telefon, WhatsApp, adres i link Facebook.';
        else{$cms['contact']=['phone'=>$phone,'whatsapp'=>$wa,'address'=>$address,'facebook'=>$fb];if(!bk_cms_save($cms))$error='Nie udało się zapisać kontaktu.';else $success='Dane kontaktowe zostały zapisane.';}
      }elseif($section==='seo'){
        $allow=['home','serwis','realizacje','o-nas','kontakt'];foreach(['remonty-silnikow','diagnostyka','elektronika-kodowanie','skrzynie-biegow','zawieszenie','m-power','rozrzady'] as $slug)$allow[]='serwis-'.$slug;
        $new=[];
        foreach($allow as $page)foreach(['pl','en'] as $lang){
          $title=trim(strip_tags((string)($_POST['seo'][$page][$lang]['title']??'')));$desc=trim(strip_tags((string)($_POST['seo'][$page][$lang]['description']??'')));
          if(bk_len($title)>110||bk_len($desc)>350){$error='Zbyt długi tytuł lub opis SEO.';break 2;}
          if($title!==''||$desc!=='')$new[$page][$lang]=array_filter(['title'=>$title,'description'=>$desc],static fn($v)=>$v!=='');
        }
        if(!$error){$cms['seo']=$new;if(!bk_cms_save($cms))$error='Nie udało się zapisać SEO.';else $success='SEO zostało zapisane.';}
      }elseif($section==='style'){
        $color=(string)($_POST['gold']??'');if(!preg_match('/^#[0-9a-fA-F]{6}$/',$color))$error='Podaj kolor HEX, np. #d4af70';
        else{$cms['style']['gold']=$color;if(!bk_cms_save($cms))$error='Błąd zapisu.';else $success='Kolor zapisany.';}
      }
    }elseif($logged&&$action==='cms_image'){
      $allowed=['hero-reference.webp','contact-car.webp','editorial-cars.webp','editorial-detail.webp','moje-bmw-concept.webp','gallery-concept-cars.webp','gallery-concept-workshop.webp', 'service-1.webp','service-2.webp','service-3.webp','service-4.webp','service-5.webp','service-6.webp'];
      $name=(string)($_POST['asset']??'');$f=$_FILES['photo']??[];
      if(!in_array($name,$allowed,true))$error='Nieznana sekcja zdjęcia.';
      elseif(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($f['tmp_name']??'')))$error='Wybierz plik zdjęcia.';
      elseif(($f['size']??0)>8*1024*1024||($f['size']??0)<100)$error='Maks. 8 MB.';
      else{
        $type=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$type]??null;$dimensions=@getimagesize($f['tmp_name']);
        if(!$ext||!$dimensions||$dimensions[0]>10000||$dimensions[1]>10000||$dimensions[0]*$dimensions[1]>32000000)$error='Wybierz poprawny JPG, PNG lub WebP.';
        else{$filename=bin2hex(random_bytes(16)).'.'.$ext;$target=__DIR__.'/../media/site/'.$filename;
          if(!move_uploaded_file($f['tmp_name'],$target))$error='Nie udało się wgrać pliku.';
          else{$old=$cms['images'][$name]??null;$cms['images'][$name]='/media/site/'.$filename;
            if(!bk_cms_save($cms)){$error='Nie udało się zapisać zdjęcia.';@unlink($target);}else{$success='Zdjęcie zostało zmienione.';if(is_string($old)&&preg_match('~^/media/site/([a-f0-9]{32}\\.(jpg|png|webp))$~',$old,$m))@unlink(__DIR__.'/../media/site/'.$m[1]);}
          }
        }
      }
    }elseif($logged&&$action==='cms_reset_image'){
      $asset=(string)($_POST['asset']??'');$old=$cms['images'][$asset]??null;
      if($old&&preg_match('/^[a-z0-9-]+\\.webp$/',$asset)){unset($cms['images'][$asset]);if(bk_cms_save($cms)){$success='Przywrócono zdjęcie domyślne.';if(preg_match('~^/media/site/([a-f0-9]{32}\\.(jpg|png|webp))$~',$old,$m))@unlink(__DIR__.'/../media/site/'.$m[1]);}else $error='Błąd zapisu.';}
    }elseif($logged&&$action==='article_save'){
        $oldSlug=trim((string)($_POST['old_slug']??''));
        $rows=bk_posts_all();$old=$oldSlug!==''?bk_post_find($oldSlug):null;
        if($oldSlug!==''&&!$old)$error='Nie znaleziono artykułu.';
        $title=trim(strip_tags((string)($_POST['title']??'')));
        $titleEn=trim(strip_tags((string)($_POST['title_en']??'')));
        $excerpt=trim(strip_tags((string)($_POST['excerpt']??'')));
        $excerptEn=trim(strip_tags((string)($_POST['excerpt_en']??'')));
        $content=trim(strip_tags((string)($_POST['content']??'')));
        $contentEn=trim(strip_tags((string)($_POST['content_en']??'')));
        $seoDesc=trim(strip_tags((string)($_POST['seo_description']??'')));
        $seoDescEn=trim(strip_tags((string)($_POST['seo_description_en']??'')));
        $slug=trim((string)($_POST['slug']??''));
        if(!$old && $slug==='')$slug='poradnik-'.bin2hex(random_bytes(5));
        if($old)$slug=$oldSlug; // stable permalink after publishing
        if(!$error && (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug)||strlen($slug)>90))$error='Adres URL: tylko małe litery a-z, cyfry i myślniki.';
        if(!$error && (bk_len($title)<5||bk_len($title)>150||bk_len($content)<50||bk_len($content)>30000||bk_len($contentEn)>30000||bk_len($titleEn)>150||bk_len($excerpt)>500||bk_len($excerptEn)>500||bk_len($seoDesc)>300||bk_len($seoDescEn)>300))$error='Sprawdź długości pól (treść: 50–30000 znaków, tytuł do 150).';
        if(!$error&&!$old&&bk_post_find($slug))$error='Taki adres artykułu już istnieje.';
        $filename=$old['image']??'';$newFile='';
        $up=$_FILES['article_image']??[];
        if(!$error&&($up['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
            if(($up['error']??0)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($up['tmp_name']??''))||($up['size']??0)>8*1024*1024)$error='Błąd zdjęcia lub przekroczono 8 MB.';
            else{
                $mime=(new finfo(FILEINFO_MIME_TYPE))->file($up['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;$dim=@getimagesize($up['tmp_name']);
                if(!$ext||!$dim||$dim[0]>10000||$dim[1]>10000||$dim[0]*$dim[1]>32000000)$error='Nieprawidłowe zdjęcie.';
                else{
                    $newFile=bin2hex(random_bytes(16)).'.'.$ext;
                    if(!move_uploaded_file($up['tmp_name'],__DIR__.'/../media/poradniki/'.$newFile))$error='Nie udało się zapisać zdjęcia.';
                    else{$filename=$newFile;@chmod(__DIR__.'/../media/poradniki/'.$filename,0644);}
                }
            }
        }
        if(!$error){
            $now=date('Y-m-d');$item=['slug'=>$slug,'title'=>$title,'title_en'=>$titleEn,'excerpt'=>$excerpt,'excerpt_en'=>$excerptEn,'content'=>$content,'content_en'=>$contentEn,'seo_description'=>$seoDesc,'seo_description_en'=>$seoDescEn,'image'=>$filename,'created'=>$old['created']??$now,'modified'=>$now];
            if($old){foreach($rows as &$row){if(($row['slug']??'')===$oldSlug){$row=$item;break;}}unset($row);}else array_unshift($rows,$item);
            if(!bk_posts_save($rows))$error='Nie udało się zapisać artykułu.';
            else{if($newFile&&$old&&!empty($old['image'])&&preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D',$old['image']))@unlink(__DIR__.'/../media/poradniki/'.$old['image']);header('Location: /panel/?article_saved=1#poradniki',true,303);exit;}
        }
        if($error&&$newFile)@unlink(__DIR__.'/../media/poradniki/'.$newFile);
    }elseif($logged&&$action==='article_delete'){
        $slug=(string)($_POST['slug']??'');$rows=bk_posts_all();$remove=null;$remain=[];
        foreach($rows as $row){if(($row['slug']??'')===$slug)$remove=$row;else $remain[]=$row;}
        if(!$remove)$error='Nie znaleziono artykułu.';
        elseif(!bk_posts_save($remain))$error='Nie udało się usunąć artykułu.';
        else{if(!empty($remove['image'])&&preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D',$remove['image']))@unlink(__DIR__.'/../media/poradniki/'.$remove['image']);header('Location: /panel/?article_deleted=1#poradniki',true,303);exit;}
    }elseif($logged&&$action==='add'){
        $title=trim((string)($_POST['title']??''));
        $titleEn=trim((string)($_POST['title_en']??''));
        $desc=trim((string)($_POST['description']??''));
        $descEn=trim((string)($_POST['description_en']??''));
        if(bk_len($title)<3||bk_len($title)>140)$error='Tytuł powinien mieć od 3 do 140 znaków.';
        elseif(bk_len($desc)>2500||bk_len($descEn)>2500)$error='Opis może mieć maksymalnie 2500 znaków.';
        elseif(!is_writable(__DIR__.'/data')||!is_writable(__DIR__.'/../media/realizacje'))$error='Brak praw zapisu do panel/data lub media/realizacje.';
        else {
            $f=$_FILES['photos']??null;
            $count=is_array($f['name']??null)?count($f['name']):0;
            if($count<1||$count>8)$error='Wybierz od 1 do 8 zdjęć.';
            else {
                $validated=[];
                $mimes=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                $fin=new finfo(FILEINFO_MIME_TYPE);
                for($i=0;$i<$count;$i++){
                    $code=(int)($f['error'][$i]??UPLOAD_ERR_NO_FILE);
                    $src=$f['tmp_name'][$i]??'';
                    $size=(int)($f['size'][$i]??0);
                    if($code!==UPLOAD_ERR_OK||!is_uploaded_file($src)){ $error='Błąd przesyłania zdjęcia nr '.($i+1).' (sprawdź limit rozmiaru na serwerze).';break;}
                    if($size<100||$size>8*1024*1024){$error='Zdjęcie nr '.($i+1).' musi mieć maks. 8 MB.';break;}
                    $mime=$fin->file($src);
                    $dimensions=@getimagesize($src);
                    if(!isset($mimes[$mime])||!is_array($dimensions)||($dimensions['mime']??'')!==$mime){$error='Dozwolone zdjęcia: JPG, PNG, WebP.';break;}
                    $w=(int)$dimensions[0];$h=(int)$dimensions[1];
                    if($w<200||$h<200||$w>10000||$h>10000||$w*$h>32000000){$error='Nieprawidłowe wymiary zdjęcia nr '.($i+1).'.';break;}
                    $validated[]=['tmp'=>$src,'ext'=>$mimes[$mime]];
                }
                if(!$error){
                    $saved=[];
                    foreach($validated as $photo){
                        $name=bin2hex(random_bytes(16)).'.'.$photo['ext'];
                        if(!move_uploaded_file($photo['tmp'],__DIR__.'/../media/realizacje/'.$name)){
                            $error='Nie udało się zapisać zdjęć.';break;
                        }
                        @chmod(__DIR__.'/../media/realizacje/'.$name,0644);
                        $saved[]=$name;
                    }
                    if(!$error){
                        $items=bk_gallery_all();
                        array_unshift($items,['id'=>bin2hex(random_bytes(8)),'title'=>$title,'title_en'=>$titleEn,'description'=>$desc,'description_en'=>$descEn,'photos'=>$saved,'created'=>date('Y-m-d')]);
                        if(!bk_gallery_save($items))$error='Nie udało się zapisać realizacji na serwerze.';
                        else{header('Location: /panel/?added=1',true,303);exit;}
                    }
                    if($error)foreach($saved as $name)@unlink(__DIR__.'/../media/realizacje/'.$name);
                }
            }
        }
    }elseif($logged&&$action==='delete'){
        $id=(string)($_POST['id']??'');$items=bk_gallery_all();$target=null;$new=[];
        foreach($items as $item){if(($item['id']??'')===$id)$target=$item;else $new[]=$item;}
        if(!$target)$error='Nie znaleziono realizacji.';
        elseif(!bk_gallery_save($new))$error='Nie udało się usunąć wpisu.';
        else{
            foreach(($target['photos']??[]) as $name){
                if(is_string($name)&&preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/',$name))@unlink(__DIR__.'/../media/realizacje/'.$name);
            }
            header('Location: /panel/?deleted=1',true,303);exit;
        }
    }
}
if(isset($_GET['added']))$success='Realizacja została opublikowana.';
if(isset($_GET['deleted']))$success='Realizacja została usunięta.';
if(isset($_GET['article_saved']))$success='Poradnik został opublikowany lub zaktualizowany.';
if(isset($_GET['article_deleted']))$success='Poradnik usunięty.';
if(isset($_GET['setup']))$success='Panel został skonfigurowany.';
?><!doctype html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Panel właściciela — BIMMERKINGZ</title><style>
:root{font-family:system-ui,-apple-system,Segoe UI,sans-serif;color-scheme:dark}*{box-sizing:border-box}body{margin:0;background:#090a0d;color:#efebe4;min-height:100vh}a{color:#edbf7a}.shell{max-width:1050px;margin:auto;padding:30px 18px 85px}.head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;margin-bottom:35px}.brand{font-size:25px;font-weight:900;letter-spacing:2px;color:#e8b767}.sub{font-size:12px;color:#a9a39b;letter-spacing:1px}.card{background:#17181c;border:1px solid #5d4b35;border-radius:15px;padding:25px;margin:20px 0;box-shadow:0 12px 45px #0005}h1{font-size:27px;margin:6px 0 18px}h2{font-size:19px}p{color:#c7c2ba;line-height:1.6}label{display:block;margin:17px 0 6px;color:#dec5a1;font-size:13px;font-weight:700}input,textarea{width:100%;background:#0b0d11;color:white;border:1px solid #535053;border-radius:7px;padding:13px;font:inherit}input[type=file]{padding:16px}textarea{min-height:90px;resize:vertical}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.btn{display:inline-flex;align-items:center;justify-content:center;cursor:pointer;border:0;background:#e9bb6f;color:#1a1308;padding:13px 19px;border-radius:7px;font-weight:800;margin:16px 8px 0 0}.btn.danger{background:#442222;color:#ffb1b1;border:1px solid #854b4b}.btn.ghost{background:#262626;color:#ddd;border:1px solid #5f5544}.error{padding:14px;color:#ffd2d2;background:#542626;border:1px solid #ad5757;border-radius:7px}.success{padding:14px;color:#c5efca;background:#1c3b25;border-radius:7px}.projects{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:17px}.project{background:#141619;border:1px solid #494037;border-radius:10px;overflow:hidden}.project img{width:100%;height:195px;object-fit:cover}.project .inner{padding:18px}.small{font-size:12px;color:#aea8a0}ul{color:#bbb;line-height:1.8}@media(max-width:700px){.grid{grid-template-columns:1fr}.head{align-items:flex-start}.card{padding:18px}}
.cmsnav{display:flex;flex-wrap:wrap;gap:10px;margin-top:16px}.cmsnav a{background:#30261e;padding:10px 13px;border-radius:6px;color:#f4d2a1;font-size:13px}.cmsfields{max-height:1100px;overflow:auto;border-top:1px solid #363636}.cmsfield{border:1px solid #39332b;border-radius:7px;padding:12px;margin:9px 0}.cmsfield summary{cursor:pointer;color:#f0ce92;font-weight:600}.cmsimage{border:1px solid #493a28;border-radius:8px;padding:14px;min-width:0}.cmsimage img{width:100%;height:150px;object-fit:cover;border-radius:6px;margin-bottom:10px}.cmsimage strong{display:block}.cmsimages{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:15px}.cmsimage input[type=file]{font-size:12px}.cmsimage .btn{margin-top:8px}</style></head><body><div class="shell"><header class="head"><div><div class="brand">♛ BIMMERKINGZ</div><div class="sub">PANEL WŁAŚCICIELA / REALIZACJE</div></div><div><a href="/realizacje/">Zobacz realizacje ↗</a> &nbsp; <a href="/">Strona główna ↗</a></div></header>
<?php if($error):?><div class="error" role="alert"><?=bk_e($error)?></div><?php endif;?>
<?php if($success):?><div class="success" role="status"><?=bk_e($success)?></div><?php endif;?>
<?php if(!$installed):?>
<div class="card"><h1>Pierwsze uruchomienie panelu</h1><p>Przepisz kod instalacyjny z pliku <code>panel/config.php</code> na swoim komputerze i ustaw własne hasło. Kod nie może być publikowany.</p><form method="post"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="setup"><label>Kod instalacyjny</label><input type="password" name="setupcode" required autocomplete="off"><label>Hasło właściciela (min. 12 znaków)</label><input type="password" name="password" minlength="12" autocomplete="new-password" required><label>Powtórz hasło</label><input type="password" name="password2" minlength="12" autocomplete="new-password" required><button class="btn" type="submit">UTWÓRZ KONTO</button></form></div>
<?php elseif(!$logged):?>
<div class="card" style="max-width:470px"><h1>Logowanie</h1><form method="post"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="login"><label>Hasło</label><input type="password" name="password" required autocomplete="current-password"><button class="btn" type="submit">ZALOGUJ</button></form></div>
<?php else:?>
<form method="post" style="text-align:right"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="logout"><button class="btn ghost" type="submit">Wyloguj</button></form>
<?php
// Audyt redakcyjny SEO – żadnych wpisów nie usuwa automatycznie.
$bkPostsForAudit=bk_posts_all();$bkProjectsForAudit=bk_gallery_all();
$bkDuplicateTopics=[];
$bkNormalizeTitle=static function($title) {
  $title=trim((string)$title);
  $title=function_exists('mb_strtolower')?mb_strtolower($title,'UTF-8'):strtolower($title);
  return preg_replace('/\s+/u',' ',$title);
};
foreach($bkPostsForAudit as $bkPost)foreach($bkProjectsForAudit as $bkProj){
  if($bkNormalizeTitle($bkPost['title']??'')!=='' && $bkNormalizeTitle($bkPost['title']??'')===$bkNormalizeTitle($bkProj['title']??''))
    $bkDuplicateTopics[]=['post'=>$bkPost,'project'=>$bkProj];
}
?>
<?php if($bkDuplicateTopics):?>
<div class="card" style="border-color:#b4853f" role="status"><h2>Uwaga SEO: podobne wpisy w dwóch działach</h2>
<p>Te same tytuły występują w Poradnikach i Realizacjach. Sprawdź, czy to nie powielenie artykułu. Żadne dane nie zostały zmienione.</p>
<?php foreach($bkDuplicateTopics as $bkDup):?>
<p><strong><?=bk_e((string)$bkDup['post']['title'])?></strong><br>
<a href="<?=bk_e(bk_article_url($bkDup['post']))?>" target="_blank" rel="noopener">Poradnik ↗</a> ·
<a href="<?=bk_e(bk_project_url($bkDup['project']))?>" target="_blank" rel="noopener">Realizacja ↗</a></p>
<?php endforeach;?></div><?php endif;?>
<div class="card" id="cms"><h1>EDYTUJ CAŁĄ STRONĘ</h1><p>Edytuj teksty, zdjęcia, dane firmy i SEO z telefonu lub komputera. Puste pola oznaczają oryginalną treść.</p>
<nav class="cmsnav"><a href="#texty">Teksty PL/EN</a><a href="#zdjecia">Zdjęcia</a><a href="#uslugi">Usługi</a><a href="#kontakt">Kontakt</a><a href="#seo">SEO</a><a href="#wyglad">Wygląd</a><a href="#realizacje">Realizacje</a><a href="#poradniki">Poradniki</a></nav>
</div>
<section class="card" id="zdjecia"><h2>Zdjęcia całej strony</h2><p>Każde zdjęcie można zastąpić własnym. Dodaj plik JPG, PNG lub WebP (maks. 8 MB).</p><div class="cmsimages">
<?php $assets=['hero-reference.webp'=>'Główne zdjęcie strony','contact-car.webp'=>'Kontakt — tło','editorial-cars.webp'=>'O nas — zdjęcie','editorial-detail.webp'=>'Tła podstron','moje-bmw-concept.webp'=>'Sekcja Moje BMW','gallery-concept-cars.webp'=>'Realizacje — obraz zastępczy (auta)','gallery-concept-workshop.webp'=>'Realizacje — obraz zastępczy (warsztat)','service-1.webp'=>'Usługa 1','service-2.webp'=>'Usługa 2','service-3.webp'=>'Usługa 3','service-4.webp'=>'Usługa 4','service-5.webp'=>'Usługa 5','service-6.webp'=>'Usługa 6'];foreach($assets as $asset=>$label):$current=$cms['images'][$asset]??('/assets/'.$asset);?>
<div class="cmsimage"><img src="<?=bk_e($current)?>" alt=""><strong><?=bk_e($label)?></strong><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="cms_image"><input type="hidden" name="asset" value="<?=bk_e($asset)?>"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required><button class="btn" type="submit">PODMIEŃ</button></form><?php if(isset($cms['images'][$asset])):?><form method="post"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="cms_reset_image"><input type="hidden" name="asset" value="<?=bk_e($asset)?>"><button class="btn ghost" type="submit">Przywróć oryginał</button></form><?php endif;?></div>
<?php endforeach;?></div></section>
<section class="card" id="texty"><h2>Teksty całej strony (PL / EN)</h2><p>Wpisz własny tekst tylko tam, gdzie chcesz go zmienić. Wszystkie sekcje opisane niżej można edytować niezależnie.</p><form method="post"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="cms_save"><input type="hidden" name="section" value="texts"><div class="cmsfields">
<?php $defaults=json_decode((string)file_get_contents(__DIR__.'/text-defaults.json'),true);foreach($defaults as $item):$key=$item['id'];?><details class="cmsfield"><summary><?=bk_e(bk_excerpt($item['pl'],0,110))?></summary><div class="grid"><div><label>Polski</label><textarea name="pl[<?=bk_e($key)?>]" placeholder="<?=bk_e(bk_excerpt($item['pl'],0,150))?>"><?=bk_e($cms['texts'][$key]['pl']??'')?></textarea></div><div><label>English</label><textarea name="en[<?=bk_e($key)?>]" placeholder="<?=bk_e(bk_excerpt($item['en'],0,150))?>"><?=bk_e($cms['texts'][$key]['en']??'')?></textarea></div></div></details><?php endforeach;?></div><button class="btn" type="submit">ZAPISZ WSZYSTKIE TEKSTY</button></form></section>
<section class="card" id="uslugi"><h2>Opisy usług</h2><form method="post"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="cms_save"><input type="hidden" name="section" value="services">
<?php $serviceDefault=[ 'remonty-silnikow'=>['REMONTY SILNIKÓW','ENGINE REBUILDS','Kompleksowe remonty, odbudowy i modernizacje jednostek.','Complete engine rebuilds, repairs and upgrades.'], 'diagnostyka'=>['DIAGNOSTYKA KOMPUTEROWA','COMPUTER DIAGNOSTICS','Pełna diagnostyka, identyfikacja usterek i optymalizacja działania.','In-depth diagnostics and root-cause analysis.'], 'elektronika-kodowanie'=>['KODOWANIE I ELEKTRONIKA','CODING & ELECTRONICS','Programowanie, kodowanie wyposażenia i zaawansowana elektronika.','Coding, programming and advanced electronics.'], 'skrzynie-biegow'=>['SKRZYNIE I NAPĘD','TRANSMISSIONS','Serwis, naprawy i regeneracje skrzyń biegów oraz układu napędowego.','Service and repair of gearboxes and drivetrains.'], 'zawieszenie'=>['ZAWIESZENIE I SERWIS','SUSPENSION & SERVICE','Diagnostyka, naprawy oraz kompleksowy serwis zawieszenia.','Diagnostics, repairs and suspension servicing.'], 'm-power'=>['SERWIS BMW M POWER','BMW M POWER SERVICE','Zaawansowany serwis jednostek sportowych i modyfikacje.','Advanced servicing of performance models.'], 'rozrzady'=>['ROZRZĄDY BMW','BMW TIMING SYSTEMS','Diagnostyka i wymiana elementów układu rozrządu w BMW.','Timing chain diagnostics and replacement.'] ];foreach($serviceDefault as $slug=>$values):?><details class="cmsfield"><summary><?=bk_e($values[0])?></summary><div class="grid"><?php foreach($values as $i=>$value):$key='svc:'.$slug.':'.$i;?><div><label><?=['Nazwa PL','Name EN','Opis PL','Description EN'][$i]?></label><textarea name="service[<?=bk_e($key)?>]" placeholder="<?=bk_e($value)?>"><?=bk_e($cms['services'][$key]??'')?></textarea></div><?php endforeach;?></div></details><?php endforeach;?><button class="btn" type="submit">ZAPISZ USŁUGI</button></form></section>
<section class="card" id="kontakt"><h2>Dane kontaktowe</h2><form method="post"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="cms_save"><input type="hidden" name="section" value="contact"><div class="grid"><div><label>Telefon (9 cyfr)</label><input name="phone" value="<?=bk_e($cms['contact']['phone']??'883133330')?>" required></div><div><label>WhatsApp (9 cyfr)</label><input name="whatsapp" value="<?=bk_e($cms['contact']['whatsapp']??'883133330')?>" required></div></div><label>Adres</label><input name="address" value="<?=bk_e($cms['contact']['address']??'Folwarecka 44, 44-240 Żory')?>"><label>Facebook — adres profilu</label><input type="url" name="facebook" value="<?=bk_e($cms['contact']['facebook']??'https://www.facebook.com/bimmerkingz44')?>" required><button class="btn" type="submit">ZAPISZ KONTAKT</button></form></section>
<section class="card" id="seo"><h2>Ustawienia SEO</h2><p>Osobne tytuły i opisy dla PL i EN. Wszystkie pola są już wypełnione zoptymalizowanym SEO dla PL i EN. Możesz je edytować i zapisać. Puste pola przywracają wartości domyślne.</p><form method="post"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="cms_save"><input type="hidden" name="section" value="seo">
<?php $seoPages=['home'=>'Strona główna','serwis'=>'Serwis','realizacje'=>'Realizacje','poradniki'=>'Poradniki','o-nas'=>'O nas','kontakt'=>'Kontakt'];foreach(array_keys($serviceDefault) as $slug)$seoPages['serwis-'.$slug]='Usługa: '.$slug;foreach($seoPages as $pageId=>$label):?><details class="cmsfield"><summary><?=bk_e($label)?></summary><?php foreach(['pl','en'] as $lang):?><label>SEO — <?=strtoupper($lang)?> — tytuł</label><input maxlength="110" name="seo[<?=bk_e($pageId)?>][<?=$lang?>][title]" value="<?=bk_e($cms['seo'][$pageId][$lang]['title']??($seoDefaults[$pageId][$lang]['title']??''))?>"><label>SEO — <?=strtoupper($lang)?> — opis</label><textarea maxlength="350" name="seo[<?=bk_e($pageId)?>][<?=$lang?>][description]"><?=bk_e($cms['seo'][$pageId][$lang]['description']??($seoDefaults[$pageId][$lang]['description']??''))?></textarea><?php endforeach;?></details><?php endforeach;?><button class="btn" type="submit">ZAPISZ SEO</button></form></section>
<section class="card" id="wyglad"><h2>Kolor akcentów</h2><form method="post"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="cms_save"><input type="hidden" name="section" value="style"><label>Kolor złoty / HEX</label><input type="color" name="gold" style="max-width:160px;height:60px" value="<?=bk_e($cms['style']['gold']??'#d4af70')?>"><button class="btn" type="submit">ZAPISZ KOLOR</button></form></section>
<section class="card" id="poradniki"><h1>Poradniki BMW — publikacja i edycja</h1><p>Każdy artykuł otrzyma własny URL w językach PL/EN, HTML generowany na serwerze i automatyczny wpis w sitemap.xml. Angielski tekst jest opcjonalny; jeśli go nie podasz, strona EN wyświetli polski.</p>
<?php $editSlug=trim((string)($_GET['edit_article']??''));$editing=$editSlug!==''?bk_post_find($editSlug):null; ?>
<?php if($editing):?><p><strong>Edytujesz:</strong> <?=bk_e($editing['title'])?> · <a href="/panel/#poradniki">Dodaj nowy artykuł</a></p><?php endif;?>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="article_save"><input type="hidden" name="old_slug" value="<?=bk_e($editing['slug']??'')?>">
<div class="grid"><div><label>Adres URL (slug; bez polskich znaków)</label><input name="slug" pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="90" placeholder="np. bmw-n57-objawy-usterki" value="<?=bk_e($editing['slug']??'')?>" <?=$editing?'readonly':''?>></div><div><label>Zdjęcie główne (opcjonalne, do 8 MB)</label><input name="article_image" type="file" accept="image/jpeg,image/png,image/webp"></div></div>
<div class="grid"><div><label>Tytuł PL *</label><input name="title" maxlength="150" required value="<?=bk_e($editing['title']??'')?>"></div><div><label>Tytuł EN</label><input name="title_en" maxlength="150" value="<?=bk_e($editing['title_en']??'')?>"></div></div>
<div class="grid"><div><label>Wstęp PL</label><textarea name="excerpt" maxlength="500"><?=bk_e($editing['excerpt']??'')?></textarea></div><div><label>Wstęp EN</label><textarea name="excerpt_en" maxlength="500"><?=bk_e($editing['excerpt_en']??'')?></textarea></div></div>
<div class="grid"><div><label>Treść poradnika PL * (min. 50 znaków)</label><textarea name="content" maxlength="30000" rows="12" required><?=bk_e($editing['content']??'')?></textarea></div><div><label>Treść EN</label><textarea name="content_en" maxlength="30000" rows="12"><?=bk_e($editing['content_en']??'')?></textarea></div></div>
<div class="grid"><div><label>Meta opis SEO PL (opcjonalny)</label><textarea name="seo_description" maxlength="300"><?=bk_e($editing['seo_description']??'')?></textarea></div><div><label>Meta opis SEO EN (opcjonalny)</label><textarea name="seo_description_en" maxlength="300"><?=bk_e($editing['seo_description_en']??'')?></textarea></div></div>
<button class="btn" type="submit"><?=$editing?'ZAPISZ ZMIANY ARTYKUŁU':'OPUBLIKUJ PORADNIK'?></button></form></section>
<section class="card"><h2>Opublikowane poradniki</h2><?php $postList=bk_posts_all();if(!$postList):?><p>Nie ma jeszcze poradników. Pierwszy dodasz powyżej.</p><?php else:?><div class="projects"><?php foreach($postList as $post):?><article class="project"><?php if(!empty($post['image'])):?><img src="/media/poradniki/<?=bk_e($post['image'])?>" loading="lazy" alt=""><?php endif;?><div class="inner"><strong><?=bk_e($post['title'])?></strong><p class="small"><?=bk_e($post['created']??'')?></p><a href="<?=bk_e(bk_article_url($post))?>" target="_blank" rel="noopener">Otwórz ↗</a> · <a href="/panel/?edit_article=<?=urlencode($post['slug'])?>#poradniki">Edytuj</a><form method="post" onsubmit="return confirm('Usunąć poradnik?')"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="article_delete"><input type="hidden" name="slug" value="<?=bk_e($post['slug'])?>"><button class="btn danger" type="submit">USUŃ</button></form></div></article><?php endforeach;?></div><?php endif;?></section>
<div id="realizacje"></div>
<div class="card"><h1>Dodaj realizację</h1><p>Wybierz zdjęcia z telefonu lub komputera. Zapisana realizacja od razu pojawi się publicznie w zakładce „Realizacje”.</p><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="add"><div class="grid"><div><label>Tytuł po polsku *</label><input name="title" maxlength="140" required placeholder="Np. BMW 550i – remont silnika"></div><div><label>Tytuł po angielsku (opcjonalnie)</label><input name="title_en" maxlength="140" placeholder="Engine rebuild – BMW 550i"></div></div><div class="grid"><div><label>Opis po polsku (opcjonalnie)</label><textarea name="description" maxlength="2500"></textarea></div><div><label>Opis po angielsku (opcjonalnie)</label><textarea name="description_en" maxlength="2500"></textarea></div></div><label>Zdjęcia JPG, PNG, WebP — od 1 do 8, maks. 8 MB każde *</label><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required><p class="small">Nie publikuj danych klienta, tablic rejestracyjnych ani VIN bez odpowiedniej podstawy prawnej.</p><button class="btn" type="submit">OPUBLIKUJ REALIZACJĘ</button></form></div>
<h2>Opublikowane realizacje</h2><div class="projects">
<?php $projects=bk_gallery_all();if(!$projects):?><p>Na razie nie ma żadnych zdjęć. Dodasz je w formularzu powyżej.</p><?php endif;foreach($projects as $project):?><article class="project"><?php $first=$project['photos'][0]??null;if($first):?><img src="/media/realizacje/<?=bk_e($first)?>" alt="" loading="lazy"><?php endif;?><div class="inner"><strong><?=bk_e((string)$project['title'])?></strong><p class="small"><?=count($project['photos']??[])?> zdjęć • <?=bk_e((string)($project['created']??''))?></p><a href="<?=bk_e(bk_project_url($project))?>">Otwórz na stronie ↗</a><form method="post" onsubmit="return confirm('Usunąć realizację i wszystkie jej zdjęcia?')"><input type="hidden" name="csrf" value="<?=bk_e($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=bk_e((string)$project['id'])?>"><button type="submit" class="btn danger">USUŃ</button></form></div></article><?php endforeach;?></div>
<?php endif;?></div></body></html>
