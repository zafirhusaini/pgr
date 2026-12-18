<main class="page-wrap guide"><a href="/dashboard">← My dashboard</a>
<h1><?=esc($title)?></h1>
<form method="post" class="fields panel">
<?=csrf_field()?>
<?=view('includes/fields',['login'=>false,'fields'=>isset($values)?array_keys($values):['current','password','confirm'],'values'=>$values??[]])?>
<?php if (!isset($values)): ?><small>Use at least 8 characters and no more than 72 bytes.</small><?php endif ?>
<button class="btn btn-green">Save changes</button>
</form>
<?php if (isset($values)): ?><a class="btn btn-outline-green mt-3" href="/password">Change password</a><?php endif ?>
</main>
