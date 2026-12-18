<?php
$requestPath = trim(service('uri')->getPath(), '/');
$basePath = trim(parse_url(base_url(), PHP_URL_PATH) ?: '', '/');
if ($basePath !== '' && str_starts_with($requestPath, $basePath.'/')) $requestPath = substr($requestPath, strlen($basePath)+1);
$admin = session('role') === 'admin' && ($requestPath === 'management' || str_starts_with($requestPath, 'management/'));
$auth=in_array($template,['login','register']);
$brand='<img width="46" height="38" alt="" src="/assets/logo/peakgear.svg">PeakGear <span>Rent</span>';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" href="/assets/logo/peakgear.svg"><title><?=esc($title)?> | PeakGear Rent</title>
<?php foreach(['vendor/bootstrap.min.css','vendor/bootstrap-icons.min.css','css/style.css',...($admin?['css/management.css']:[]),'css/localhost.css'] as $css): ?><link rel="stylesheet" href="<?=base_url('assets/'.$css)?>"><?php endforeach ?>
<script defer src="<?=base_url('assets/vendor/bootstrap.bundle.min.js')?>"></script><script defer src="<?=base_url('assets/js/site.js')?>"></script></head>
<body data-page="<?=esc(basename($template))?>">
<?php if($admin): ?><div class="layout"><aside class="side" id="side"><a class="logo" href="/management"><i class="bi bi-triangle-half"></i><span class="logo-text">PeakGear Rent</span></a><nav aria-label="Management">
<?php foreach([['','Dashboard','OVERVIEW','grid-1x2'],['/equipment','Equipment','INVENTORY MANAGEMENT','box-seam'],['/rentals','Rentals','RENTAL OPERATIONS','calendar-check'],['/calendar','Availability','', 'calendar3'],
['/customers','Customers','','people'],
['/rentals?overdue=1','Overdue','','clock'],
['/condition','Condition','','tools'],
['/reports?type=adjustments','Stock history','','journal'],
['/utilisation','Utilisation','','bar-chart'],
['/reports','Reports','REPORTING','file-earmark-bar-graph']] as [$path,$name,$group,$icon]): ?>
<?php if ($group): ?><small><?=$group?></small><?php endif ?><a class="navitem <?=($path?str_contains(service('uri')->getPath(),$path):$template==='management/dashboard')?'active':''?>" aria-label="<?=$name?>" href="/management<?=$path?>"><i class="bi bi-<?=$icon?>"></i><span class="label"><?=$name?></span></a><?php endforeach ?></nav></aside><div class="workspace"><header class="topbar"><div class="d-flex align-items-center gap-3"><button id="toggle" class="toggle" aria-label="Toggle management navigation" aria-controls="side" aria-expanded="true"><i class="bi bi-list"></i></button><span class="crumb">Management › <?=esc($title)?></span></div><?=view('includes/accountmenu')?></header>
<?php else: ?>
<header class="mast">
<div class="wrap bar">
<a class="brand" href="/"><?=$brand?></a>
<nav id="public-nav" class="collapse" aria-label="Website">
<?php foreach ([''=>'Home','equipment'=>'Equipment','how-it-works'=>'How It Works','about'=>'About','contact'=>'Contact'] as $path=>$name): ?>
<a <?=explode('/',$requestPath)[0]===$path?'aria-current="page"':''?> href="/<?=$path?>"><?=$name?></a>
<?php endforeach ?>
</nav>
<div class="actions">
<?php if (session('role')!=='admin'): ?>
<a class="bag" href="/cart" aria-label="Cart, <?=array_sum(session('cart')??[])?> items"><i class="bi bi-bag"></i><?php if (session('cart')): ?><sup><?=array_sum(session('cart'))?></sup><?php endif ?></a>
<?php endif ?>
<?php if (session('uid')): ?><?=view('includes/accountmenu')?><?php else: ?>
<a class="login" href="/login">Log in</a><a class="btn btn-green signup" href="/register">Sign up</a>
<?php endif ?>
<button class="menu" data-bs-toggle="collapse" data-bs-target="#public-nav" aria-controls="public-nav" aria-expanded="false" aria-label="Toggle navigation"><i class="bi bi-list"></i></button>
</div></div></header>
<?php endif ?>
<?php if($msg=session()->getFlashdata('notice')): ?><div class="alert alert-info mx-auto my-2 container" role="status"><?=esc($msg)?></div><?php endif ?>
<?=view($template,$data+['title'=>$title])?>
<?php if ($admin): ?></div></div><?php else: ?>
<footer><div class="wrap foot">
<div><a class="brand" href="/"><?=$brand?></a><p>Outdoor equipment rental</p></div>
<div><strong>Explore</strong><a href="/equipment">Equipment</a><a href="/how-it-works">How it works</a><a href="/about">About us</a></div>
<div><strong>Help</strong><a href="/faq">FAQ</a><a href="/contact">Contact</a><a href="/rental-policy">Rental policy</a></div>
<div><strong>Information</strong><a href="/privacy">Privacy policy</a><a href="/terms">Terms &amp; conditions</a></div>
</div></footer><?php endif ?>
</body></html>
