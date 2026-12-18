<main class="page-wrap"><h1>Equipment utilisation</h1>
<form class="filters"><?php foreach (compact('from','until') as $key=>$value): ?>
<label><?=ucfirst($key)?><input name="<?=$key?>" type="date" class="form-control" required value="<?=esc($value)?>"></label>
<?php endforeach ?><button class="btn btn-green">Update</button></form>
<section class="panel"><p><?=esc($summary)?></p>
<a class="btn btn-outline-green" href="/management/utilisation/pdf?from=<?=$from?>&amp;until=<?=$until?>">Download PDF</a>
<?=view('includes/table',compact('rows','columns'))?></section></main>
